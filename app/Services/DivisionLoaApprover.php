<?php

namespace App\Services;

use App\Models\LoaAssignment;
use App\Models\LoaLevel;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class DivisionLoaApprover
{
    public function resolve(User $requester): ?User
    {
        if (config('services.loa.driver') !== 'local' || ! $requester->department_id) {
            return null;
        }

        $spv = $this->setting($requester->department_id, 'supervisor');
        if (! $spv) {
            if (filled($requester->departmentRecord?->office_division_id)) {
                throw ValidationException::withMessages([
                    'supervisor' => 'Atur tahap SPV divisi Anda berdasarkan role atau pilih Lewati SPV sebelum mengajukan tiket.',
                ]);
            }

            return null;
        }

        if (! $spv->skipsApproval()) {
            $reviewer = $this->findDivisionReviewer($requester->department_id, $spv);
            if (! $reviewer->is($requester)) {
                return $reviewer;
            }
        }

        return $this->resolveDivisionHead($requester->department_id, $requester);
    }

    public function resolveDivisionHead(int $departmentId, User $requester): User
    {
        $setting = $this->setting($departmentId, 'kabag_divisi');
        $reviewer = $this->findDivisionReviewer($departmentId, $setting, 'Kabag');
        if ($reviewer->is($requester)) {
            throw ValidationException::withMessages(['supervisor' => 'Pemohon tidak dapat menyetujui tiketnya sendiri. Hubungi administrator.']);
        }

        return $reviewer;
    }

    public function requireExecutiveRole(string $code): void
    {
        if (config('services.loa.driver') !== 'local') {
            return;
        }

        if (! User::where('role', LoaAssignment::GLOBAL_STAGE_ROLES[$code])->where('is_active', true)->exists()) {
            $label = LoaLevel::DEFAULT_STAGE_FIELDS[$code]['name'];
            throw ValidationException::withMessages(['supervisor' => "Belum ada pejabat {$label} yang aktif. Hubungi administrator."]);
        }
    }

    private function setting(int $departmentId, string $code): ?LoaAssignment
    {
        $settings = LoaAssignment::where('department_id', $departmentId)->where('code', $code)
            ->where('requires_approval', true)->effectiveOn(today()->toDateString())
            ->whereHas('level', fn ($query) => $query->where('is_active', true))
            ->limit(2)->get();

        if ($settings->count() > 1) {
            throw ValidationException::withMessages(['supervisor' => 'Ada pengaturan LOA yang bertumpang tindih. Hubungi administrator.']);
        }

        return $settings->first();
    }

    private function findDivisionReviewer(int $departmentId, ?LoaAssignment $setting, string $label = 'SPV'): User
    {
        if (! $setting?->usesRole()) {
            throw ValidationException::withMessages(['supervisor' => "Aktifkan pengaturan role {$label} untuk divisi pemohon."]);
        }

        $candidates = User::where('department_id', $departmentId)->where('role', $setting->approver_role)
            ->where('is_active', true)->limit(2)->get();
        if ($candidates->count() !== 1) {
            $message = $candidates->isEmpty()
                ? "Belum ada {$label} aktif di divisi Anda."
                : "Ada lebih dari satu {$label} aktif di divisi Anda.";

            throw ValidationException::withMessages(['supervisor' => $message.' Hubungi administrator agar tiket bisa diteruskan.']);
        }

        return $candidates->first();
    }
}
