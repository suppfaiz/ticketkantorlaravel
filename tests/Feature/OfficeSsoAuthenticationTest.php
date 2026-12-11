<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\ExternalApiLog;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OfficeSsoAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.sso.driver', 'office');
        config()->set('services.sso.login_url', 'https://office.example.test/login');
        config()->set('services.sso.user_info_url', 'https://office.example.test/user/info/{id_user}');
        config()->set('services.sso.user_info_authorization', null);
        config()->set('services.sso.user_info_auth_scheme', 'raw');
        config()->set('services.sso.hs256_secret', 'test-secret-only');
        config()->set('services.sso.jwt_issuer', 'office-app');
    }

    public function test_verified_office_id_logs_in_only_linked_user_without_changing_role(): void
    {
        $user = User::factory()->create(['sso_id' => '1', 'role' => User::ROLE_IT_DEVELOPER]);
        $loginResponse = $this->response();
        Http::fake([
            'https://office.example.test/login' => Http::response($loginResponse),
            'https://office.example.test/user/info/1' => Http::response($this->userInfo()),
        ]);

        $this->post('/login', ['username' => 'admin', 'password' => 'example-password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertSame(User::ROLE_IT_DEVELOPER, $user->fresh()->role);
        $this->assertDatabaseCount('external_api_logs', 2);
        $loginLog = ExternalApiLog::where('operation', 'login')->firstOrFail();
        $infoLog = ExternalApiLog::where('operation', 'user_info')->firstOrFail();
        $this->assertSame(200, $loginLog->http_status);
        $this->assertSame('[REDACTED]', $loginLog->response_payload['token']);
        $this->assertSame('[REDACTED]', $loginLog->response_payload['refresh']);
        $this->assertSame('[REDACTED]', $infoLog->response_payload['Password']);
        $this->assertSame('1', $infoLog->external_user_id);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request['username'] === 'admin'
            && $request['password'] === 'example-password');
        Http::assertSent(fn ($request) => $request->method() === 'GET'
            && $request->url() === 'https://office.example.test/user/info/1'
            && $request->hasHeader('Authorization', $loginResponse['token']));
    }

    public function test_new_office_user_is_created_as_requester_without_trusting_remote_admin_role(): void
    {
        Http::fake([
            'https://office.example.test/login' => Http::response($this->response()),
            'https://office.example.test/user/info/1' => Http::response($this->userInfo()),
        ]);

        $this->post('/login', ['username' => 'admin', 'password' => 'example-password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('sso_id', '1')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(User::ROLE_REQUESTER, $user->role);
        $this->assertSame('Administrator Jamkrida Jateng', $user->name);
        $this->assertNull($user->password);
    }

    public function test_user_info_division_and_spv_role_are_synced_on_login(): void
    {
        $user = User::factory()->create(['sso_id' => '1', 'role' => User::ROLE_REQUESTER]);
        Http::fake([
            'https://office.example.test/login' => Http::response($this->response()),
            'https://office.example.test/user/info/1' => Http::response(array_replace($this->userInfo(), [
                'Role' => 'spv',
                'divisi_id' => 25,
                'divisi_name' => 'Divisi Operasional',
            ])),
        ]);

        $this->post('/login', ['username' => 'admin', 'password' => 'example-password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $user->refresh();
        $this->assertSame(User::ROLE_SUPERVISOR, $user->role);
        $this->assertSame('25', $user->sso_metadata['office_division_id']);
        $this->assertSame('Divisi Operasional', $user->departmentRecord->name);
        $this->assertDatabaseHas('departments', ['id' => $user->department_id, 'office_division_id' => '25']);
    }

    public function test_null_user_info_division_clears_old_dummy_division(): void
    {
        $dummy = Department::create(['code' => 'LOA-DEMO', 'name' => 'Divisi Percobaan LOA']);
        $user = User::factory()->create([
            'sso_id' => '1',
            'role' => User::ROLE_SUPERVISOR,
            'department_id' => $dummy->id,
            'department' => $dummy->name,
        ]);
        Http::fake([
            'https://office.example.test/login' => Http::response($this->response()),
            'https://office.example.test/user/info/1' => Http::response(array_replace($this->userInfo(), [
                'Role' => 'staff',
                'divisi_id' => null,
                'divisi_name' => null,
            ])),
        ]);

        $this->post('/login', ['username' => 'admin', 'password' => 'example-password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $user->refresh();
        $this->assertSame(User::ROLE_STAFF, $user->role);
        $this->assertNull($user->department_id);
        $this->assertNull($user->department);
        $this->assertNull($user->sso_metadata['office_division_id']);
    }

    #[DataProvider('kabagDivisionMappings')]
    public function test_kabag_approval_permissions_follow_the_office_division(
        ?int $divisionId,
        ?string $divisionName,
        string $expectedRole,
    ): void {
        config()->set('services.sso.kabag_it_division_id', '13');
        $user = User::factory()->create(['sso_id' => '1', 'role' => User::ROLE_ADMIN]);
        $otherDivision = Department::create(['code' => 'ALT', 'name' => 'Divisi Alternate']);
        Http::fake([
            'https://office.example.test/login' => Http::response($this->response()),
            'https://office.example.test/user/info/1' => Http::response(array_replace($this->userInfo(), [
                'Role' => 'kabag',
                'divisi_id' => $divisionId,
                'divisi_name' => $divisionName,
            ])),
        ]);

        $this->post('/login', ['username' => 'admin', 'password' => 'example-password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $user->refresh();
        $this->assertSame($expectedRole, $user->role);
        $this->assertSame('kabag', $user->sso_metadata['office_role']);
        $this->actingAs($user)->get(route('tickets.create'))->assertForbidden();

        $ticket = new Ticket([
            'status' => Ticket::STATUS_WAITING_IT_HEAD,
            'loa_department_id' => $otherDivision->id,
        ]);
        $this->assertSame($expectedRole === User::ROLE_IT_HEAD, $user->can('itHeadDecide', $ticket));
    }

    public static function kabagDivisionMappings(): array
    {
        return [
            'divisi IT' => [13, 'IT', User::ROLE_IT_HEAD],
            'divisi lain dengan nama IT' => [25, 'IT', User::ROLE_KABAG_DIVISI],
            'tanpa divisi' => [null, null, User::ROLE_KABAG_DIVISI],
        ];
    }

    #[DataProvider('itStaffMappings')]
    public function test_staff_uses_the_configured_division_role_mapping(
        int $divisionId,
        string $technicianDivisionIds,
        string $adminDivisionIds,
        string $expectedRole,
    ): void {
        config()->set('services.sso.it_technician_division_ids', $technicianDivisionIds);
        config()->set('services.sso.it_division_ids', $adminDivisionIds);
        $user = User::factory()->create(['sso_id' => '1', 'role' => User::ROLE_ADMIN]);
        Http::fake([
            'https://office.example.test/login' => Http::response($this->response()),
            'https://office.example.test/user/info/1' => Http::response(array_replace($this->userInfo(), [
                'Role' => 'staff',
                'divisi_id' => $divisionId,
                'divisi_name' => 'IT',
            ])),
        ]);

        $this->post('/login', ['username' => 'admin', 'password' => 'example-password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $user->refresh();
        $this->assertSame($expectedRole, $user->role);
        $this->assertSame('staff', $user->sso_metadata['office_role']);
        $this->assertSame((string) $divisionId, $user->sso_metadata['office_division_id']);
        $ticket = new Ticket(['status' => Ticket::STATUS_READY_FOR_WORK]);
        $this->assertSame($expectedRole === User::ROLE_IT_DEVELOPER, $user->can('claim', $ticket));
    }

    public static function itStaffMappings(): array
    {
        return [
            'Staff IT menjadi Teknisi' => [13, '13', '', User::ROLE_IT_DEVELOPER],
            'Teknisi mendahului aturan Admin lama' => [13, '13', '13', User::ROLE_IT_DEVELOPER],
            'Staff divisi lain' => [25, '13', '', User::ROLE_STAFF],
            'Admin hanya dari daftar Admin' => [25, '13', '25', User::ROLE_ADMIN],
        ];
    }

    #[DataProvider('kadivDivisionMappings')]
    public function test_kadiv_approval_permissions_follow_the_configured_office_division(
        ?string $configuredDivisionId,
        ?int $divisionId,
        ?string $divisionName,
        string $expectedRole,
        bool $allowNullDivision = false,
    ): void {
        config()->set('services.sso.kadiv_it_division_id', $configuredDivisionId);
        config()->set('services.sso.kadiv_it_allow_null_division', $allowNullDivision);
        Http::fake([
            'https://office.example.test/login' => Http::response($this->response()),
            'https://office.example.test/user/info/1' => Http::response(array_replace($this->userInfo(), [
                'Role' => 'kadiv',
                'divisi_id' => $divisionId,
                'divisi_name' => $divisionName,
            ])),
        ]);

        $this->post('/login', ['username' => 'admin', 'password' => 'example-password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('sso_id', '1')->sole();
        $this->assertSame($expectedRole, $user->role);
        $this->assertSame('kadiv', $user->sso_metadata['office_role']);
        $ticket = new Ticket(['status' => Ticket::STATUS_WAITING_LOA_KADIV_IT]);
        $this->assertSame($expectedRole === User::ROLE_KADIV_IT, $user->can('kadivApprove', $ticket));
    }

    public static function kadivDivisionMappings(): array
    {
        return [
            'IT dan Operasional' => ['25', 25, 'IT dan Operasional', User::ROLE_KADIV_IT],
            'divisi IT dengan ID berbeda' => ['25', 13, 'IT', User::ROLE_KADIV_DIVISI],
            'nama sama dengan ID berbeda' => ['25', 26, 'IT dan Operasional', User::ROLE_KADIV_DIVISI],
            'akun tanpa divisi' => ['25', null, null, User::ROLE_KADIV_DIVISI],
            'akun tanpa divisi dengan aturan aktif' => [null, null, null, User::ROLE_KADIV_IT, true],
            'divisi lain dengan aturan divisi kosong aktif' => ['25', 13, 'IT', User::ROLE_KADIV_DIVISI, true],
            'konfigurasi belum diisi' => [null, 25, 'IT dan Operasional', User::ROLE_KADIV_DIVISI],
        ];
    }

    public function test_staff_and_spv_can_open_ticket_form_but_kabag_kadiv_and_direksi_cannot(): void
    {
        foreach ([User::ROLE_STAFF, User::ROLE_SUPERVISOR] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->get(route('tickets.create'))->assertOk();
        }

        foreach ([User::ROLE_KABAG_DIVISI, User::ROLE_KADIV_DIVISI, User::ROLE_DIREKSI] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->get(route('tickets.create'))->assertForbidden();
        }
    }

    public function test_login_gateway_header_and_quoted_user_info_route_are_used(): void
    {
        config()->set('services.sso.login_authorization', 'test-gateway-key');
        config()->set('services.sso.user_info_url', 'https://office.example.test/user/info/{id_user}/%22%22');
        $loginResponse = $this->response();
        Http::fake([
            'https://office.example.test/login' => Http::response($loginResponse),
            'https://office.example.test/user/info/1/%22%22' => Http::response($this->userInfo()),
        ]);

        $this->post('/login', ['username' => 'admin', 'password' => 'example-password'])
            ->assertRedirect(route('dashboard', absolute: false));

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'test-gateway-key'));
        Http::assertSent(fn ($request) => $request->method() === 'GET'
            && $request->url() === 'https://office.example.test/user/info/1/%22%22'
            && $request->hasHeader('Authorization', $loginResponse['token']));
    }

    public function test_user_info_can_use_separate_configured_authorization_value(): void
    {
        config()->set('services.sso.user_info_authorization', 'test-info-key');
        $loginResponse = $this->response();
        Http::fake([
            'https://office.example.test/login' => Http::response($loginResponse),
            'https://office.example.test/user/info/1' => Http::response($this->userInfo()),
        ]);

        $this->post('/login', ['username' => 'admin', 'password' => 'example-password'])
            ->assertRedirect(route('dashboard', absolute: false));

        Http::assertSent(fn ($request) => $request->method() === 'GET'
            && $request->hasHeader('Authorization', 'test-info-key'));
    }

    public function test_invalid_signature_and_mismatched_user_info_cannot_create_session(): void
    {
        User::factory()->create(['sso_id' => '1']);
        Http::fake(['https://office.example.test/login' => Http::response($this->response('incorrect-secret'))]);

        $this->post('/login', ['username' => 'admin', 'password' => 'example-password'])
            ->assertSessionHasErrors('username');
        $this->assertGuest();

        Http::fake([
            'https://office.example.test/login' => Http::response($this->response('test-secret-only', 2)),
            'https://office.example.test/user/info/2' => Http::response($this->userInfo(1)),
        ]);
        $this->post('/login', ['username' => 'admin', 'password' => 'example-password'])
            ->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_user_info_rejection_blocks_login_without_hs256_secret(): void
    {
        config()->set('services.sso.hs256_secret', null);
        Http::fake([
            'https://office.example.test/login' => Http::response($this->response()),
            'https://office.example.test/user/info/1' => Http::response(['message' => 'Unauthorized'], 401),
        ]);

        $this->post('/login', ['username' => 'admin', 'password' => 'example-password'])
            ->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseHas('external_api_logs', ['operation' => 'user_info', 'http_status' => 401, 'outcome' => 'http_error']);
    }

    public function test_user_info_can_authorize_login_when_hs256_secret_has_not_been_shared(): void
    {
        config()->set('services.sso.hs256_secret', null);
        Http::fake([
            'https://office.example.test/login' => Http::response($this->response()),
            'https://office.example.test/user/info/1' => Http::response($this->userInfo()),
        ]);

        $this->post('/login', ['username' => 'admin', 'password' => 'example-password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['sso_id' => '1', 'email' => 'admin@example.test']);
    }

    public function test_deleted_user_info_blocks_login(): void
    {
        Http::fake([
            'https://office.example.test/login' => Http::response($this->response()),
            'https://office.example.test/user/info/1' => Http::response($this->userInfo(1, '2026-11-18T09:00:00')),
        ]);

        $this->post('/login', ['username' => 'admin', 'password' => 'example-password'])
            ->assertSessionHasErrors('account_inactive');
        $this->assertGuest();
    }

    public function test_office_login_form_uses_username_and_inactive_api_account_is_blocked(): void
    {
        $this->get('/login')->assertOk()->assertSee('name="username"', false);
        Http::fake(['https://office.example.test/login' => Http::response([
            'status' => 403,
            'message' => 'Account disabled',
        ], 403)]);

        $this->post('/login', ['username' => 'admin', 'password' => 'example-password'])
            ->assertSessionHasErrors('account_inactive');

        $this->assertGuest();
    }

    private function response(string $secret = 'test-secret-only', int $id = 1): array
    {
        $header = $this->encode(['alg' => 'HS256', 'typ' => 'JWT']);
        $claims = $this->encode([
            'data' => ['id_user' => $id, 'username' => 'admin'],
            'registered_claims' => [
                'iss' => 'office-app',
                'sub' => 'encrypted-id-'.$id,
                'iat' => time() - 10,
                'exp' => time() + 3600,
            ],
        ]);
        $signature = rtrim(strtr(base64_encode(hash_hmac('sha256', $header.'.'.$claims, $secret, true)), '+/', '-_'), '=');

        return [
            'status' => 200,
            'datas' => ['id_user' => $id, 'username' => 'admin', 'id_encrypt' => 'encrypted-id-'.$id, 'role' => 'admin'],
            'token' => $header.'.'.$claims.'.'.$signature,
            'refresh' => 'private-refresh-token',
        ];
    }

    private function userInfo(int $id = 1, ?string $deletedAt = null): array
    {
        return [
            'IDUser' => $id,
            'UserName' => 'admin',
            'NamaUser' => 'Administrator Jamkrida Jateng',
            'Email' => 'admin@example.test',
            'IDEncrypt' => 'encrypted-id-'.$id,
            'DeletedAt' => $deletedAt,
            'Password' => 'must-never-be-stored',
        ];
    }

    private function encode(array $payload): string
    {
        return rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');
    }
}
