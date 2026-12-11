<?php

namespace App\Services;

use App\Models\ExternalLoaTransaction;
use App\Models\Ticket;
use App\Services\Contracts\LoaServiceInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class EnterpriseLoaService implements LoaServiceInterface
{
    protected string $apiUrl;
    protected string $apiKey;
    protected string $webhookSecret;

    public function __construct()
    {
        $this->apiUrl = rtrim((string) config('services.loa.api_url', 'https://loa.kantor.com/api/v1'), '/');
        $this->apiKey = (string) config('services.loa.api_key', '');
        $this->webhookSecret = (string) config('services.loa.webhook_secret', '');
    }

    /**
     * Dispatch approval request with Idempotency-Key.
     */
    public function dispatch(Ticket $ticket, string $approvalLevel, array $approverData): ExternalLoaTransaction
    {
        $previous = ExternalLoaTransaction::where('ticket_id', $ticket->id)
            ->where('approval_level', $approvalLevel)
            ->latest('id')
            ->first();
        $attempt = ExternalLoaTransaction::where('ticket_id', $ticket->id)
            ->where('approval_level', $approvalLevel)
            ->count() + 1;
        $idempotencyKey = $previous && $previous->decision === ExternalLoaTransaction::DECISION_WAITING
            ? $previous->idempotency_key
            : hash('sha256', "LOA_{$ticket->id}_{$approvalLevel}_{$ticket->ticket_number}_{$attempt}");
        $payload = [
            'ticket_id' => $ticket->id,
            'ticket_number' => $ticket->ticket_number,
            'title' => $ticket->title,
            'classification' => $ticket->classification,
            'approval_level' => $approvalLevel,
            'requester' => ['id_user' => $ticket->requester?->sso_id],
        ];

        $payloadHash = hash('sha256', json_encode($payload));

        $transaction = ExternalLoaTransaction::firstOrCreate(
            ['idempotency_key' => $idempotencyKey],
            [
                'ticket_id' => $ticket->id,
                'approval_level' => $approvalLevel,
                'sync_status' => ExternalLoaTransaction::SYNC_PENDING,
                'decision' => ExternalLoaTransaction::DECISION_WAITING,
                'dispatched_at' => now(),
                'dispatch_payload_hash' => $payloadHash,
            ]
        );

        if (blank($payload['requester']['id_user'])) {
            $transaction->update([
                'sync_status' => ExternalLoaTransaction::SYNC_FAILED,
                'last_error_message' => 'ID pengguna API pemohon belum tersedia.',
            ]);

            return $transaction;
        }

        $response = null;
        $startedAt = microtime(true);
        $endpoint = "{$this->apiUrl}/approvals";
        try {
            $response = Http::timeout(5)
                ->withHeaders([
                    'Idempotency-Key' => $idempotencyKey,
                    'X-Api-Key' => $this->apiKey,
                    'Accept' => 'application/json',
                ])
                ->post($endpoint, $payload);
            app(ExternalApiAuditService::class)->recordResponse(
                'loa', 'dispatch', 'POST', $endpoint, $response, $startedAt,
                $ticket->requester?->sso_id, $ticket->id,
            );

            if ($response->successful() || $response->status() === 202) {
                $data = $response->json();
                $referenceId = is_array($data) ? ($data['reference_id'] ?? $data['loa_id'] ?? null) : null;
                if (blank($referenceId)) {
                    $transaction->update([
                        'sync_status' => ExternalLoaTransaction::SYNC_FAILED,
                        'last_error_message' => 'Respons LOA tidak memiliki reference_id.',
                    ]);

                    return $transaction;
                }

                $transaction->update([
                    'external_reference_id' => $referenceId,
                    'sync_status' => ExternalLoaTransaction::SYNC_SYNCED,
                    'last_error_message' => null,
                    'response_payload' => $data,
                ]);
            } else {
                $transaction->update([
                    'sync_status' => ExternalLoaTransaction::SYNC_FAILED,
                    'last_error_message' => "API LOA mengembalikan HTTP {$response->status()} saat membuat approval.",
                ]);
            }
        } catch (\Throwable $e) {
            if ($response === null) {
                app(ExternalApiAuditService::class)->recordConnectionError(
                    'loa', 'dispatch', 'POST', $endpoint, $startedAt,
                    $ticket->requester?->sso_id, $ticket->id,
                );
            }
            Log::error("LOA API dispatch failure for Ticket #{$ticket->id}: " . $e->getMessage());
            $transaction->update([
                'sync_status' => ExternalLoaTransaction::SYNC_FAILED,
                'last_error_message' => $e->getMessage(),
            ]);
        }

        return $transaction;
    }

    /**
     * Poll status of pending transaction.
     */
    public function pollStatus(ExternalLoaTransaction $transaction): array
    {
        if (! $transaction->external_reference_id) {
            return ['status' => 'pending', 'decision' => 'waiting'];
        }

        $response = null;
        $startedAt = microtime(true);
        $endpoint = "{$this->apiUrl}/approvals/{$transaction->external_reference_id}";
        try {
            $response = Http::timeout(5)
                ->withHeaders(['X-Api-Key' => $this->apiKey])
                ->get($endpoint);
            app(ExternalApiAuditService::class)->recordResponse(
                'loa', 'poll_status', 'GET', $endpoint, $response, $startedAt,
                $transaction->ticket?->requester?->sso_id, $transaction->ticket_id,
            );

            if ($response->successful()) {
                $data = $response->json();
                if (! is_array($data)
                    || ($data['reference_id'] ?? $data['loa_id'] ?? null) !== $transaction->external_reference_id
                    || (isset($data['approval_level']) && $data['approval_level'] !== $transaction->approval_level)) {
                    $transaction->update(['last_error_message' => 'Respons status LOA tidak cocok dengan transaksi.']);

                    return ['status' => 'sync_failed', 'decision' => $transaction->decision];
                }

                $decision = strtolower((string) ($data['decision'] ?? 'waiting'));
                if (! in_array($decision, [
                    ExternalLoaTransaction::DECISION_WAITING,
                    ExternalLoaTransaction::DECISION_APPROVED,
                    ExternalLoaTransaction::DECISION_REJECTED,
                    ExternalLoaTransaction::DECISION_REVISION,
                ], true)) {
                    $transaction->update(['last_error_message' => 'Keputusan status LOA tidak dikenal.']);

                    return ['status' => 'sync_failed', 'decision' => $transaction->decision];
                }

                $transaction->update([
                    'last_error_message' => null,
                    'response_payload' => array_merge(
                        $transaction->response_payload ?? [],
                        $data,
                    ),
                ]);

                if ($decision !== ExternalLoaTransaction::DECISION_WAITING) {
                    app(LoaDecisionProcessor::class)->apply($transaction, $decision, $data['notes'] ?? null);
                }

                return ['status' => 'synced', 'decision' => $decision, 'notes' => $data['notes'] ?? null];
            }

            $transaction->update(['last_error_message' => "API LOA mengembalikan HTTP {$response->status()} saat membaca status."]);
        } catch (\Throwable $e) {
            if ($response === null) {
                app(ExternalApiAuditService::class)->recordConnectionError(
                    'loa', 'poll_status', 'GET', $endpoint, $startedAt,
                    $transaction->ticket?->requester?->sso_id, $transaction->ticket_id,
                );
            }
            Log::error("LOA API polling error: " . $e->getMessage());
            $transaction->update(['last_error_message' => 'Tidak dapat membaca status dari API LOA.']);
        }

        return ['status' => 'sync_failed', 'decision' => $transaction->decision];
    }

    /**
     * Process inbound webhook.
     */
    public function processWebhook(array $payload, string $signature): array
    {
        if ($this->webhookSecret === '') {
            return ['valid' => false, 'error' => 'Webhook LOA tidak diaktifkan.'];
        }

        $computed = hash_hmac('sha256', request()->getContent(), $this->webhookSecret);
        if (! hash_equals($computed, $signature)) {
            return ['valid' => false, 'error' => 'Tanda tangan webhook tidak cocok.'];
        }

        $idempotencyKey = $payload['idempotency_key'] ?? null;
        $transaction = ExternalLoaTransaction::where('idempotency_key', $idempotencyKey)->first();

        if (! $transaction) {
            return ['valid' => false, 'error' => 'Transaksi LOA tidak ditemukan.'];
        }

        if (isset($payload['external_reference_id']) && $payload['external_reference_id'] !== $transaction->external_reference_id) {
            return ['valid' => false, 'error' => 'Reference ID LOA tidak sesuai.'];
        }

        if (isset($payload['approval_level']) && $payload['approval_level'] !== $transaction->approval_level) {
            return ['valid' => false, 'error' => 'Tahap LOA tidak sesuai.'];
        }

        $decision = strtolower((string) ($payload['decision'] ?? 'waiting'));
        if (! in_array($decision, [
            ExternalLoaTransaction::DECISION_WAITING,
            ExternalLoaTransaction::DECISION_APPROVED,
            ExternalLoaTransaction::DECISION_REJECTED,
            ExternalLoaTransaction::DECISION_REVISION,
        ], true)) {
            return ['valid' => false, 'error' => 'Keputusan LOA tidak dikenal.'];
        }
        $transaction->update([
            'response_payload' => array_merge(
                $transaction->response_payload ?? [],
                $payload,
            ),
        ]);

        return ['valid' => true, 'decision' => $decision, 'transaction' => $transaction];
    }

    /**
     * Retry failed dispatch with identical Idempotency-Key.
     */
    public function retry(ExternalLoaTransaction $transaction): ExternalLoaTransaction
    {
        $transaction->increment('retry_count');
        $transaction->update(['sync_status' => ExternalLoaTransaction::SYNC_PENDING]);

        return $this->dispatch($transaction->ticket, $transaction->approval_level, []);
    }
}
