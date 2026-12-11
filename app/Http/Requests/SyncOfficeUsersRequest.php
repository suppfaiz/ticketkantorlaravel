<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SyncOfficeUsersRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $users = $this->json('users');
        if (! is_array($users) || count($users) > 100) {
            return;
        }

        foreach ($users as $index => $user) {
            if (! is_array($user)) {
                continue;
            }

            foreach (['IDUser', 'divisi_id'] as $key) {
                if (is_int($user[$key] ?? null)) {
                    $user[$key] = (string) $user[$key];
                }
            }

            if (is_string($user['Role'] ?? null)) {
                $user['Role'] = strtolower($user['Role']);
            }

            $users[$index] = $user;
        }

        $this->merge(['users' => $users]);
    }

    public function rules(): array
    {
        return [
            'users' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'users.*' => ['required', 'array:IDUser,UserName,NamaUser,Email,Role,divisi_id,divisi_name'],
            'users.*.IDUser' => ['required', 'string', 'max:191', 'regex:/\A[1-9][0-9]*\z/', 'distinct:strict'],
            'users.*.UserName' => ['sometimes', 'required', 'string', 'max:191'],
            'users.*.NamaUser' => ['required', 'string', 'max:191'],
            'users.*.Email' => ['required', 'string', 'email', 'max:191', 'distinct:ignore_case'],
            'users.*.Role' => ['present', 'nullable', 'string', 'max:50'],
            'users.*.divisi_id' => ['present', 'required_with:users.*.divisi_name', 'nullable', 'string', 'max:100'],
            'users.*.divisi_name' => ['present', 'required_with:users.*.divisi_id', 'nullable', 'string', 'max:100'],
        ];
    }

    public function validationData(): array
    {
        return $this->json()->all();
    }
}
