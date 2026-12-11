<x-app-layout>
    <x-slot name="header">
        <h1 class="py-1 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Profil Pengguna</h1>
    </x-slot>

    @php
        $officeProfile = config('services.sso.driver') === 'office';
        $roleLabels = [
            'requester' => 'Pemohon',
            'staff' => 'Staf',
            'supervisor' => 'Supervisor',
            'kabag_divisi' => 'Kepala Bagian',
            'kadiv_divisi' => 'Kepala Divisi',
            'office_unmapped' => 'Role Kantor Belum Dipetakan',
            'it_head' => 'Kepala Bagian IT',
            'kadiv_it' => 'Kepala Divisi IT & Operasional',
            'direksi' => 'Direksi',
            'it_developer' => 'Teknisi IT',
            'admin' => 'Administrator',
        ];
        $officeRoleLabels = [
            'staff' => 'Staf',
            'spv' => 'SPV',
            'kabag' => 'Kepala Bagian',
            'kadiv' => 'Kepala Divisi',
            'direksi' => 'Direksi',
            'admin' => 'Administrator',
            'kabag_it' => 'Kepala Bagian IT',
            'kadiv_it' => 'Kepala Divisi IT',
        ];
        $officeRole = $user->sso_metadata['office_role'] ?? null;
        $divisionName = $user->departmentRecord?->name ?? $user->department;
    @endphp

    <div class="mx-auto w-full max-w-6xl space-y-6 pb-8">
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm" aria-labelledby="profile-info-title">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 px-6 py-6 sm:px-9 sm:py-7">
                <div>
                    <h2 id="profile-info-title" class="text-xl font-bold text-slate-900">Informasi Pengguna</h2>
                    <p class="mt-1 max-w-lg text-sm leading-6 text-slate-500">{{ $officeProfile ? 'Informasi ini diperbarui dari User Info kantor setiap kali Anda login.' : 'Data akun dan kewenangan Anda di Helpdesk.' }}</p>
                </div>
                <span class="inline-flex items-center gap-2 rounded-full border px-3 py-1 text-xs font-semibold {{ $user->is_active ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-rose-200 bg-rose-50 text-rose-700' }}">
                    <span class="h-1.5 w-1.5 rounded-full {{ $user->is_active ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                    {{ $user->is_active ? 'Akun Aktif' : 'Akun Nonaktif' }}
                </span>
            </div>

            <dl class="divide-y divide-slate-100 px-6 sm:px-9">
                <div class="min-w-0 py-5 sm:grid sm:grid-cols-[12rem_minmax(0,1fr)] sm:items-start sm:gap-8 sm:py-6">
                    <dt class="text-sm font-medium text-slate-500">Nama lengkap</dt>
                    <dd class="mt-1 break-words text-base font-semibold text-slate-900 sm:mt-0">{{ $user->name }}</dd>
                </div>
                <div class="min-w-0 py-5 sm:grid sm:grid-cols-[12rem_minmax(0,1fr)] sm:items-start sm:gap-8 sm:py-6">
                    <dt class="text-sm font-medium text-slate-500">Email</dt>
                    <dd class="mt-1 break-all text-base font-semibold text-slate-900 sm:mt-0">{{ $user->email }}</dd>
                </div>
                <div class="min-w-0 py-5 sm:grid sm:grid-cols-[12rem_minmax(0,1fr)] sm:items-start sm:gap-8 sm:py-6">
                    <dt class="text-sm font-medium text-slate-500">Role</dt>
                    <dd class="mt-1 text-base font-semibold text-slate-900 sm:mt-0">
                        {{ $officeProfile && $officeRole ? ($officeRoleLabels[$officeRole] ?? ucwords(str_replace('_', ' ', $officeRole))) : ($roleLabels[$user->role] ?? ucfirst($user->role)) }}
                        @if($officeProfile && $officeRole && ($user->role === 'office_unmapped' || ($officeRole === 'staff' && $user->isAdmin())))
                            <span class="mt-1 block text-xs font-normal text-slate-500">Akses Helpdesk: {{ $roleLabels[$user->role] ?? ucfirst($user->role) }}</span>
                        @endif
                    </dd>
                </div>
                <div class="min-w-0 py-5 sm:grid sm:grid-cols-[12rem_minmax(0,1fr)] sm:items-start sm:gap-8 sm:py-6">
                    <dt class="text-sm font-medium text-slate-500">Divisi</dt>
                    <dd class="mt-1 break-words text-base font-semibold sm:mt-0 {{ $divisionName ? 'text-slate-900' : 'text-slate-500' }}">
                        {{ $divisionName ?: ($officeProfile ? 'Belum tersedia dari User Info' : 'Belum ditentukan') }}
                    </dd>
                </div>
            </dl>
        </section>

        @unless($officeProfile)
            <div class="space-y-6">
                <div class="rounded-2xl border border-slate-100 bg-white p-6 shadow-sm">
                    @include('profile.partials.update-profile-information-form')
                </div>
                <div class="rounded-2xl border border-slate-100 bg-white p-6 shadow-sm">
                    @include('profile.partials.update-password-form')
                </div>
            </div>
        @endunless
    </div>
</x-app-layout>
