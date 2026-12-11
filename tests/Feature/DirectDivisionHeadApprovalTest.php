<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\LoaAssignment;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketEventNotification;
use Database\Seeders\LoaLevelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DirectDivisionHeadApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private User $kabag;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.loa.driver' => 'local']);
        $this->seed(LoaLevelSeeder::class);

        $division = Department::create(['name' => 'Divisi Alternate', 'code' => 'ALT', 'office_division_id' => '12']);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->staff = User::factory()->create(['department_id' => $division->id, 'role' => User::ROLE_STAFF]);
        $this->kabag = User::factory()->create(['department_id' => $division->id, 'role' => User::ROLE_KABAG_DIVISI]);

        foreach (['supervisor' => null, 'kabag_divisi' => User::ROLE_KABAG_DIVISI] as $code => $role) {
            $division->loaAssignments()->where('code', $code)->sole()->update([
                'reviewer_mode' => $role === null ? LoaAssignment::MODE_SKIP : LoaAssignment::MODE_ROLE,
                'approver_role' => $role,
                'valid_from' => today()->toDateString(),
                'valid_to' => today()->toDateString(),
                'is_active' => true,
                'created_by' => $admin->id,
            ]);
        }
    }

    public function test_staff_can_submit_directly_to_the_assigned_kabag(): void
    {
        Notification::fake();
        $this->actingAs($this->staff)->get(route('tickets.create'))
            ->assertOk()->assertSee('Kabag Divisi')->assertSee($this->kabag->name);
        $this->post(route('tickets.store'), $this->ticketData())->assertSessionHasNoErrors();

        $ticket = Ticket::sole();
        $this->assertEquals($this->kabag->id, $ticket->supervisor_id);
        $this->assertNull($this->staff->fresh()->supervisor_id);
        $this->assertSame(Ticket::STATUS_WAITING_SUPERVISOR, $ticket->status);
        Notification::assertSentTo($this->kabag, TicketEventNotification::class);

        $otherKabag = User::factory()->create(['role' => User::ROLE_KABAG_DIVISI, 'department_id' => $this->staff->department_id]);
        $this->actingAs($otherKabag)->get(route('tickets.show', $ticket))->assertForbidden();
        $this->post(route('tickets.supervisor-approve', $ticket))->assertForbidden();

        $this->actingAs($this->kabag)->get(route('dashboard'))->assertOk()->assertSee($ticket->title);
        $this->get(route('tickets.index'))->assertOk()->assertSee($ticket->title);
        $this->post(route('tickets.supervisor-approve', $ticket))->assertSessionHasNoErrors();
        $this->assertSame(Ticket::STATUS_WAITING_IT_HEAD, $ticket->fresh()->status);
    }

    public function test_draft_submission_recovers_missing_approver_from_loa(): void
    {
        $this->actingAs($this->staff)->post(route('tickets.store'), [
            ...$this->ticketData(),
            'is_draft' => '1',
        ])->assertSessionHasNoErrors();
        $ticket = Ticket::sole();
        $this->assertSame(Ticket::STATUS_DRAFT, $ticket->status);
        $ticket->update(['supervisor_id' => null]);

        $this->post(route('tickets.submit-draft', $ticket))->assertSessionHasNoErrors();
        $this->assertSame(Ticket::STATUS_WAITING_SUPERVISOR, $ticket->fresh()->status);
        $this->assertEquals($this->kabag->id, $ticket->fresh()->supervisor_id);
    }

    public function test_missing_or_invalid_configuration_never_auto_assigns_a_kabag(): void
    {
        $spv = LoaAssignment::where('reviewer_mode', LoaAssignment::MODE_SKIP)->sole();
        $spv->update(['is_active' => false]);
        $this->staff->update(['supervisor_id' => $this->kabag->id]);
        $this->actingAs($this->staff)->post(route('tickets.store'), $this->ticketData())
            ->assertSessionHasErrors('supervisor');

        $spv->update(['is_active' => true]);
        $this->kabag->update(['is_active' => false]);
        $this->post(route('tickets.store'), $this->ticketData())->assertSessionHasErrors('supervisor');
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_role_assignment_follows_the_new_division_head_for_new_tickets(): void
    {
        $this->actingAs($this->staff)->post(route('tickets.store'), $this->ticketData())->assertSessionHasNoErrors();
        $first = Ticket::sole();
        $this->assertEquals($this->kabag->id, $first->supervisor_id);

        $this->kabag->update(['role' => User::ROLE_STAFF]);
        $replacement = User::factory()->create([
            'department_id' => $this->staff->department_id,
            'role' => User::ROLE_KABAG_DIVISI,
        ]);
        $this->post(route('tickets.store'), [
            ...$this->ticketData(),
            'title' => 'Permohonan baru setelah pergantian Kabag',
        ])->assertSessionHasNoErrors();

        $this->assertEquals($replacement->id, Ticket::latest('id')->firstOrFail()->supervisor_id);
        $this->assertEquals($this->kabag->id, $first->fresh()->supervisor_id);
    }

    public function test_role_assignment_holds_submission_without_exactly_one_active_division_head(): void
    {
        $this->kabag->update(['is_active' => false]);
        User::factory()->create(['role' => User::ROLE_KABAG_DIVISI]);

        $this->actingAs($this->staff)->post(route('tickets.store'), $this->ticketData())
            ->assertSessionHasErrors(['supervisor' => 'Belum ada Kabag aktif di divisi Anda. Hubungi administrator agar tiket bisa diteruskan.']);

        $this->kabag->update(['is_active' => true]);
        User::factory()->create(['department_id' => $this->staff->department_id, 'role' => User::ROLE_KABAG_DIVISI]);
        $this->post(route('tickets.store'), $this->ticketData())
            ->assertSessionHasErrors(['supervisor' => 'Ada lebih dari satu Kabag aktif di divisi Anda. Hubungi administrator agar tiket bisa diteruskan.']);
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_major_ticket_follows_roles_from_spv_to_direksi(): void
    {
        Notification::fake();
        LoaAssignment::where('department_id', $this->staff->department_id)->where('code', 'supervisor')->sole()->update([
            'reviewer_mode' => LoaAssignment::MODE_ROLE,
            'approver_role' => User::ROLE_SUPERVISOR,
            'valid_from' => today()->toDateString(),
            'is_active' => true,
        ]);

        $spv = User::factory()->create(['department_id' => $this->staff->department_id, 'role' => User::ROLE_SUPERVISOR]);
        $itHead = User::factory()->create(['role' => User::ROLE_IT_HEAD]);
        $kadiv = User::factory()->create(['role' => User::ROLE_KADIV_IT]);
        $direksi = User::factory()->create(['role' => User::ROLE_DIREKSI]);

        $this->actingAs($this->staff)->post(route('tickets.store'), $this->ticketData())->assertSessionHasNoErrors();
        $ticket = Ticket::sole();
        $this->assertEquals($spv->id, $ticket->supervisor_id);
        $this->assertSame('supervisor', $ticket->loa_stage_code);

        $this->actingAs($spv)->post(route('tickets.supervisor-approve', $ticket))->assertSessionHasNoErrors();
        $this->assertEquals($this->kabag->id, $ticket->fresh()->supervisor_id);
        $this->assertSame('kabag_divisi', $ticket->fresh()->loa_stage_code);
        $this->post(route('tickets.supervisor-approve', $ticket))->assertForbidden();

        $this->actingAs($this->kabag)->post(route('tickets.supervisor-approve', $ticket))->assertSessionHasNoErrors();
        $this->assertSame(Ticket::STATUS_WAITING_IT_HEAD, $ticket->fresh()->status);

        $otherDivision = Department::create(['name' => 'Divisi Operasional', 'code' => 'OPS', 'office_division_id' => '25']);
        $otherStaff = User::factory()->create(['department_id' => $otherDivision->id, 'role' => User::ROLE_STAFF]);
        $otherTicket = Ticket::create([
            ...$this->ticketData(),
            'ticket_number' => 'TICK-20261207-0002',
            'status' => Ticket::STATUS_WAITING_IT_HEAD,
            'requester_id' => $otherStaff->id,
            'loa_department_id' => $otherDivision->id,
        ]);

        foreach ([$ticket, $otherTicket] as $majorTicket) {
            $this->actingAs($itHead)->post(route('tickets.it-head-classify-approve', $majorTicket), [
                'classification' => Ticket::CLASSIFICATION_MAJOR,
                'priority' => 'High',
            ])->assertSessionHasNoErrors();
            $this->assertSame(Ticket::STATUS_WAITING_LOA_KADIV_IT, $majorTicket->fresh()->status);
            $this->actingAs($direksi)->post(route('tickets.kadiv-approve', $majorTicket))->assertForbidden();
            $this->actingAs($kadiv)->post(route('tickets.kadiv-approve', $majorTicket))->assertSessionHasNoErrors();
            $this->assertSame(Ticket::STATUS_WAITING_LOA_DIREKSI, $majorTicket->fresh()->status);
            $this->actingAs($direksi)->post(route('tickets.direksi-approve', $majorTicket))->assertSessionHasNoErrors();
            $this->assertSame(Ticket::STATUS_WAITING_MAJOR_MEETING, $majorTicket->fresh()->status);
        }
    }

    private function ticketData(): array
    {
        return [
            'title' => 'Permohonan monitor ruang pelatihan',
            'category' => 'Hardware',
            'description' => 'Monitor yang digunakan di ruang pelatihan perlu diganti.',
        ];
    }
}
