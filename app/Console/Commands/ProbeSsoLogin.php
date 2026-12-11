<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use App\Services\ExternalApiAuditService;

class ProbeSsoLogin extends Command
{
    protected $signature = 'sso:probe-login';

    protected $description = 'Uji endpoint login eksternal tanpa membuat sesi atau mengubah pengguna';

    public function handle(): int
    {
        $url = (string) (config('services.sso.login_url')
            ?: rtrim((string) config('services.sso.api_url'), '/').'/auth/login');

        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            $this->error('SSO_LOGIN_URL harus berisi URL endpoint lengkap.');

            return self::FAILURE;
        }

        $username = (string) $this->ask('Username API');
        $password = (string) $this->secret('Password API');

        if ($username === '' || $password === '') {
            $this->error('Username dan password wajib diisi.');

            return self::FAILURE;
        }

        $request = Http::timeout(10)->acceptJson();
        if (filled(config('services.sso.login_authorization'))) {
            $request = $request->withHeaders([
                'Authorization' => (string) config('services.sso.login_authorization'),
            ]);
        }
        $startedAt = microtime(true);

        try {
            $response = $request
                ->post($url, ['username' => $username, 'password' => $password]);
        } catch (ConnectionException) {
            app(ExternalApiAuditService::class)->recordConnectionError('office', 'probe_login', 'POST', $url, $startedAt);
            $this->error('Tidak dapat terhubung ke endpoint login API. Periksa URL dan jaringan.');

            return self::FAILURE;
        }
        app(ExternalApiAuditService::class)->recordResponse('office', 'probe_login', 'POST', $url, $response, $startedAt);

        $data = $response->json();
        $this->line('HTTP status: '.$response->status());

        if (! is_array($data)) {
            $this->error('API tidak mengembalikan JSON yang dapat dibaca.');

            return self::FAILURE;
        }

        $user = $data['datas'] ?? null;
        $this->line('datas.id_user: '.(is_array($user) && isset($user['id_user']) ? 'ada' : 'tidak ada'));
        $this->line('datas.role: '.(is_array($user) && isset($user['role']) ? 'ada' : 'tidak ada'));
        $this->line('token: '.(isset($data['token']) ? 'ada' : 'tidak ada'));

        if (! $response->successful() || ! is_array($user) || ! isset($user['id_user'])) {
            $this->error('Respons belum sesuai untuk login pengguna.');

            return self::FAILURE;
        }

        $this->info('Koneksi dan bentuk respons dasar berhasil. Perintah ini belum membuat sesi login Helpdesk.');

        return self::SUCCESS;
    }
}
