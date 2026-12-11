<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProbeSsoLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_probe_posts_credentials_and_reports_response_without_printing_token(): void
    {
        config()->set('services.sso.login_url', 'https://sso.example.test/login');

        Http::fake([
            'https://sso.example.test/login' => Http::response([
                'status' => 200,
                'datas' => ['id_user' => 1, 'role' => 'admin'],
                'token' => 'private-token',
            ]),
        ]);

        $this->artisan('sso:probe-login')
            ->expectsQuestion('Username API', 'admin')
            ->expectsQuestion('Password API', 'secret-password')
            ->expectsOutput('HTTP status: 200')
            ->expectsOutput('datas.id_user: ada')
            ->expectsOutput('datas.role: ada')
            ->expectsOutput('token: ada')
            ->assertExitCode(0);

        Http::assertSent(fn ($request) => $request->url() === 'https://sso.example.test/login'
            && $request->method() === 'POST'
            && $request['username'] === 'admin'
            && $request['password'] === 'secret-password');
        $this->assertDatabaseHas('external_api_logs', [
            'operation' => 'probe_login',
            'http_status' => 200,
        ]);
    }
}
