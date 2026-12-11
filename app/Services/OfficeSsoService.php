<?php

namespace App\Services;

use App\Services\Contracts\SsoServiceInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class OfficeSsoService implements SsoServiceInterface
{
    public function authenticate(string $username, string $password): array
    {
        $url = (string) config('services.sso.login_url');
        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return ['success' => false, 'error' => 'URL login API kantor belum dikonfigurasi.'];
        }
        if (app()->isProduction() && parse_url($url, PHP_URL_SCHEME) !== 'https') {
            return ['success' => false, 'error' => 'URL login API kantor harus memakai HTTPS.'];
        }

        $loginRequest = Http::timeout(10)->acceptJson();
        $loginAuthorization = (string) config('services.sso.login_authorization');
        if ($loginAuthorization !== '') {
            $loginRequest = $loginRequest->withHeaders(['Authorization' => $loginAuthorization]);
        }

        $startedAt = microtime(true);
        try {
            $response = $loginRequest->post($url, [
                'username' => $username,
                'password' => $password,
            ]);
        } catch (ConnectionException) {
            app(ExternalApiAuditService::class)->recordConnectionError('office', 'login', 'POST', $url, $startedAt);

            return ['success' => false, 'error' => 'Layanan login kantor tidak dapat dihubungi.'];
        }
        app(ExternalApiAuditService::class)->recordResponse('office', 'login', 'POST', $url, $response, $startedAt);

        if (! $response->successful()) {
            $errorCode = (string) ($response->json('code') ?? '');
            $error = match ($response->status()) {
                401 => $errorCode === 'unauthenticated'
                    ? 'Autorisasi aplikasi ke Login API ditolak. Periksa SSO_LOGIN_AUTHORIZATION.'
                    : 'Username atau kata sandi tidak sesuai.',
                403 => 'Akun kantor dinonaktifkan atau tidak memiliki akses.',
                429 => 'Terlalu banyak percobaan login. Coba lagi nanti.',
                500, 502, 503, 504 => 'Layanan login kantor sedang bermasalah.',
                default => 'Username atau kata sandi tidak sesuai.',
            };

            return ['success' => false, 'error' => $error, 'inactive' => $response->status() === 403];
        }

        $data = $response->json();
        if (! is_array($data) || (int) ($data['status'] ?? 0) !== 200) {
            return ['success' => false, 'error' => 'Respons login kantor tidak menyatakan keberhasilan.'];
        }
        $identity = is_array($data) ? ($data['datas'] ?? null) : null;
        $token = is_array($data) ? ($data['token'] ?? null) : null;
        if (! is_array($identity) || ! is_string($token) || blank($identity['id_user'] ?? null)) {
            return ['success' => false, 'error' => 'Respons login kantor tidak memuat identitas yang diperlukan.'];
        }

        // User Info validates the token with the issuer. Verify the signature here as well
        // when the issuer has provided its HS256 secret.
        if (filled(config('services.sso.hs256_secret'))) {
            $verified = $this->validateToken($token);
            if (! $verified['valid']) {
                return ['success' => false, 'error' => $verified['error']];
            }

            $claims = $verified['claims'];
            if ((string) data_get($claims, 'data.id_user') !== (string) $identity['id_user']
                || (string) data_get($claims, 'data.username') !== (string) ($identity['username'] ?? '')) {
                return ['success' => false, 'error' => 'Identitas respons API tidak cocok dengan token.'];
            }

            if (isset($identity['id_encrypt'])
                && (string) data_get($claims, 'registered_claims.sub') !== (string) $identity['id_encrypt']) {
                return ['success' => false, 'error' => 'Subjek token API tidak sesuai.'];
            }
        }

        $urlTemplate = (string) config('services.sso.user_info_url');
        if (! str_contains($urlTemplate, '{id_user}')) {
            return ['success' => false, 'error' => 'URL User Info API harus memuat {id_user}.'];
        }
        $userInfoUrl = str_replace('{id_user}', rawurlencode((string) $identity['id_user']), $urlTemplate);
        if (! filter_var($userInfoUrl, FILTER_VALIDATE_URL)
            || (app()->isProduction() && parse_url($userInfoUrl, PHP_URL_SCHEME) !== 'https')) {
            return ['success' => false, 'error' => 'URL User Info API tidak valid atau belum memakai HTTPS.'];
        }

        $scheme = (string) config('services.sso.user_info_auth_scheme', 'raw');
        $infoAuthorization = (string) config('services.sso.user_info_authorization');
        if ($infoAuthorization === '' && ! in_array($scheme, ['raw', 'bearer'], true)) {
            return ['success' => false, 'error' => 'Skema Authorization User Info tidak valid.'];
        }

        $authorizationHeader = $infoAuthorization !== ''
            ? $infoAuthorization
            : ($scheme === 'bearer' ? 'Bearer '.$token : $token);

        $startedAt = microtime(true);
        try {
            $infoResponse = Http::timeout(10)->acceptJson()->withHeaders([
                'Authorization' => $authorizationHeader,
            ])->get($userInfoUrl);
        } catch (ConnectionException) {
            app(ExternalApiAuditService::class)->recordConnectionError(
                'office', 'user_info', 'GET', $userInfoUrl, $startedAt, (string) $identity['id_user'],
            );

            return ['success' => false, 'error' => 'Layanan User Info kantor tidak dapat dihubungi.'];
        }
        app(ExternalApiAuditService::class)->recordResponse(
            'office', 'user_info', 'GET', $userInfoUrl, $infoResponse, $startedAt, (string) $identity['id_user'],
        );

        if (! $infoResponse->successful()) {
            return [
                'success' => false,
                'inactive' => $infoResponse->status() === 403,
                'error' => match ($infoResponse->status()) {
                    401 => 'Token login ditolak oleh layanan User Info kantor.',
                    403 => 'Akun kantor dinonaktifkan atau tidak memiliki akses.',
                    default => 'Layanan User Info kantor tidak dapat memuat profil pengguna.',
                },
            ];
        }

        $info = $infoResponse->json();
        if (! is_array($info) || (string) ($info['IDUser'] ?? '') !== (string) $identity['id_user']
            || (string) ($info['UserName'] ?? '') !== (string) ($identity['username'] ?? '')
            || (isset($info['IDEncrypt']) && (string) $info['IDEncrypt'] !== (string) ($identity['id_encrypt'] ?? ''))) {
            return ['success' => false, 'error' => 'Identitas User Info tidak cocok dengan respons login.'];
        }
        if (! empty($info['DeletedAt'])) {
            return ['success' => false, 'inactive' => true, 'error' => 'Akun kantor telah dinonaktifkan.'];
        }

        $name = $info['NamaUser'] ?? null;
        $email = $info['Email'] ?? null;
        if (! is_string($name) || trim($name) === ''
            || ! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'User Info tidak memuat nama atau email yang valid.'];
        }

        $divisionId = $info['divisi_id'] ?? null;
        $divisionName = $info['divisi_name'] ?? null;
        if ($divisionId !== null && (! is_int($divisionId) && ! is_string($divisionId)
            || trim((string) $divisionId) === '' || strlen((string) $divisionId) > 100)) {
            return ['success' => false, 'error' => 'ID divisi pada User Info tidak valid.'];
        }
        if ($divisionName !== null && (! is_string($divisionName) || trim($divisionName) === '' || mb_strlen($divisionName) > 150)) {
            return ['success' => false, 'error' => 'Nama divisi pada User Info tidak valid.'];
        }
        if (($divisionId === null) !== ($divisionName === null)) {
            return ['success' => false, 'error' => 'ID dan nama divisi pada User Info harus terisi bersama.'];
        }

        $officeRole = $info['Role'] ?? null;
        if ($officeRole !== null && (! is_string($officeRole) || mb_strlen($officeRole) > 50)) {
            return ['success' => false, 'error' => 'Role pada User Info tidak valid.'];
        }

        return [
            'success' => true,
            'user' => [
                'sso_id' => (string) $identity['id_user'],
                'username' => (string) $identity['username'],
                'name' => trim($name),
                'email' => $email,
                'office_role' => $officeRole === null ? null : strtolower(trim($officeRole)),
                'office_division_id' => $divisionId === null ? null : trim((string) $divisionId),
                'office_division_name' => $divisionName === null ? null : trim($divisionName),
            ],
        ];
    }

    public function validateToken(string $jwtToken): array
    {
        $secret = (string) config('services.sso.hs256_secret');
        if ($secret === '') {
            return ['valid' => false, 'error' => 'Secret verifikasi token API kantor belum dikonfigurasi.'];
        }

        $parts = explode('.', $jwtToken);
        if (count($parts) !== 3) {
            return ['valid' => false, 'error' => 'Format token API kantor tidak valid.'];
        }

        $header = json_decode($this->decode($parts[0]) ?: '', true);
        $claims = json_decode($this->decode($parts[1]) ?: '', true);
        $signature = $this->decode($parts[2]);
        if (! is_array($header) || ! is_array($claims) || $signature === false
            || ($header['alg'] ?? null) !== 'HS256') {
            return ['valid' => false, 'error' => 'Header atau klaim token API kantor tidak valid.'];
        }

        $expectedSignature = hash_hmac('sha256', $parts[0].'.'.$parts[1], $secret, true);
        if (! hash_equals($expectedSignature, $signature)) {
            return ['valid' => false, 'error' => 'Tanda tangan token API kantor tidak valid.'];
        }

        $now = time();
        $registered = $claims['registered_claims'] ?? null;
        if (! is_array($registered)
            || ! is_numeric($registered['exp'] ?? null)
            || (int) $registered['exp'] <= $now
            || ! is_numeric($registered['iat'] ?? null)
            || (int) $registered['iat'] > $now + 60
            || blank($registered['sub'] ?? null)
            || blank(data_get($claims, 'data.id_user'))) {
            return ['valid' => false, 'error' => 'Klaim atau masa berlaku token API kantor tidak valid.'];
        }

        $issuer = (string) config('services.sso.jwt_issuer');
        if ($issuer !== '' && ($registered['iss'] ?? null) !== $issuer) {
            return ['valid' => false, 'error' => 'Issuer token API kantor tidak sesuai.'];
        }

        return ['valid' => true, 'claims' => $claims];
    }

    private function decode(string $value): string|false
    {
        if ($value === '' || preg_match('/[^A-Za-z0-9_-]/', $value)) {
            return false;
        }

        return base64_decode(strtr($value, '-_', '+/').str_repeat('=', (4 - strlen($value) % 4) % 4), true);
    }
}
