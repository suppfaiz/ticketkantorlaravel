<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_office_profile_shows_email_role_and_division_from_user_info(): void
    {
        config()->set('services.sso.driver', 'office');
        $division = Department::create([
            'code' => 'OFFICE-25',
            'name' => 'Divisi Operasional',
            'office_division_id' => '25',
        ]);
        $user = User::factory()->create([
            'email' => 'pegawai@example.test',
            'role' => User::ROLE_SUPERVISOR,
            'department_id' => $division->id,
            'sso_metadata' => ['office_role' => 'spv', 'office_division_id' => '25'],
        ]);

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertSee('pegawai@example.test')
            ->assertSee('SPV')
            ->assertSee('Divisi Operasional')
            ->assertDontSee('name="email"', false);

        $this->actingAs($user)->patch('/profile', [
            'name' => 'Changed',
            'email' => 'changed@example.test',
        ])->assertForbidden();
    }

    public function test_office_profile_explains_when_division_is_null(): void
    {
        config()->set('services.sso.driver', 'office');
        $user = User::factory()->create(['department_id' => null, 'department' => null]);

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertSee('Belum tersedia dari User Info');
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }
}
