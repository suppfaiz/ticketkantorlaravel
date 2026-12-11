<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TicketExecutionTest extends TestCase
{
    use RefreshDatabase;

    protected User $developer;
    protected User $otherDeveloper;
    protected User $requester;
    protected User $supervisor;

    protected function setUp(): void
    {
        parent::setUp();

        $dept = Department::create(['name' => 'IT Department', 'code' => 'IT']);

        $this->supervisor = User::factory()->create([
            'role' => User::ROLE_SUPERVISOR,
            'department_id' => $dept->id,
        ]);

        $this->requester = User::factory()->create([
            'role' => User::ROLE_REQUESTER,
            'department_id' => $dept->id,
            'supervisor_id' => $this->supervisor->id,
        ]);

        $this->developer = User::factory()->create([
            'name' => 'Developer Ditugaskan',
            'role' => User::ROLE_IT_DEVELOPER,
            'department_id' => $dept->id,
        ]);

        $this->otherDeveloper = User::factory()->create([
            'name' => 'Developer Lain',
            'role' => User::ROLE_IT_DEVELOPER,
            'department_id' => $dept->id,
        ]);
    }

    public function test_assigned_developer_can_log_activity_notes(): void
    {
        $ticket = Ticket::create([
            'ticket_number' => 'TICK-20261028-0040',
            'requester_id' => $this->requester->id,
            'supervisor_id' => $this->supervisor->id,
            'category' => 'Software',
            'classification' => Ticket::CLASSIFICATION_MINOR,
            'title' => 'Perbaikan Validasi Form Registrasi',
            'description' => 'Validasi nomor HP tidak memeriksa kode area.',
            'status' => Ticket::STATUS_IN_PROGRESS,
            'assigned_to' => $this->developer->id,
        ]);

        $response = $this->actingAs($this->developer)->post(route('tickets.activities.store', $ticket), [
            'activity_type' => 'code_commit',
            'content' => 'Telah menambahkan regex validasi nomor HP Indonesia di file AuthController.',
        ]);

        $response->assertRedirect(route('tickets.show', $ticket));

        $this->assertDatabaseHas('ticket_activity_logs', [
            'ticket_id' => $ticket->id,
            'user_id' => $this->developer->id,
            'activity_type' => 'code_commit',
            'content' => 'Telah menambahkan regex validasi nomor HP Indonesia di file AuthController.',
        ]);
    }

    public function test_assigned_developer_can_complete_work(): void
    {
        Mail::fake();
        $ticket = Ticket::create([
            'ticket_number' => 'TICK-20261028-0041',
            'requester_id' => $this->requester->id,
            'supervisor_id' => $this->supervisor->id,
            'category' => 'Software',
            'classification' => Ticket::CLASSIFICATION_MINOR,
            'title' => 'Export Data Transaksi Harian',
            'description' => 'Penambahan kolom nama kasir pada export excel.',
            'status' => Ticket::STATUS_IN_PROGRESS,
            'assigned_to' => $this->developer->id,
        ]);

        $detailUrl = route('tickets.show', $ticket);
        $completionUrl = route('tickets.complete-work', $ticket);
        $this->actingAs($this->developer)->get($detailUrl)
            ->assertOk()
            ->assertSeeTextInOrder(['Serahkan hasil pekerjaan', 'Kirim Hasil ke Pemohon', 'Catat progres']);

        $this->from($detailUrl)->post($completionUrl, ['completion_notes' => str_repeat('a', 2001)])
            ->assertRedirect($detailUrl)
            ->assertSessionHasErrorsIn('completion', 'completion_notes');
        $this->get($detailUrl)->assertOk()->assertSee('Catatan penyelesaian maksimal 2000 karakter.');
        $this->assertSame(Ticket::STATUS_IN_PROGRESS, $ticket->fresh()->status);

        $ticket->activityLogs()->create([
            'user_id' => $this->developer->id,
            'activity_type' => 'progress_note',
            'content' => 'Perbaikan sedang diuji.',
            'created_at' => now(),
        ]);

        $response = $this->post($completionUrl, [
            'completion_notes' => 'Fitur telah selesai dideploy ke server staging. Kolom nama kasir telah muncul.',
        ]);

        $response->assertRedirect(route('tickets.show', $ticket));
        $fresh = $ticket->fresh();

        $this->assertSame(Ticket::STATUS_WAITING_USER_REVIEW, $fresh->status);
        $this->assertNotNull($fresh->work_completed_at);

        $this->assertDatabaseHas('ticket_audit_logs', [
            'ticket_id' => $ticket->id,
            'actor_id' => $this->developer->id,
            'action' => 'IT_DEV_COMPLETE_WORK',
            'to_status' => Ticket::STATUS_WAITING_USER_REVIEW,
        ]);
        $notification = $this->requester->unreadNotifications()->sole();
        $this->assertSame('Hasil pekerjaan siap diperiksa', $notification->data['title']);
        $this->assertSame($ticket->id, $notification->data['ticket_id']);

        $this->actingAs($this->requester)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Perlu tindakan Anda')
            ->assertSee($ticket->ticket_number);
        $this->get($detailUrl)
            ->assertOk()
            ->assertSeeTextInOrder([
                'Hasil siap diperiksa',
                'Konfirmasi hasil',
                'Aktivitas terakhir',
                'Hasil Dikirim ke Pemohon',
                'Lihat 1 aktivitas sebelumnya',
                'Perbaikan sedang diuji.',
            ]);
    }

    public function test_assigned_developer_can_release_ticket_to_pool_and_keep_reason(): void
    {
        $ticket = Ticket::create([
            'ticket_number' => 'TICK-20261028-0044',
            'requester_id' => $this->requester->id,
            'supervisor_id' => $this->supervisor->id,
            'category' => 'Software',
            'classification' => Ticket::CLASSIFICATION_MINOR,
            'title' => 'Perbaikan Aplikasi Internal',
            'description' => 'Aplikasi internal perlu perbaikan akses dan tampilan.',
            'status' => Ticket::STATUS_IN_PROGRESS,
            'assigned_to' => $this->developer->id,
        ]);

        $reason = 'Perlu dialihkan kepada teknisi lain.';
        $this->actingAs($this->developer)
            ->post(route('tickets.release-to-pool', $ticket), ['reason' => $reason])
            ->assertRedirect(route('tickets.show', $ticket));

        $this->assertSame(Ticket::STATUS_READY_FOR_WORK, $ticket->fresh()->status);
        $this->assertNull($ticket->fresh()->assigned_to);
        $this->assertDatabaseHas('ticket_activity_logs', [
            'ticket_id' => $ticket->id,
            'user_id' => $this->developer->id,
            'activity_type' => 'release_to_pool',
            'content' => "Tiket dikembalikan ke Pool Antrean oleh {$this->developer->name}. Alasan: {$reason}",
        ]);
    }

    public function test_other_developer_cannot_log_activity_or_complete_work(): void
    {
        $ticket = Ticket::create([
            'ticket_number' => 'TICK-20261028-0042',
            'requester_id' => $this->requester->id,
            'supervisor_id' => $this->supervisor->id,
            'category' => 'Software',
            'classification' => Ticket::CLASSIFICATION_MINOR,
            'title' => 'Optimasi Index Database',
            'description' => 'Query laporan lambat di akhir bulan.',
            'status' => Ticket::STATUS_IN_PROGRESS,
            'assigned_to' => $this->developer->id,
        ]);

        // Other developer tries to log activity
        $responseActivity = $this->actingAs($this->otherDeveloper)->post(route('tickets.activities.store', $ticket), [
            'activity_type' => 'progress_note',
            'content' => 'Catatan penyusup.',
        ]);
        $responseActivity->assertForbidden();

        // Other developer tries to complete work
        $responseComplete = $this->actingAs($this->otherDeveloper)->post(route('tickets.complete-work', $ticket), [
            'completion_notes' => 'Mencoba menandai selesai tiket orang lain.',
        ]);
        $responseComplete->assertForbidden();
    }

    public function test_assigned_developer_can_complete_work_with_short_or_empty_notes(): void
    {
        $ticket = Ticket::create([
            'ticket_number' => 'TICK-20261028-0043',
            'requester_id' => $this->requester->id,
            'supervisor_id' => $this->supervisor->id,
            'category' => 'Hardware',
            'classification' => Ticket::CLASSIFICATION_MINOR,
            'title' => 'Testing Flow Selesai Cepat',
            'description' => 'Pengujian klik selesai oleh developer.',
            'status' => Ticket::STATUS_IN_PROGRESS,
            'assigned_to' => $this->developer->id,
        ]);

        $response = $this->actingAs($this->developer)->post(route('tickets.complete-work', $ticket), [
            'completion_notes' => '',
        ]);

        $response->assertRedirect(route('tickets.show', $ticket));
        $this->assertSame(Ticket::STATUS_WAITING_USER_REVIEW, $ticket->fresh()->status);
    }

    public function test_technician_can_claim_ticket_with_another_technician(): void
    {
        Mail::fake();
        $ticket = Ticket::create([
            'ticket_number' => 'TICK-CLAIM-TEAM-01',
            'requester_id' => $this->requester->id,
            'category' => 'Software',
            'title' => 'Ambil tiket bersama rekan',
            'description' => 'Tiket ditangani oleh dua teknisi IT.',
            'status' => Ticket::STATUS_READY_FOR_WORK,
        ]);
        $detailUrl = route('tickets.show', $ticket);
        $claimUrl = route('tickets.self-assign', $ticket);

        $this->actingAs($this->developer)->get($detailUrl)
            ->assertOk()->assertSee('Pilih rekan teknisi')->assertSee($this->otherDeveloper->name);
        $this->from($detailUrl)->post($claimUrl, ['technician_ids' => [$this->requester->id]])
            ->assertRedirect($detailUrl)->assertSessionHasErrors('technician_ids.0');
        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id, 'status' => Ticket::STATUS_READY_FOR_WORK, 'assigned_to' => null,
        ]);
        $this->assertDatabaseCount('ticket_collaborators', 0);

        $this->post($claimUrl, ['technician_ids' => [$this->otherDeveloper->id]])->assertRedirect($detailUrl);
        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id, 'status' => Ticket::STATUS_IN_PROGRESS, 'assigned_to' => $this->developer->id,
        ]);
        $this->assertDatabaseHas('ticket_collaborators', [
            'ticket_id' => $ticket->id, 'user_id' => $this->otherDeveloper->id,
        ]);
        $notification = $this->otherDeveloper->unreadNotifications()->sole();
        $this->assertSame($ticket->id, $notification->data['ticket_id']);
        $this->actingAs($this->otherDeveloper)->get(route('tickets.index', ['developer_queue' => 'active']))
            ->assertOk()->assertSee($ticket->ticket_number);
        $this->post(route('tickets.activities.store', $ticket), ['content' => 'Progres dari teknisi kedua'])
            ->assertRedirect($detailUrl);
    }

    public function test_active_technician_can_join_work_already_taken_by_a_colleague(): void
    {
        Mail::fake();
        Storage::fake('local');
        $this->otherDeveloper->update(['department_id' => null, 'department' => 'Operasional IT']);

        $ticket = Ticket::create([
            'ticket_number' => 'TICK-JOIN-TEAM-01',
            'requester_id' => $this->requester->id,
            'category' => 'Software',
            'title' => 'Lanjutkan pengerjaan bersama',
            'description' => 'Teknisi kedua bergabung saat pekerjaan sudah berjalan.',
            'status' => Ticket::STATUS_IN_PROGRESS,
            'assigned_to' => $this->developer->id,
        ]);
        $detailUrl = route('tickets.show', $ticket);
        $joinUrl = route('tickets.collaborators.join', $ticket);
        $completionUrl = route('tickets.complete-work', $ticket);
        $this->actingAs($this->requester->fresh())->post($joinUrl)->assertForbidden();
        $this->actingAs($this->developer->fresh())->post($joinUrl)->assertForbidden();

        $this->actingAs($this->otherDeveloper->fresh())->get($detailUrl)
            ->assertOk()->assertSee('Ikut kerjakan')->assertSee('action="'.$joinUrl.'"', false)
            ->assertDontSee('Kirim Hasil ke Pemohon');
        $this->post($joinUrl, ['user_id' => $this->requester->id])->assertRedirect($detailUrl.'#activities');
        $this->post($joinUrl)->assertRedirect($detailUrl.'#activities');
        $this->assertDatabaseCount('ticket_collaborators', 1);
        $this->assertDatabaseHas('ticket_collaborators', ['ticket_id' => $ticket->id, 'user_id' => $this->otherDeveloper->id]);
        $this->assertSame($this->developer->id, $ticket->fresh()->assigned_to);
        $this->assertSame(Ticket::STATUS_IN_PROGRESS, $ticket->fresh()->status);
        $this->assertSame('collaborator_joined', $this->developer->unreadNotifications()->sole()->data['event']);

        $this->get($detailUrl)->assertOk()->assertDontSee('Ikut kerjakan')
            ->assertSeeTextInOrder(['Tim pengerjaan', $this->developer->name, 'IT Department', $this->otherDeveloper->name, 'Operasional IT'])
            ->assertSeeTextInOrder(['Petugas terkait', 'IT Department', $this->developer->name, 'Operasional IT', $this->otherDeveloper->name])
            ->assertSee('Kirim Hasil ke Pemohon');
        $this->get(route('tickets.index', ['developer_queue' => 'active']))->assertOk()->assertSee($ticket->ticket_number);
        $this->post(route('tickets.activities.store', $ticket), ['content' => 'Progres setelah bergabung'])->assertRedirect($detailUrl);

        $this->travelTo(Carbon::parse('2026-12-10 21:05:00', 'UTC'));
        $this->post($completionUrl, [
            'completion_notes' => 'Hasil sudah diperiksa oleh tim.',
            'attachment' => UploadedFile::fake()->create('hasil.pdf', 30, 'application/pdf'),
        ])->assertRedirect($detailUrl);
        $this->assertSame(Ticket::STATUS_WAITING_USER_REVIEW, $ticket->fresh()->status);
        $this->assertNotNull($ticket->fresh()->work_completed_at);
        $this->assertDatabaseHas('ticket_activity_logs', [
            'ticket_id' => $ticket->id, 'user_id' => $this->otherDeveloper->id, 'activity_type' => 'work_completion',
        ]);
        $this->assertDatabaseHas('ticket_audit_logs', [
            'ticket_id' => $ticket->id, 'actor_id' => $this->otherDeveloper->id, 'action' => 'IT_DEV_COMPLETE_WORK',
        ]);
        $attachment = $ticket->attachments()->sole();
        $this->assertSame($this->otherDeveloper->id, $attachment->uploader_id);
        Storage::disk('local')->assertExists($attachment->stored_path);
        $this->assertSame(1, $this->requester->unreadNotifications()->where('data->title', 'Hasil pekerjaan siap diperiksa')->count());

        $this->get($detailUrl)->assertOk()
            ->assertSee('11 Des 2026, 04:05 WIB')
            ->assertSeeTextInOrder([
                'Linimasa waktu', 'Pekerjaan Selesai', $this->otherDeveloper->name, '11/12/2026 04:05 WIB',
            ]);
        $this->post($joinUrl)->assertForbidden();
        $this->actingAs($this->developer)->post($completionUrl)->assertForbidden();
        $this->assertSame(1, $ticket->activityLogs()->where('activity_type', 'work_completion')->count());
    }

    public function test_primary_technician_can_add_multiple_collaborators_to_work_on_a_ticket(): void
    {
        Mail::fake();
        $thirdDeveloper = User::factory()->create(['role' => User::ROLE_IT_DEVELOPER]);
        $ticket = Ticket::create([
            'ticket_number' => 'TICK-20261210-TEST',
            'requester_id' => $this->requester->id,
            'category' => 'Software',
            'title' => 'Pengerjaan bersama',
            'description' => 'Dua teknisi tambahan ikut mengerjakan tiket ini.',
            'status' => Ticket::STATUS_IN_PROGRESS,
            'assigned_to' => $this->developer->id,
        ]);
        $teamUrl = route('tickets.collaborators.store', $ticket);
        $detailUrl = route('tickets.show', $ticket);
        $payload = ['technician_ids' => [$this->otherDeveloper->id, $thirdDeveloper->id]];

        $this->actingAs($this->otherDeveloper)->post($teamUrl, $payload)->assertForbidden();
        $this->actingAs($this->developer)->get($detailUrl)->assertOk()
            ->assertSee('Tambah teknisi')
            ->assertSee('action="'.$teamUrl.'"', false);
        $this->post($teamUrl, ['technician_ids' => [$this->requester->id]])
            ->assertSessionHasErrors('technician_ids.0');
        $this->post($teamUrl, $payload)->assertRedirect($detailUrl.'#activities');
        $this->post($teamUrl, $payload)->assertRedirect($detailUrl.'#activities');
        $this->assertDatabaseCount('ticket_collaborators', 2);
        $this->assertSame($this->developer->id, $ticket->fresh()->assigned_to);
        $this->assertSame('collaborator_added', $this->otherDeveloper->unreadNotifications()->sole()->data['event']);

        $this->actingAs($this->otherDeveloper)->get(route('dashboard'))->assertOk()->assertSee($ticket->ticket_number);
        $this->get(route('tickets.index', ['developer_queue' => 'active']))->assertOk()->assertSee($ticket->ticket_number);
        $this->get($detailUrl)->assertOk()->assertSee($thirdDeveloper->name)->assertSee('Kirim Hasil ke Pemohon');
        $this->post(route('tickets.activities.store', $ticket), ['content' => 'Pemeriksaan oleh rekan teknisi'])
            ->assertRedirect($detailUrl);
        $this->actingAs($this->developer)->delete(route('tickets.collaborators.destroy', [$ticket, $this->otherDeveloper]))
            ->assertRedirect($detailUrl.'#activities');
        $this->actingAs($this->otherDeveloper)->post(route('tickets.activities.store', $ticket), ['content' => 'Catatan'])
            ->assertForbidden();
        $this->post(route('tickets.complete-work', $ticket))->assertForbidden();
        $this->actingAs($this->developer)->post(route('tickets.release-to-pool', $ticket), ['reason' => 'Dialihkan ke tim lain'])
            ->assertRedirect($detailUrl);
        $this->assertDatabaseCount('ticket_collaborators', 0);
        $this->assertSame(Ticket::STATUS_READY_FOR_WORK, $ticket->fresh()->status);
    }
}
