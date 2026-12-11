@php
    $level = $selectedStage->level;
    $stageName = $level->defaultAssignmentFields()['name'];
    $current = $stageAssignments->count() === 1 ? $stageAssignments->first() : null;
    $isSpvStage = $selectedStage->code === 'supervisor';
    $selectedMode = old('reviewer_mode', $current?->reviewer_mode ?? 'role');
    $role = \App\Models\LoaAssignment::STAGE_ROLES[$selectedStage->code] ?? null;
    $reviewers = $approvers->where('role', $role)->where('department_id', $division->id);
@endphp

<div id="pengaturan-tahap" class="scroll-mt-6 border-t border-blue-200 bg-blue-50 p-5 sm:p-6">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-2">
        <div>
            <h3 class="text-lg font-bold text-slate-900">Atur {{ $stageName }}</h3>
            <p class="text-sm text-slate-600">{{ $division->name }}</p>
        </div>
        <a href="{{ route('admin.loa.index', ['department_id' => $division->id]) }}" class="btn-secondary text-xs">Tutup Pengaturan</a>
    </div>

    @if ($errors->any())
        <ul role="alert" class="mb-4 rounded-lg border border-rose-200 bg-white p-3 text-sm text-rose-700">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    @if (! $selectedStage->requires_approval)
        <p class="text-sm text-slate-700">Tahap ini dijalankan oleh pemohon dan tidak memerlukan peninjau.</p>
    @elseif (! $level->is_active)
        <p class="text-sm text-slate-700">Tahap ini sedang nonaktif. Aktifkan dari tab Level LOA untuk menetapkan peninjau.</p>
    @elseif ($stageAssignments->count() > 1)
        <p class="text-sm text-rose-700">Ada beberapa penetapan yang berlaku hari ini. Perbaiki tanggal di bagian Jadwal dan riwayat penetapan.</p>
    @else
        <form method="POST" action="{{ $current ? route('admin.loa.assignments.update', $current) : route('admin.loa.assignments.store') }}" class="max-w-2xl space-y-4">
            @csrf
            @if ($current)
                @method('PUT')
            @endif
            <input type="hidden" name="department_id" value="{{ $division->id }}">
            <input type="hidden" name="level_id" value="{{ $selectedStage->level_id }}">
            <input type="hidden" name="is_active" value="1">
            <input type="hidden" name="return_to_division" value="1">

            @if ($isSpvStage)
                <label class="{{ $labelClass }}">Peninjau SPV
                    <select name="reviewer_mode" class="{{ $inputClass }}">
                        <option value="role" @selected($selectedMode === 'role')>Otomatis dari role SPV Divisi</option>
                        <option value="skip" @selected($selectedMode === 'skip')>Lewati SPV (langsung ke Kabag Divisi)</option>
                    </select>
                </label>
            @else
                <input type="hidden" name="reviewer_mode" value="role">
                <div class="rounded-xl border border-slate-200 bg-white p-3">
                    <p class="text-sm font-semibold text-slate-900">Otomatis dari role {{ $stageName }}</p>
                    @if ($reviewers->count() === 1)
                        <p class="mt-1 text-sm text-slate-600">Pejabat aktif saat ini: {{ $reviewers->first()->name }}</p>
                    @elseif ($reviewers->isEmpty())
                        <p class="mt-1 text-sm text-rose-700">Belum ada pejabat aktif dengan role ini.</p>
                    @else
                        <p class="mt-1 text-sm text-slate-600">{{ $reviewers->count() }} pejabat aktif dengan role ini.</p>
                    @endif
                </div>
            @endif

            <details class="rounded-xl border border-slate-200 bg-white p-3" @if($errors->hasAny(['valid_from', 'valid_to', 'notes'])) open @endif>
                <summary class="w-fit cursor-pointer text-sm font-semibold text-slate-700">Masa berlaku dan catatan</summary>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <label class="{{ $labelClass }}">Berlaku mulai
                        <input type="date" name="valid_from" value="{{ old('valid_from', $current?->valid_from?->toDateString() ?? today()->toDateString()) }}" required class="{{ $inputClass }}">
                    </label>
                    <label class="{{ $labelClass }}">Berlaku sampai (opsional)
                        <input type="date" name="valid_to" value="{{ old('valid_to', $current?->valid_to?->toDateString()) }}" class="{{ $inputClass }}">
                    </label>
                    <label class="{{ $labelClass }} sm:col-span-2">Catatan (opsional)
                        <input type="text" name="notes" value="{{ old('notes', $current?->notes) }}" maxlength="500" class="{{ $inputClass }}">
                    </label>
                </div>
            </details>

            <button type="submit" class="btn-primary text-sm">Simpan Pengaturan</button>
        </form>
    @endif

    <details class="mt-5 border-t border-blue-200 pt-4" @if(! $selectedStage->requires_approval || $errors->hasAny(['name', 'applies_to'])) open @endif>
        <summary class="w-fit cursor-pointer text-sm font-semibold text-blue-800">Nama tampilan tahap</summary>
        <form method="POST" action="{{ route('admin.loa.stages.update', $selectedStage) }}" class="mt-3 max-w-2xl space-y-3">
            @csrf
            @method('PATCH')
            <label class="{{ $labelClass }}">Nama tampilan
                <input type="text" name="name" value="{{ old('name', $selectedStage->name) }}" maxlength="100" required class="{{ $inputClass }}">
            </label>
            <input type="hidden" name="applies_to" value="all">
            <button type="submit" class="btn-secondary text-xs">Simpan Nama Tahap</button>
        </form>
    </details>
</div>
