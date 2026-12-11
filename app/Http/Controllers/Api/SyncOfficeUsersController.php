<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SyncOfficeUsersRequest;
use App\Models\User;
use App\Services\OfficeProfileSyncService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SyncOfficeUsersController extends Controller
{
    public function __invoke(SyncOfficeUsersRequest $request, OfficeProfileSyncService $profiles): JsonResponse
    {
        $users = $request->validated('users');

        try {
            $result = DB::transaction(function () use ($users, $profiles) {
                $result = ['received' => count($users), 'created' => 0, 'updated' => 0, 'unchanged' => 0];
                $divisionNames = [];

                foreach ($users as $index => $record) {
                    $divisionId = $record['divisi_id'];
                    if ($divisionId !== null) {
                        $divisionName = $record['divisi_name'];
                        if (isset($divisionNames[$divisionId]) && $divisionNames[$divisionId] !== $divisionName) {
                            throw ValidationException::withMessages([
                                "users.{$index}.divisi_name" => 'Satu ID divisi harus memakai nama yang sama dalam satu batch.',
                            ]);
                        }

                        $divisionNames[$divisionId] = $divisionName;
                    }

                    $user = User::where('sso_id', $record['IDUser'])->lockForUpdate()->first();
                    $emailInUse = User::whereRaw('LOWER(email) = LOWER(?)', [$record['Email']])
                        ->when($user, fn ($query) => $query->whereKeyNot($user->id))
                        ->exists();

                    if ($emailInUse) {
                        throw ValidationException::withMessages([
                            "users.{$index}.Email" => 'Email sudah digunakan akun Ticketing lain.',
                        ]);
                    }

                    $created = $user === null;
                    $user ??= User::create([
                        'sso_id' => $record['IDUser'],
                        'name' => $record['NamaUser'],
                        'email' => $record['Email'],
                        'role' => User::ROLE_REQUESTER,
                    ]);
                    $user->fill(['name' => $record['NamaUser'], 'email' => $record['Email']]);

                    try {
                        $profiles->sync($user, [
                            'office_role' => $record['Role'],
                            'office_division_id' => $divisionId,
                            'office_division_name' => $record['divisi_name'],
                        ]);
                    } catch (ValidationException $exception) {
                        throw ValidationException::withMessages([
                            "users.{$index}.divisi_name" => $exception->validator->errors()->first(),
                        ]);
                    }

                    $result[$created ? 'created' : ($user->wasChanged() ? 'updated' : 'unchanged')]++;
                }

                return $result;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            return response()->json([
                'message' => 'Ada konflik saat menyimpan batch. Periksa ID pengguna, email, dan divisi lalu kirim ulang.',
            ], 409);
        }

        return response()->json(['status' => 'success', ...$result]);
    }
}
