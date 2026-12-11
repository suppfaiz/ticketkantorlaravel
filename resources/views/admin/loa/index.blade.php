<x-app-layout>
    <x-slot name="header">
        <h1 class="py-1 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Pengaturan LOA</h1>
    </x-slot>

    @php
        $activeTab = request('tab') === 'levels' ? 'levels' : 'assignments';
        $inputClass = 'mt-1 block w-full rounded-lg border-slate-300 bg-white text-sm text-slate-900 focus:border-blue-600 focus:ring-blue-600';
        $labelClass = 'block text-xs font-semibold text-slate-600';
        $approvalLevels = $levels->where('is_active', true)->where('code', '!=', 'submit');
        $spvLevelId = (string) ($levels->firstWhere('code', 'supervisor')?->id ?? 'spv');
        $oldLevelId = old('level_id');
        $newStage = is_scalar($oldLevelId) ? (string) $oldLevelId : '';
    @endphp

    <div class="mx-auto max-w-7xl space-y-6">
        <div class="rounded-xl border border-blue-200 bg-blue-50 px-5 py-4 text-sm leading-6 text-blue-900">
            Atur SPV dan Kabag Divisi sesuai divisi pemohon. Kabag IT, Kadiv IT &amp; Operasional, dan Direksi berlaku untuk semua divisi.
        </div>

        <div class="flex gap-2 border-b border-slate-200">
            <a href="{{ route('admin.loa.index') }}" class="px-4 py-3 text-sm font-semibold {{ $activeTab === 'assignments' ? 'border-b-2 border-blue-700 text-blue-800' : 'text-slate-500 hover:text-slate-800' }}">Aturan per Divisi</a>
            <a href="{{ route('admin.loa.index', ['tab' => 'levels']) }}" class="px-4 py-3 text-sm font-semibold {{ $activeTab === 'levels' ? 'border-b-2 border-blue-700 text-blue-800' : 'text-slate-500 hover:text-slate-800' }}">Level LOA</a>
        </div>

        @if($activeTab === 'assignments')
            <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-end justify-between gap-4 border-b border-slate-100 px-5 py-4 sm:px-6">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Tahapan LOA per Divisi</h2>
                        <p class="mt-1 text-sm text-slate-500">Pilih divisi, lalu klik Atur pada tahap yang ingin diubah.</p>
                    </div>
                    <form method="GET" action="{{ route('admin.loa.index') }}" class="flex items-end gap-2">
                        <div>
                            <label for="loa-division" class="{{ $labelClass }}">Divisi</label>
                            <select id="loa-division" name="department_id" class="{{ $inputClass }}">
                                <option value="">Pilih divisi</option>
                                @foreach($departments as $department)
                                    <option value="{{ $department->id }}" @selected($division?->id === $department->id)>{{ $department->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="btn-secondary text-xs">Tampilkan</button>
                    </form>
                </div>

                @unless ($division)
                    <p class="px-5 py-3 text-sm text-slate-500 sm:px-6">Pilih divisi untuk melihat tahap pengajuan, SPV, dan Kabag Divisi.</p>
                @endunless

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <caption class="sr-only">Tahapan LOA {{ $division?->name ?? 'semua divisi' }}</caption>
                        <thead class="bg-slate-50 text-xs text-slate-600">
                            <tr>
                                <th scope="col" class="px-4 py-3">No.</th>
                                <th scope="col" class="px-4 py-3">Tahap</th>
                                <th scope="col" class="px-4 py-3">Cakupan</th>
                                <th scope="col" class="px-4 py-3">Aturan peninjau</th>
                                <th scope="col" class="px-4 py-3 text-right">Tindakan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @foreach ($divisionStages as $stage)
                                @php
                                    $matches = $currentAssignments->get($stage->level_id, collect());
                                    $assignment = $matches->first();
                                    $defaultName = $stage->level->defaultAssignmentFields()['name'];
                                    $reviewers = $approvers->where('role', $assignment?->approver_role)->where('department_id', $division->id);
                                @endphp
                                <tr @class(['bg-blue-50' => $selectedStage?->id === $stage->id])>
                                    <td class="px-4 py-3">{{ $stage->sequence }}</td>
                                    <th scope="row" class="px-4 py-3 font-medium text-slate-900">
                                        {{ $defaultName }}
                                        @if ($stage->name !== $defaultName)
                                            <span class="mt-0.5 block text-xs font-normal text-slate-500">Nama tampilan: {{ $stage->name }}</span>
                                        @endif
                                    </th>
                                    <td class="whitespace-nowrap px-4 py-3">{{ match ($stage->applies_to) { 'minor' => 'Minor', 'major' => 'Major', default => 'Semua tiket' } }}</td>
                                    <td class="px-4 py-3">
                                        @if (! $stage->level->is_active)
                                            <span class="text-slate-500">Tahap nonaktif</span>
                                        @elseif (! $stage->requires_approval)
                                            <span class="text-slate-500">Pengajuan oleh pemohon</span>
                                        @elseif ($matches->count() > 1)
                                            <span class="text-rose-700">Assignment bertumpang tindih</span>
                                        @elseif (! $assignment)
                                            <span class="text-slate-500">Belum diatur</span>
                                        @elseif ($assignment->skipsApproval())
                                            <span class="font-semibold text-blue-700">Dilewati</span>
                                            <span class="block text-xs text-slate-500">Langsung ke Kabag Divisi</span>
                                        @elseif ($assignment->usesRole())
                                            <span class="font-semibold text-blue-700">Otomatis dari role {{ $defaultName }}</span>
                                            @if ($reviewers->isEmpty())
                                                <span class="block text-xs text-rose-700">Belum ada pejabat aktif</span>
                                            @elseif ($reviewers->count() === 1)
                                                <span class="block text-xs text-slate-500">Saat ini {{ $reviewers->first()->name }}</span>
                                            @else
                                                <span class="block text-xs text-rose-700">Ada lebih dari satu pejabat aktif di divisi ini</span>
                                            @endif
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <a href="{{ route('admin.loa.index', ['department_id' => $division->id, 'stage_id' => $stage->id]) }}#pengaturan-tahap"
                                            class="btn-secondary whitespace-nowrap text-xs"
                                            aria-label="Atur {{ $defaultName }}">
                                            Atur
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                            @foreach (\App\Models\LoaAssignment::GLOBAL_STAGE_ROLES as $code => $role)
                                @php
                                    $stageName = \App\Models\LoaLevel::DEFAULT_STAGE_FIELDS[$code]['name'] ?? 'Kabag IT';
                                    $reviewers = $approvers->where('role', $role);
                                @endphp
                                <tr>
                                    <td class="px-4 py-3">{{ 3 + $loop->iteration }}</td>
                                    <th scope="row" class="px-4 py-3 font-medium text-slate-900">{{ $stageName }}</th>
                                    <td class="whitespace-nowrap px-4 py-3">{{ $code === 'kabag_it' ? 'Semua tiket' : 'Major' }}</td>
                                    <td class="px-4 py-3">
                                        <span class="font-semibold text-blue-700">Otomatis dari role {{ $stageName }}</span>
                                        @if ($reviewers->isEmpty())
                                            <span class="block text-xs text-rose-700">Belum ada {{ $stageName }} aktif</span>
                                        @elseif ($reviewers->count() === 1)
                                            <span class="block text-xs text-slate-500">Saat ini {{ $reviewers->first()->name }}</span>
                                        @else
                                            <span class="block text-xs text-slate-500">{{ $reviewers->count() }} pejabat aktif</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right text-xs text-slate-500">Semua divisi</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($selectedStage)
                    @include('admin.loa.stage-editor')
                @endif
            </section>

            <details id="penetapan-lanjutan" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6" @if($errors->any() && ! $selectedStage) open @endif>
                <summary class="w-fit cursor-pointer text-sm font-semibold text-blue-700">Jadwal dan riwayat penetapan</summary>
            <section class="mt-5 border-t border-slate-100 pt-5">
                <div class="mb-5">
                    <h2 class="text-base font-bold text-slate-900">Tambah Assignment</h2>
                    <p class="mt-1 text-sm text-slate-500">Pilih divisi, tahap, dan masa berlaku. Jika divisi tidak memiliki SPV, pilih Lewati SPV.</p>
                </div>
                <form method="POST" action="{{ route('admin.loa.assignments.store') }}" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" x-data="{ stage: @js($newStage) }">
                    @csrf
                    <div>
                        <label for="new-department" class="{{ $labelClass }}">Divisi</label>
                        <select id="new-department" name="department_id" required class="{{ $inputClass }}">
                            <option value="">Pilih divisi</option>
                            @foreach($departments as $department)
                                <option value="{{ $department->id }}" @selected(old('department_id', $division?->id) == $department->id)>{{ $department->name }}{{ $department->office_division_id ? ' · API '.$department->office_division_id : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="new-level" class="{{ $labelClass }}">Tahap LOA</label>
                        <select id="new-level" name="level_id" required x-model="stage" class="{{ $inputClass }}">
                            <option value="">Pilih tahap</option>
                            @foreach($approvalLevels as $level)
                                <option value="{{ $level->id }}" @selected(old('level_id') == $level->id)>{{ $divisionStages->firstWhere('level_id', $level->id)?->name ?? $level->defaultAssignmentFields()['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    @include('admin.loa.scheduled-approver', ['selectedMode' => old('reviewer_mode', 'role')])
                    <div>
                        <label for="new-valid-from" class="{{ $labelClass }}">Berlaku mulai</label>
                        <input id="new-valid-from" type="date" name="valid_from" value="{{ old('valid_from', now()->toDateString()) }}" required class="{{ $inputClass }}">
                    </div>
                    <div>
                        <label for="new-valid-to" class="{{ $labelClass }}">Berlaku sampai (opsional)</label>
                        <input id="new-valid-to" type="date" name="valid_to" value="{{ old('valid_to') }}" class="{{ $inputClass }}">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="new-notes" class="{{ $labelClass }}">Catatan (opsional)</label>
                        <input id="new-notes" type="text" name="notes" value="{{ old('notes') }}" maxlength="500" class="{{ $inputClass }}" placeholder="Contoh: Pejabat definitif divisi">
                    </div>
                    <div class="flex items-end">
                        <input type="hidden" name="is_active" value="1">
                        <button type="submit" class="w-full rounded-lg bg-blue-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-800">Simpan Assignment</button>
                    </div>
                </form>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
                    <h2 class="text-base font-bold text-slate-900">Daftar Assignment</h2>
                    <p class="mt-1 text-sm text-slate-500">Ubah assignment atau nonaktifkan yang sudah tidak berlaku. Riwayat perubahan disimpan.</p>
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse($assignments as $assignment)
                        <div class="px-5 py-4 sm:px-6">
                            <div class="flex flex-wrap items-start justify-between gap-4">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 class="font-semibold text-slate-900">{{ $assignment->department?->name ?? $assignment->division_name }}</h3>
                                        <span class="rounded-md bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600">{{ $assignment->name }}</span>
                                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $assignment->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $assignment->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                    </div>
                                    @if($assignment->skipsApproval())
                                        <p class="mt-1 text-sm font-semibold text-slate-700">Lewati SPV · Langsung ke Kabag Divisi</p>
                                    @else
                                        <p class="mt-1 text-sm font-semibold text-slate-700">Role: {{ $assignment->approver_role }}</p>
                                    @endif
                                    <p class="mt-1 text-xs text-slate-500">{{ $assignment->valid_from->format('d/m/Y') }} – {{ $assignment->valid_to?->format('d/m/Y') ?? 'tanpa batas' }}{{ $assignment->notes ? ' · '.$assignment->notes : '' }}</p>
                                </div>
                                <div class="flex items-center gap-2">
                                    @if($assignment->is_active)
                                        <form method="POST" action="{{ route('admin.loa.assignments.deactivate', $assignment) }}" onsubmit="return confirm('Nonaktifkan assignment LOA ini?')">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="rounded-lg border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50">Nonaktifkan</button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                            <details class="mt-3">
                                <summary class="w-fit cursor-pointer text-xs font-semibold text-blue-700 hover:text-blue-900">Ubah assignment</summary>
                                <form method="POST" action="{{ route('admin.loa.assignments.update', $assignment) }}" class="mt-4 grid gap-3 rounded-xl bg-slate-50 p-4 sm:grid-cols-2 lg:grid-cols-3" x-data="{ stage: @js((string) $assignment->level_id) }">
                                    @csrf
                                    @method('PUT')
                                    <label class="{{ $labelClass }}">Divisi
                                        <select name="department_id" required class="{{ $inputClass }}">
                                            <option value="">Pilih divisi</option>
                                            @foreach($departments as $department)
                                                <option value="{{ $department->id }}" @selected($assignment->department_id == $department->id)>{{ $department->name }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="{{ $labelClass }}">Tahap LOA
                                        <select name="level_id" required x-model="stage" class="{{ $inputClass }}">
                                            <option value="">Pilih tahap</option>
                                            @foreach($approvalLevels as $level)
                                                <option value="{{ $level->id }}" @selected($assignment->level_id == $level->id)>{{ $level->defaultAssignmentFields()['name'] }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    @include('admin.loa.scheduled-approver', ['selectedMode' => $assignment->reviewer_mode])
                                    <label class="{{ $labelClass }}">Berlaku mulai
                                        <input type="date" name="valid_from" value="{{ $assignment->valid_from->toDateString() }}" required class="{{ $inputClass }}">
                                    </label>
                                    <label class="{{ $labelClass }}">Berlaku sampai
                                        <input type="date" name="valid_to" value="{{ $assignment->valid_to?->toDateString() }}" class="{{ $inputClass }}">
                                    </label>
                                    <label class="{{ $labelClass }}">Catatan
                                        <input type="text" name="notes" value="{{ $assignment->notes }}" maxlength="500" class="{{ $inputClass }}">
                                    </label>
                                    <div class="flex flex-wrap items-center justify-between gap-3 sm:col-span-2 lg:col-span-3">
                                        <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                                            <input type="hidden" name="is_active" value="0">
                                            <input type="checkbox" name="is_active" value="1" @checked($assignment->is_active) class="rounded border-slate-300 text-blue-700 focus:ring-blue-600">
                                            Assignment aktif
                                        </label>
                                        <button type="submit" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800">Simpan Perubahan</button>
                                    </div>
                                </form>
                            </details>
                        </div>
                    @empty
                        <p class="px-6 py-10 text-center text-sm text-slate-500">Belum ada assignment LOA. Tambahkan melalui formulir di atas.</p>
                    @endforelse
                </div>
                @if($assignments->hasPages())
                    <div class="border-t border-slate-100 px-5 py-4">{{ $assignments->links() }}</div>
                @endif
            </section>
            </details>
        @else
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
                    <h2 class="text-base font-bold text-slate-900">Level LOA</h2>
                    <p class="mt-1 text-sm text-slate-500">Tahap pengajuan, SPV, dan Kabag Divisi yang dapat diatur per divisi.</p>
                </div>
                <div class="divide-y divide-slate-100">
                    @foreach($levels as $level)
                        <form method="POST" action="{{ route('admin.loa.levels.update', $level) }}" class="flex flex-wrap items-center gap-4 px-5 py-4 sm:px-6">
                            @csrf
                            @method('PATCH')
                            <div class="min-w-0 flex-1 text-sm font-semibold text-slate-700">
                                {{ $level->code }}
                                @if($level->allows_skip)
                                    <span class="font-normal text-slate-500">· Boleh dilewati</span>
                                @endif
                            </div>
                            <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                                <input type="hidden" name="is_active" value="{{ $level->code === 'submit' ? '1' : '0' }}">
                                <input type="checkbox" name="is_active" value="1" @checked($level->is_active) @disabled($level->code === 'submit') class="rounded border-slate-300 text-blue-700 focus:ring-blue-600">
                                Aktif
                            </label>
                            <button type="submit" class="rounded-lg border border-blue-200 px-4 py-2.5 text-sm font-semibold text-blue-700 hover:bg-blue-50">Simpan</button>
                        </form>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</x-app-layout>
