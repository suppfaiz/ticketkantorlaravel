<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OfficeUserSyncTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'test-office-user-sync-token';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.sso.user_sync_token', self::TOKEN);
    }

    public function test_sync_requires_its_own_token(): void
    {
        $payload = ['users' => [$this->officeUser()]];
        $url = route('api.office.users.sync');

        $this->postJson($url, $payload)->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer');
        $this->postJson($url, $payload, ['Authorization' => 'Bearer wrong-token'])->assertUnauthorized();

        config()->set('services.sso.user_sync_token', null);
        $this->sync($payload['users'])->assertServiceUnavailable();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_batch_creates_users_and_reuses_existing_sso_ids_on_retry(): void
    {
        $staff = $this->officeUser();
        $kabag = $this->officeUser([
            'IDUser' => '1202',
            'NamaUser' => 'Rudi Pratama',
            'Email' => 'rudi@example.test',
            'Role' => 'KABAG',
            'divisi_id' => '25',
        ]);

        $this->sync([$staff, $kabag])->assertOk()->assertExactJson([
            'status' => 'success', 'received' => 2, 'created' => 2, 'updated' => 0, 'unchanged' => 0,
        ]);
        $this->sync([$staff, $kabag])->assertOk()->assertJson([
            'created' => 0, 'updated' => 0, 'unchanged' => 2,
        ]);

        $department = Department::where('office_division_id', '25')->sole();
        $this->assertDatabaseHas('users', [
            'sso_id' => '1201', 'role' => User::ROLE_STAFF, 'department_id' => $department->id, 'password' => null,
        ]);
        $this->assertDatabaseHas('users', [
            'sso_id' => '1202', 'role' => User::ROLE_KABAG_DIVISI, 'department_id' => $department->id, 'password' => null,
        ]);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('departments', 1);
    }

    public function test_updates_profile_without_reactivating_a_disabled_user(): void
    {
        $department = Department::create(['code' => 'OPS', 'name' => 'Operasional lama']);
        $existing = User::factory()->create([
            'sso_id' => '1201', 'role' => User::ROLE_STAFF, 'is_active' => false,
            'department' => $department->name, 'department_id' => $department->id,
        ]);

        $this->sync([$this->officeUser(['Role' => null, 'divisi_id' => null, 'divisi_name' => null])])
            ->assertOk()
            ->assertJson(['created' => 0, 'updated' => 1, 'unchanged' => 0]);
        $this->assertDatabaseHas('users', [
            'id' => $existing->id, 'name' => 'Nina Putri', 'email' => 'nina@example.test',
            'role' => User::ROLE_STAFF, 'is_active' => false, 'department_id' => null,
        ]);
        $this->assertSame($existing->password, $existing->fresh()->password);
    }

    public function test_conflicting_email_rolls_back_the_whole_batch(): void
    {
        $local = User::factory()->create(['email' => 'lokal@example.test', 'sso_id' => null]);

        $this->sync([
            $this->officeUser(),
            $this->officeUser(['IDUser' => 1202, 'Email' => 'LOKAL@example.test']),
        ])->assertUnprocessable()->assertJsonValidationErrors('users.1.Email');

        $this->assertNull($local->fresh()->sso_id);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('departments', 0);
    }

    public function test_inconsistent_division_names_roll_back_the_whole_batch(): void
    {
        $this->sync([
            $this->officeUser(),
            $this->officeUser(['IDUser' => 1202, 'Email' => 'rudi@example.test', 'divisi_name' => 'Nama lain']),
        ])->assertUnprocessable()->assertJsonValidationErrors('users.1.divisi_name');

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('departments', 0);
    }

    public function test_rejects_passwords_incomplete_divisions_and_duplicate_sso_ids(): void
    {
        $this->sync([$this->officeUser(['Password' => 'example-only'])])
            ->assertUnprocessable()->assertJsonValidationErrors('users.0');
        $this->sync([$this->officeUser(['divisi_name' => null])])
            ->assertUnprocessable()->assertJsonValidationErrors('users.0.divisi_name');
        $this->sync([$this->officeUser(), $this->officeUser(['IDUser' => '1201', 'Email' => 'rudi@example.test'])])
            ->assertUnprocessable()->assertJsonValidationErrors('users.1.IDUser');
        $this->assertDatabaseCount('users', 0);
    }

    private function sync(array $users): TestResponse
    {
        return $this->postJson(route('api.office.users.sync'), ['users' => $users], [
            'Authorization' => 'Bearer '.self::TOKEN,
        ]);
    }

    private function officeUser(array $overrides = []): array
    {
        return array_replace([
            'IDUser' => 1201,
            'NamaUser' => 'Nina Putri',
            'Email' => 'nina@example.test',
            'Role' => 'staff',
            'divisi_id' => 25,
            'divisi_name' => 'Divisi Operasional',
        ], $overrides);
    }
}
