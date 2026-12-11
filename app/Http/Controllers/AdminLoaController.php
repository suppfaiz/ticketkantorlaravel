<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\LoaAssignment;
use App\Models\LoaLevel;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminLoaController extends Controller
{
    public function index(Request $request): View
    {
        $departments = Department::orderBy('name')->get();
        $division = $departments->firstWhere('id', $request->integer('department_id'));
        $assignments = LoaAssignment::configured()->whereIn('code', LoaAssignment::DIVISION_STAGE_CODES)
            ->with(['level', 'department', 'creator']);
        $currentAssignments = collect();
        $divisionStages = collect();

        if ($division) {
            $assignments->where('department_id', $division->id);
            $currentAssignments = (clone $assignments)
                ->effectiveOn(today()->toDateString())
                ->get()->groupBy('level_id');
            $stageIds = $division->loaAssignments()->whereIn('code', LoaAssignment::DIVISION_STAGE_CODES)
                ->selectRaw('MIN(id)')->groupBy('level_id');
            $divisionStages = LoaAssignment::whereIn('id', $stageIds)->with('level')->orderBy('sequence')->get();
        }

        $selectedStage = $divisionStages->firstWhere('id', $request->integer('stage_id'));
        $stageAssignments = $currentAssignments->get($selectedStage?->level_id, collect());

        return view('admin.loa.index', [
            'levels' => LoaLevel::whereIn('code', LoaAssignment::DIVISION_STAGE_CODES)->orderBy('id')->get(),
            'assignments' => $assignments->orderByDesc('is_active')->orderBy('division_name')->orderBy('level_id')
                ->paginate(20)->withQueryString(),
            'departments' => $departments,
            'division' => $division,
            'currentAssignments' => $currentAssignments,
            'divisionStages' => $divisionStages,
            'selectedStage' => $selectedStage,
            'stageAssignments' => $stageAssignments,
            'approvers' => User::where('is_active', true)->whereIn('role', User::LOA_APPROVER_ROLES)
                ->orderBy('name')->get(['id', 'sso_id', 'name', 'role', 'department_id']),
        ]);
    }

    public function storeAssignment(Request $request): RedirectResponse
    {
        $data = $this->validateAssignment($request);

        DB::transaction(function () use ($request, $data) {
            $department = Department::whereKey($data['department_id'])->lockForUpdate()->firstOrFail();
            $this->rejectOverlap($department, $data);

            $assignment = $department->loaAssignments()->where('level_id', $data['level_id'])
                ->where('reviewer_mode', LoaAssignment::MODE_UNCONFIGURED)->first() ?? new LoaAssignment;
            $assignment->fill([
                ...$data,
                'division_name' => $department->name,
                'created_by' => $request->user()->id,
            ])->save();
            $this->audit($request, 'assignment', $assignment->id, 'created', null, $assignment->toArray());
        });

        return $this->assignmentSaved($request, $data, 'Assignment LOA berhasil ditambahkan.');
    }

    public function updateAssignment(Request $request, LoaAssignment $assignment): RedirectResponse
    {
        $data = $this->validateAssignment($request);

        DB::transaction(function () use ($request, $assignment, $data) {
            $assignment = LoaAssignment::configured()->whereIn('code', LoaAssignment::DIVISION_STAGE_CODES)
                ->lockForUpdate()->findOrFail($assignment->id);
            $departments = Department::whereKey(array_filter([$assignment->department_id, $data['department_id']]))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $department = $departments->get($data['department_id']) ?? abort(404);
            $this->rejectOverlap($department, $data, $assignment->id);

            $before = $assignment->toArray();
            $assignment->update([...$data, 'division_name' => $department->name]);
            $department->loaAssignments()->where('level_id', $data['level_id'])
                ->where('reviewer_mode', LoaAssignment::MODE_UNCONFIGURED)->delete();
            $departments->get($before['department_id'])?->ensureLoaStages();
            $this->audit($request, 'assignment', $assignment->id, 'updated', $before, $assignment->fresh()->toArray());
        });

        return $this->assignmentSaved($request, $data, 'Assignment LOA berhasil diperbarui.');
    }

    private function assignmentSaved(Request $request, array $data, string $message): RedirectResponse
    {
        $parameters = $request->boolean('return_to_division') ? ['department_id' => $data['department_id']] : [];

        return redirect()->route('admin.loa.index', $parameters)->with('success', $message);
    }

    public function deactivateAssignment(Request $request, LoaAssignment $assignment): RedirectResponse
    {
        abort_unless(in_array($assignment->reviewer_mode, LoaAssignment::CONFIGURED_MODES, true)
            && in_array($assignment->code, LoaAssignment::DIVISION_STAGE_CODES, true), 404);

        if ($assignment->is_active) {
            DB::transaction(function () use ($request, $assignment) {
                $before = $assignment->toArray();
                $assignment->update(['is_active' => false]);
                $this->audit($request, 'assignment', $assignment->id, 'deactivated', $before, $assignment->fresh()->toArray());
            });
        }

        return redirect()->route('admin.loa.index')->with('success', 'Assignment LOA dinonaktifkan.');
    }

    public function updateLevel(Request $request, LoaLevel $level): RedirectResponse
    {
        abort_unless(in_array($level->code, LoaAssignment::DIVISION_STAGE_CODES, true), 404);
        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        if ($level->code === 'submit' && ! $data['is_active']) {
            throw ValidationException::withMessages(['is_active' => 'Tahap pengajuan harus selalu aktif.']);
        }

        DB::transaction(function () use ($request, $level, $data) {
            $before = $level->toArray();
            $level->update($data);
            $this->audit($request, 'level', $level->id, 'updated', $before, $level->fresh()->toArray());
        });

        return redirect()->route('admin.loa.index', ['tab' => 'levels'])->with('success', 'Level LOA berhasil diperbarui.');
    }

    public function updateStage(Request $request, LoaAssignment $assignment): RedirectResponse
    {
        abort_if($assignment->department_id === null || ! in_array($assignment->code, LoaAssignment::DIVISION_STAGE_CODES, true), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'applies_to' => ['required', Rule::in([LoaLevel::APPLIES_TO_ALL])],
        ]);

        DB::transaction(function () use ($request, $assignment, $data) {
            $department = Department::whereKey($assignment->department_id)->lockForUpdate()->firstOrFail();
            $stage = $department->loaAssignments()->findOrFail($assignment->id);
            $before = $stage->only(array_keys($data));
            $department->loaAssignments()->where('level_id', $stage->level_id)->update($data);
            $this->audit($request, 'division_stage', $stage->id, 'updated', $before, $data);
        });

        return redirect()->route('admin.loa.index', ['department_id' => $assignment->department_id])
            ->with('success', 'Aturan LOA divisi berhasil diperbarui.');
    }

    private function validateAssignment(Request $request): array
    {
        $data = $request->validate([
            'level_id' => [
                'required', 'integer',
                Rule::exists('loa_levels', 'id')->where('is_active', true)->whereIn('code', LoaAssignment::DIVISION_STAGE_CODES),
            ],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'reviewer_mode' => ['required', Rule::in(LoaAssignment::CONFIGURED_MODES)],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'is_active' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $stageCode = LoaAssignment::where('department_id', $data['department_id'])
            ->where('level_id', $data['level_id'])->where('requires_approval', true)->value('code');
        if (! isset(LoaAssignment::STAGE_ROLES[$stageCode])) {
            throw ValidationException::withMessages(['level_id' => 'Pilih tahap yang memerlukan persetujuan pada divisi tersebut.']);
        }

        $skip = $data['reviewer_mode'] === LoaAssignment::MODE_SKIP;
        if ($skip && $stageCode !== 'supervisor') {
            throw ValidationException::withMessages(['reviewer_mode' => 'Hanya tahap SPV yang dapat dilewati.']);
        }

        $data['approver_role'] = $skip ? null : LoaAssignment::STAGE_ROLES[$stageCode];
        $data['is_active'] = $request->boolean('is_active');
        $data['valid_to'] = $data['valid_to'] ?? null;
        $data['notes'] = $data['notes'] ?? null;

        return $data;
    }

    private function rejectOverlap(Department $department, array $data, ?int $exceptId = null): void
    {
        if (! $data['is_active']) {
            return;
        }

        $overlap = LoaAssignment::configured()
            ->where('level_id', $data['level_id'])
            ->where('is_active', true)
            ->where(fn ($query) => $query->where('department_id', $department->id)
                ->orWhere(fn ($legacy) => $legacy->whereNull('department_id')->where('division_name', $department->name)))
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->where(fn ($query) => $query->whereNull('valid_to')->orWhereDate('valid_to', '>=', $data['valid_from']))
            ->when($data['valid_to'] !== null, fn ($query) => $query->whereDate('valid_from', '<=', $data['valid_to']))
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages([
                'valid_from' => 'Sudah ada assignment aktif untuk divisi, tahap, dan rentang tanggal tersebut.',
            ]);
        }
    }

    private function audit(Request $request, string $type, int $id, string $action, ?array $before, ?array $after): void
    {
        DB::table('loa_configuration_audits')->insert([
            'actor_id' => $request->user()->id,
            'entity_type' => $type,
            'entity_id' => $id,
            'action' => $action,
            'before' => $before === null ? null : json_encode($before),
            'after' => $after === null ? null : json_encode($after),
            'created_at' => now(),
        ]);
    }
}
