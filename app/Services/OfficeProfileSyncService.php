<?php

namespace App\Services;

use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OfficeProfileSyncService
{
    public function sync(User $user, array $profile): User
    {
        return DB::transaction(function () use ($user, $profile) {
            $divisionId = $profile['office_division_id'] ?? null;
            $divisionName = $profile['office_division_name'] ?? null;
            $department = null;

            if ($divisionId !== null && $divisionName !== null) {
                $department = Department::where('office_division_id', $divisionId)->first();
                if ($department === null) {
                    $department = Department::where('name', $divisionName)->first();
                    if ($department !== null && $department->office_division_id !== null) {
                        throw ValidationException::withMessages([
                            'username' => 'Nama divisi API sudah dipakai oleh ID divisi lain. Hubungi administrator.',
                        ]);
                    }
                }

                if ($department === null) {
                    $department = Department::create([
                        'code' => 'OFFICE-'.substr(sha1($divisionId), 0, 32),
                        'name' => $divisionName,
                        'office_division_id' => $divisionId,
                    ]);
                } else {
                    if ($department->name !== $divisionName
                        && Department::where('name', $divisionName)->whereKeyNot($department->id)->exists()) {
                        throw ValidationException::withMessages([
                            'username' => 'Nama divisi API sudah dipakai divisi lain. Hubungi administrator.',
                        ]);
                    }
                    $department->update([
                        'office_division_id' => $divisionId,
                        'name' => $divisionName,
                    ]);
                }
            }

            $officeRole = $profile['office_role'] ?? null;
            $adminDivisionIds = array_map('trim', explode(',', (string) config('services.sso.it_division_ids')));
            $technicianDivisionIds = array_map('trim', explode(',', (string) config('services.sso.it_technician_division_ids')));
            $kabagItDivisionId = trim((string) config('services.sso.kabag_it_division_id'));
            $kadivItDivisionId = trim((string) config('services.sso.kadiv_it_division_id'));
            $isKadivItDivision = ($kadivItDivisionId !== '' && $divisionId === $kadivItDivisionId)
                || ($divisionId === null && $divisionName === null && config('services.sso.kadiv_it_allow_null_division') === true);
            $role = match ($officeRole) {
                'staff' => match (true) {
                    in_array($divisionId, $technicianDivisionIds, true) => User::ROLE_IT_DEVELOPER,
                    in_array($divisionId, $adminDivisionIds, true) => User::ROLE_ADMIN,
                    default => User::ROLE_STAFF,
                },
                'spv' => User::ROLE_SUPERVISOR,
                'direksi' => User::ROLE_DIREKSI,
                'admin' => User::ROLE_ADMIN,
                'kabag_it' => User::ROLE_IT_HEAD,
                'kadiv_it' => User::ROLE_KADIV_IT,
                'kabag' => $kabagItDivisionId !== '' && $divisionId === $kabagItDivisionId
                    ? User::ROLE_IT_HEAD : User::ROLE_KABAG_DIVISI,
                'kadiv' => $isKadivItDivision ? User::ROLE_KADIV_IT : User::ROLE_KADIV_DIVISI,
                default => $officeRole === null ? $user->role : User::ROLE_OFFICE_UNMAPPED,
            };

            $user->update([
                'role' => $role,
                'department_id' => $department?->id,
                'department' => $department?->name,
                'sso_metadata' => array_merge($user->sso_metadata ?? [], [
                    'office_role' => $officeRole,
                    'office_division_id' => $divisionId,
                ]),
            ]);

            return $user->refresh();
        });
    }
}
