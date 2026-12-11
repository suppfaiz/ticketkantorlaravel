<?php

namespace Tests\Feature;

use App\Models\ExternalLoaTransaction;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use App\Services\Contracts\LoaServiceInterface;
use Tests\TestCase;

class OfficeLoaPollingTest extends TestCase
{
    use RefreshDatabase;

    public function test_external_loa_resolves_supervisor_and_polling_advances_ticket_once(): void
    {
        config()->set('services.loa.driver', 'api');
        config()->set('services.loa.api_url', 'https://loa.example.test/api');
        config()->set('services.loa.api_key', 'test-api-key');

        $requester = User::factory()->create([
            'sso_id' => '456',
            'supervisor_id' => null,
            'role' => User::ROLE_REQUESTER,
        ]);

        Http::fake([
            'https://loa.example.test/api/approvals' => Http::response([
                'reference_id' => 'LOA-123',
                'decision' => 'waiting',
                'approver' => ['id_user' => 789, 'name' => 'Atasan dari LOA'],
            ], 202),
            'https://loa.example.test/api/approvals/LOA-123' => Http::response([
                'reference_id' => 'LOA-123',
                'approval_level' => 'supervisor',
                'decision' => 'approved',
                'notes' => 'Disetujui',
            ]),
        ]);

        $this->actingAs($requester)->post('/tickets', [
            'title' => 'Permohonan akses aplikasi',
            'category' => 'Software',
            'description' => 'Saya membutuhkan akses aplikasi untuk pekerjaan kantor.',
        ])->assertRedirect();

        $ticket = Ticket::where('requester_id', $requester->id)->firstOrFail();
        $this->assertNull($ticket->supervisor_id);
        $this->assertSame(Ticket::STATUS_WAITING_SUPERVISOR, $ticket->status);
        $transaction = ExternalLoaTransaction::where('ticket_id', $ticket->id)->firstOrFail();
        $this->assertSame('LOA-123', $transaction->external_reference_id);

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'https://loa.example.test/api/approvals'
            && $request['requester']['id_user'] === '456');

        $this->artisan('loa:poll')->assertExitCode(0);
        $this->assertSame(Ticket::STATUS_WAITING_IT_HEAD, $ticket->fresh()->status);
        $this->assertDatabaseHas('external_api_logs', ['service' => 'loa', 'operation' => 'dispatch', 'http_status' => 202, 'ticket_id' => $ticket->id]);
        $this->assertDatabaseHas('external_api_logs', ['service' => 'loa', 'operation' => 'poll_status', 'http_status' => 200, 'ticket_id' => $ticket->id]);
        $this->assertSame(ExternalLoaTransaction::DECISION_APPROVED, $transaction->fresh()->decision);
        $this->assertNotNull($ticket->fresh()->approved_by_supervisor_at);

        $auditCount = $ticket->auditLogs()->count();
        $this->artisan('loa:poll')->assertExitCode(0);
        $this->assertSame($auditCount, $ticket->auditLogs()->count());
    }

    public function test_api_mode_rejects_local_approval_and_mismatched_loa_reference(): void
    {
        config()->set('services.loa.driver', 'api');
        config()->set('services.loa.api_url', 'https://loa.example.test/api');
        config()->set('services.loa.api_key', 'test-api-key');

        $requester = User::factory()->create(['sso_id' => '456', 'supervisor_id' => null, 'role' => User::ROLE_REQUESTER]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        Http::fake([
            'https://loa.example.test/api/approvals' => Http::response(['reference_id' => 'LOA-123'], 202),
            'https://loa.example.test/api/approvals/LOA-123' => Http::response([
                'reference_id' => 'OTHER',
                'decision' => 'approved',
            ]),
        ]);

        $this->actingAs($requester)->post('/tickets', [
            'title' => 'Permohonan akses aplikasi',
            'category' => 'Software',
            'description' => 'Saya membutuhkan akses aplikasi untuk pekerjaan kantor.',
        ])->assertRedirect();

        $ticket = Ticket::where('requester_id', $requester->id)->firstOrFail();
        $this->actingAs($admin)
            ->post("/tickets/{$ticket->id}/supervisor-approve", ['notes' => 'Lewati LOA'])
            ->assertForbidden();

        $this->artisan('loa:poll')->assertExitCode(0);
        $this->assertSame(Ticket::STATUS_WAITING_SUPERVISOR, $ticket->fresh()->status);
        $this->assertSame(ExternalLoaTransaction::DECISION_WAITING,
            ExternalLoaTransaction::where('ticket_id', $ticket->id)->firstOrFail()->decision);
    }

    public function test_kadiv_polling_dispatches_next_direksi_approval(): void
    {
        config()->set('services.loa.driver', 'api');
        config()->set('services.loa.api_url', 'https://loa.example.test/api');
        config()->set('services.loa.api_key', 'test-api-key');

        $requester = User::factory()->create(['sso_id' => '456', 'role' => User::ROLE_REQUESTER]);
        $ticket = Ticket::create([
            'ticket_number' => 'TICK-20261118-0999',
            'requester_id' => $requester->id,
            'category' => 'Software',
            'title' => 'Perubahan aplikasi kantor',
            'description' => 'Perubahan alur kerja aplikasi kantor.',
            'classification' => Ticket::CLASSIFICATION_MAJOR,
            'status' => Ticket::STATUS_WAITING_LOA_KADIV_IT,
        ]);

        Http::fake(function ($request) {
            if ($request->method() === 'POST') {
                return Http::response([
                    'reference_id' => $request['approval_level'] === 'kadiv_it_ops' ? 'LOA-KADIV' : 'LOA-DIREKSI',
                ], 202);
            }

            return Http::response([
                'reference_id' => 'LOA-KADIV',
                'approval_level' => 'kadiv_it_ops',
                'decision' => 'approved',
            ]);
        });

        app(LoaServiceInterface::class)->dispatch($ticket, ExternalLoaTransaction::LEVEL_KADIV_IT_OPS, []);
        $this->artisan('loa:poll')->assertExitCode(0);

        $this->assertSame(Ticket::STATUS_WAITING_LOA_DIREKSI, $ticket->fresh()->status);
        $this->assertDatabaseHas('external_loa_transactions', [
            'ticket_id' => $ticket->id,
            'approval_level' => ExternalLoaTransaction::LEVEL_DIREKSI,
            'external_reference_id' => 'LOA-DIREKSI',
        ]);
    }

    public function test_webhook_is_disabled_when_polling_mode_has_no_webhook_secret(): void
    {
        config()->set('services.loa.driver', 'api');
        config()->set('services.loa.webhook_secret', '');

        $this->postJson('/api/v1/webhooks/loa-decision', [
            'idempotency_key' => 'unknown',
            'decision' => 'approved',
        ])->assertStatus(503);
    }
}
