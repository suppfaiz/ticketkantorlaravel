<?php

namespace App\Http\Controllers;

use App\Http\Requests\SupervisorApprovalRequest;
use App\Http\Requests\SupervisorRejectRequest;
use App\Http\Requests\SupervisorReviseRequest;
use App\Models\Ticket;
use App\Services\AuditTrailService;
use App\Services\DivisionLoaApprover;
use App\Services\TicketStateMachine;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupervisorApprovalController extends Controller
{
    protected TicketStateMachine $stateMachine;

    public function __construct(TicketStateMachine $stateMachine)
    {
        $this->stateMachine = $stateMachine;
    }

    public function approve(SupervisorApprovalRequest $request, Ticket $ticket): RedirectResponse
    {
        $this->withLockedApproval($ticket, 'supervisorApprove', function (Ticket $current) use ($request) {
            if ($current->loa_department_id && $current->loa_stage_code === 'supervisor') {
                $kabag = app(DivisionLoaApprover::class)->resolveDivisionHead($current->loa_department_id, $current->requester);
                $current->update(['supervisor_id' => $kabag->id, 'loa_stage_code' => 'kabag_divisi']);
                $current->setRelation('supervisor', $kabag);
                app(AuditTrailService::class)->log(
                    ticket: $current,
                    actor: $request->user(),
                    action: 'SPV_APPROVE_FORWARD_TO_KABAG',
                    remarks: $request->input('notes') ?? 'SPV menyetujui dan meneruskan ke Kabag Divisi.',
                );
                $this->stateMachine->dispatchStatusNotification($current, $current->status, $request->user(), 'Tiket menunggu persetujuan Kabag Divisi.');

                return;
            }

            $this->stateMachine->transition(
                ticket: $current,
                toStatus: Ticket::STATUS_WAITING_IT_HEAD,
                actor: $request->user(),
                action: 'SUPERVISOR_APPROVE',
                remarks: $request->input('notes') ?? 'Disetujui oleh Atasan Langsung'
            );
        });

        if ($ticket->loa_department_id && $ticket->loa_stage_code === 'supervisor') {
            return redirect()->route('tickets.show', $ticket)->with('success', 'Tiket diteruskan ke Kabag Divisi.');
        }

        return redirect()->route('tickets.show', $ticket)
            ->with('success', "Tiket {$ticket->ticket_number} telah disetujui dan diteruskan ke Kepala Bagian IT.");
    }

    public function reject(SupervisorRejectRequest $request, Ticket $ticket): RedirectResponse
    {
        $this->withLockedApproval($ticket, 'supervisorReject', fn (Ticket $current) => $this->stateMachine->transition(
            ticket: $current,
            toStatus: Ticket::STATUS_REJECTED_SUPERVISOR,
            actor: $request->user(),
            action: 'SUPERVISOR_REJECT',
            remarks: $request->input('reason')
        ));

        return redirect()->route('tickets.show', $ticket)
            ->with('success', "Tiket {$ticket->ticket_number} telah ditolak.");
    }

    public function revise(SupervisorReviseRequest $request, Ticket $ticket): RedirectResponse
    {
        $this->withLockedApproval($ticket, 'supervisorRevise', fn (Ticket $current) => $this->stateMachine->transition(
            ticket: $current,
            toStatus: Ticket::STATUS_REVISION_REQUESTER,
            actor: $request->user(),
            action: 'SUPERVISOR_REQUEST_REVISION',
            remarks: $request->input('revision_notes')
        ));

        return redirect()->route('tickets.show', $ticket)
            ->with('success', "Tiket {$ticket->ticket_number} dikembalikan ke pemohon untuk revisi.");
    }

    private function withLockedApproval(Ticket $ticket, string $ability, Closure $decision): void
    {
        DB::transaction(function () use ($ticket, $ability, $decision) {
            $current = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            if ($current->status !== $ticket->status || $current->loa_stage_code !== $ticket->loa_stage_code) {
                throw ValidationException::withMessages(['status' => 'Tahap persetujuan sudah berubah. Muat ulang tiket.']);
            }

            $this->authorize($ability, $current);
            $decision($current);
        });
    }
}
