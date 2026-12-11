<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Services\Contracts\SsoServiceInterface;
use App\Services\OfficeProfileSyncService;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        if (config('services.sso.driver') === 'office') {
            return [
                'username' => ['required', 'string', 'max:191'],
                'password' => ['required', 'string'],
            ];
        }

        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $office = config('services.sso.driver') === 'office';
        $identifier = $office ? $this->input('username') : $this->input('email');
        $ssoService = app(SsoServiceInterface::class);
        $ssoResult = $ssoService->authenticate($identifier, $this->input('password'));

        if ($ssoResult['success']) {
            $ssoUserData = $ssoResult['user'] ?? [];
            $email = $ssoUserData['email'] ?? $this->input('email');
            $ssoId = $ssoUserData['sso_id'] ?? null;
            $driver = (string) config('services.sso.driver');

            if ($office) {
                $user = $ssoId ? User::where('sso_id', (string) $ssoId)->first() : null;
                if (! $user && $email && User::where('email', $email)->exists()) {
                    RateLimiter::hit($this->throttleKey());

                    throw ValidationException::withMessages([
                        'username' => 'Email API kantor sudah digunakan akun Helpdesk lain. Hubungi administrator untuk memasangkan ID pengguna.',
                    ]);
                }

                $user ??= User::create([
                    'sso_id' => (string) $ssoId,
                    'name' => $ssoUserData['name'],
                    'email' => $email,
                    'role' => User::ROLE_REQUESTER,
                    'password' => null,
                ]);
            } elseif ($driver === 'local') {
                $user = User::where('email', $email)->first();
            } else {
                $user = $ssoId
                    ? User::where('sso_id', $ssoId)->orWhere('email', $email)->first()
                    : User::where('email', $email)->first();

                $user ??= User::create([
                    'email' => $email,
                    'name' => $ssoUserData['name'] ?? 'SSO User',
                    'sso_id' => $ssoId,
                    'role' => $ssoUserData['role'] ?? 'requester',
                    'department' => $ssoUserData['department'] ?? 'Umum',
                    'password' => null,
                ]);
            }

            if (! $user) {
                RateLimiter::hit($this->throttleKey());

                throw ValidationException::withMessages([
                    $office ? 'username' : 'email' => $office
                        ? 'ID pengguna API belum dipasangkan ke akun Helpdesk. Hubungi administrator.'
                        : 'Akun lokal tidak ditemukan.',
                ]);
            }

            if (! $office && $driver !== 'local' && $ssoId && ! $user->sso_id) {
                $user->update([
                    'sso_id' => $ssoId,
                    'department' => $ssoUserData['department'] ?? $user->department,
                ]);
            }

            if ($user->is_active === false) {
                throw ValidationException::withMessages([
                    'account_inactive' => 'Akun Anda telah dinonaktifkan. Hubungi administrator untuk mengaktifkannya kembali.',
                ]);
            }

            if ($office && ($user->name !== $ssoUserData['name'] || $user->email !== $email)) {
                if ($user->email !== $email && User::where('email', $email)->whereKeyNot($user->id)->exists()) {
                    RateLimiter::hit($this->throttleKey());

                    throw ValidationException::withMessages([
                        'username' => 'Email API kantor sudah digunakan akun Helpdesk lain. Hubungi administrator.',
                    ]);
                }

                $user->update(['name' => $ssoUserData['name'], 'email' => $email]);
            }

            if ($office) {
                $user = app(OfficeProfileSyncService::class)->sync($user, $ssoUserData);
            }

            Auth::login($user, $this->boolean('remember'));
            if (! $office) {
                session(['sso_token' => $ssoResult['token'] ?? null]);
            }
            RateLimiter::clear($this->throttleKey());

            return;
        }

        RateLimiter::hit($this->throttleKey());

        if ($office && ($ssoResult['inactive'] ?? false)) {
            throw ValidationException::withMessages([
                'account_inactive' => 'Akun kantor Anda dinonaktifkan. Hubungi administrator aplikasi kantor.',
            ]);
        }

        throw ValidationException::withMessages([
            $office ? 'username' : 'email' => $ssoResult['error'] ?? trans('auth.failed'),
        ]);
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            config('services.sso.driver') === 'office' ? 'username' : 'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        $field = config('services.sso.driver') === 'office' ? 'username' : 'email';

        return Str::transliterate(Str::lower($this->string($field)).'|'.$this->ip());
    }
}
