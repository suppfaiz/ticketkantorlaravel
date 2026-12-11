<?php

namespace App\Services;

use App\Models\ExternalLoaTransaction;
use App\Models\Ticket;
use App\Services\Contracts\LoaServiceInterface;
use Illuminate\Support\Facades\DB;

class LoaDecisionProcessor
{
    public function __construct(private readonly TicketStateMachine $stateMachine) {}

    public function apply(ExternalLoaTransaction $transaction, string $decision, ?string $notes = null): bool
    {
        if (! in_array($decision, [
            ExternalLoaTransaction::DECISION_APPROVED,
            ExternalLoaTransaction::DECISION_REJECTED,
            ExternalLoaTransaction::DECISION_REVISION,
        ], true)) {
            return false;
        }

        $dispatchDireksi = false;

        $changed = DB::transaction(function () use ($transaction, $decision, $notes, &$dispatchDireksi): bool {
            $locked = ExternalLoaTransaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            $ticket = Ticket::whereKey($locked->ticket_id)->lockForUpdate()->firstOrFail();

            if ($locked->decision !== ExternalLoaTransaction::DECISION_WAITING) {
                return false;
            }

            $expectedStatus = match ($locked->approval_level) {
                ExternalLoaTransaction::LEVEL_SUPERVISOR => Ticket::STATUS_WAITING_SUPERVISOR,
                ExternalLoaTransaction::LEVEL_KADIV_IT_OPS => Ticket::STATUS_WAITING_LOA_KADIV_IT,
                ExternalLoaTransaction::LEVEL_DIREKSI => Ticket::STATUS_WAITING_LOA_DIREKSI,
                default => null,
            };

            if ($ticket->status !== $expectedStatus) {
                $locked->update([
                    'decision' => $decision,
                    'decided_at' => now(),
                    'last_error_message' => 'Keputusan LOA tiba ketika status tiket sudah berubah; tiket tidak diubah.',
                ]);

                return false;
            }

            $nextStatus = match (true) {
                $decision === ExternalLoaTransaction::DECISION_APPROVED && $locked->approval_level === ExternalLoaTransaction::LEVEL_SUPERVISOR => Ticket::STATUS_WAITING_IT_HEAD,
                $decision === ExternalLoaTransaction::DECISION_APPROVED && $locked->approval_level === ExternalLoaTransaction::LEVEL_KADIV_IT_OPS => Ticket::STATUS_WAITING_LOA_DIREKSI,
                $decision === ExternalLoaTransaction::DECISION_APPROVED && $locked->approval_level === ExternalLoaTransaction::LEVEL_DIREKSI => Ticket::STATUS_WAITING_MAJOR_MEETING,
                $decision === ExternalLoaTransaction::DECISION_REJECTED && $locked->approval_level === ExternalLoaTransaction::LEVEL_SUPERVISOR => Ticket::STATUS_REJECTED_SUPERVISOR,
                $decision === ExternalLoaTransaction::DECISION_REJECTED && $locked->approval_level === ExternalLoaTransaction::LEVEL_KADIV_IT_OPS => Ticket::STATUS_REJECTED_KADIV_IT,
                $decision === ExternalLoaTransaction::DECISION_REJECTED && $locked->approval_level === ExternalLoaTransaction::LEVEL_DIREKSI => Ticket::STATUS_REJECTED_DIREKSI,
                $decision === ExternalLoaTransaction::DECISION_REVISION && $locked->approval_level === ExternalLoaTransaction::LEVEL_SUPERVISOR => Ticket::STATUS_REVISION_REQUESTER,
                default => null,
            };

            if ($nextStatus === null) {
                $locked->update([
                    'decision' => $decision,
                    'decided_at' => now(),
                    'last_error_message' => 'Keputusan LOA belum didukung pada tahap ini; tiket tidak diubah.',
                ]);

                return false;
            }

            $this->stateMachine->transition(
                ticket: $ticket,
                toStatus: $nextStatus,
                actor: null,
                action: 'LOA_'.strtoupper($locked->approval_level).'_'.strtoupper($decision),
                remarks: $notes ?: 'Keputusan LOA eksternal',
                externalTransactionId: $locked->id,
            );

            $locked->update([
                'decision' => $decision,
                'decided_at' => now(),
                'last_error_message' => null,
            ]);

            $dispatchDireksi = $decision === ExternalLoaTransaction::DECISION_APPROVED
                && $locked->approval_level === ExternalLoaTransaction::LEVEL_KADIV_IT_OPS;

            return true;
        });

        if ($changed && $dispatchDireksi) {
            app(LoaServiceInterface::class)->dispatch(
                $transaction->ticket()->firstOrFail(),
                ExternalLoaTransaction::LEVEL_DIREKSI,
                [],
            );
        }

        return $changed;
    }
}
