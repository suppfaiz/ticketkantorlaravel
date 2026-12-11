<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DepartmentDisplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_assignment_is_visible_in_user_and_ticket_lists(): void
    {
        $department = Department::create(['code' => 'ALT', 'name' => 'Alternate Distribution']);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $requester = User::factory()->create(['name' => 'Amanda E', 'role' => User::ROLE_REQUESTER]);

        Ticket::create([
            'ticket_number' => 'TICK-DEPT-0001',
            'requester_id' => $requester->id,
            'category' => 'Software',
            'title' => 'Permintaan Akses Aplikasi',
            'description' => 'Permintaan akses untuk pekerjaan operasional.',
            'status' => Ticket::STATUS_DRAFT,
        ]);

        $this->actingAs($admin)->patch(route('admin.users.update', $requester), [
            'name' => 'Amanda E',
            'email' => $requester->email,
            'role' => User::ROLE_REQUESTER,
            'department_id' => $department->id,
            'is_active' => '1',
        ])->assertRedirect(route('admin.users.index'));

        $this->assertSame($department->id, $requester->fresh()->department_id);
        $this->assertSame('Alternate Distribution', $requester->fresh()->department);

        $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Alternate Distribution');

        $this->actingAs($requester)->get(route('tickets.index'))
            ->assertOk()
            ->assertSee('Amanda E')
            ->assertSee('Alternate Distribution')
            ->assertDontSee('Tanpa Departemen');
    }

    public function test_legacy_ticket_with_missing_requester_is_visible_in_work_queue_and_detail(): void
    {
        $developer = User::factory()->create(['role' => User::ROLE_IT_DEVELOPER]);
        // Reproduce legacy SQLite data inside the test transaction, which is rolled back.
        DB::statement('PRAGMA defer_foreign_keys = ON');
        $ticket = Ticket::create([
            'ticket_number' => 'TICK-LEGACY-0001',
            'requester_id' => $developer->id + 1,
            'category' => 'Software',
            'title' => 'Tiket lama',
            'description' => 'Akun pemohon sudah tidak ada di database.',
            'status' => Ticket::STATUS_READY_FOR_WORK,
        ]);
        $this->assertNull($ticket->requester);
        $ticket->attachments()->create([
            'uploader_id' => $ticket->requester_id,
            'file_name' => 'lampiran-lama.pdf',
            'stored_path' => 'tickets/lampiran-lama.pdf',
            'file_size_bytes' => 1024,
            'mime_type' => 'application/pdf',
            'created_at' => now(),
        ]);

        $this->actingAs($developer)->get(route('tickets.index', ['status' => Ticket::STATUS_READY_FOR_WORK]))
            ->assertOk()
            ->assertSee($ticket->ticket_number)
            ->assertSee('Pemohon tidak tersedia');

        $this->get(route('dashboard'))->assertOk()->assertSee('Pemohon tidak tersedia');
        $this->get(route('tickets.show', $ticket))->assertOk()
            ->assertSee('Pemohon tidak tersedia')
            ->assertSee('lampiran-lama.pdf')
            ->assertSee('Pengunggah tidak tersedia');
        $this->get(route('tickets.print', $ticket))->assertOk()->assertSee('Pemohon tidak tersedia');
    }
}
