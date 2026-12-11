<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\TicketActivityLog;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\TicketNotificationService;
use App\Services\TicketStateMachine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TicketAssignmentController extends Controller
{
    protected AuditTrailService $auditTrailService;

    public function __construct(AuditTrailService $auditTrailService)
    {
        $this->auditTrailService = $auditTrailService;
    }

    public function selfAssign(Request $request, Ticket $ticket, TicketNotificationService $notifications): RedirectResponse
    {
        $this->authorize('selfAssign', $ticket);
        $user = $request->user();

        $claimed = DB::transaction(function () use ($request, $ticket, $user) {
            $affected = Ticket::whereKey($ticket->id)
                ->where('status', Ticket::STATUS_READY_FOR_WORK)
                ->whereNull('assigned_to')
                ->update([
                    'assigned_to' => $user->id,
                    'status' => Ticket::STATUS_IN_PROGRESS,
                    'work_started_at' => now(),
                    'updated_at' => now(),
                ]);

            if ($affected === 0) {
                return null;
            }

            $current = $ticket->fresh();
            $this->auditTrailService->log(
                ticket: $current,
                actor: $user,
                action: 'IT_DEV_SELF_ASSIGN',
                fromStatus: Ticket::STATUS_READY_FOR_WORK,
                toStatus: Ticket::STATUS_IN_PROGRESS,
                remarks: "Tiket diambil oleh {$user->name}."
            );
            $this->attachCollaborators($request, $current, required: false);

            return $current;
        }, 3);

        if ($claimed === null) {
            return redirect()->route('tickets.show', $ticket)
                ->with('error', 'Tiket ini baru saja diambil oleh anggota Tim IT yang lain.');
        }

        $notifications->statusChanged(
            $claimed,
            Ticket::STATUS_IN_PROGRESS,
            $user,
            "Tiket mulai dikerjakan oleh {$user->name}.",
        );

        return redirect()->route('tickets.show', $ticket)
            ->with('success', "Anda berhasil mengambil tiket {$ticket->ticket_number}. Tiket kini berstatus Dalam Pengerjaan.");
    }

    public function joinWork(Request $request, Ticket $ticket, TicketNotificationService $notifications): RedirectResponse
    {
        $actor = $request->user();
        $lead = DB::transaction(function () use ($ticket, $actor) {
            $current = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $this->authorize('joinWork', $current);

            if ($current->collaborators()->syncWithoutDetaching([$actor->id])['attached'] === []) {
                return null;
            }

            $this->auditTrailService->log(
                ticket: $current,
                actor: $actor,
                action: 'IT_JOIN_WORK',
                remarks: 'Bergabung ke tim pengerjaan.',
                payloadDiff: ['technician_ids_added' => [$actor->id]],
            );

            return $current->assignedTo;
        }, 3);

        if ($lead) {
            $notifications->notifyUsers(
                ticket: $ticket,
                recipients: [$lead],
                event: 'collaborator_joined',
                title: 'Rekan bergabung ke tim pengerjaan',
                message: "{$actor->name} ikut menangani tiket ini.",
                actor: $actor,
            );
        }

        return redirect(route('tickets.show', $ticket).'#activities')
            ->with('success', 'Anda bergabung ke tim pengerjaan tiket ini.');
    }

    public function addCollaborators(Request $request, Ticket $ticket, TicketNotificationService $notifications): RedirectResponse
    {
        $actor = $request->user();
        $addedIds = DB::transaction(function () use ($request, $ticket) {
            $current = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $this->authorize('manageCollaborators', $current);

            return $this->attachCollaborators($request, $current, required: true);
        }, 3);

        if ($addedIds !== []) {
            $notifications->notifyUsers(
                ticket: $ticket,
                recipients: User::whereKey($addedIds)->get(),
                event: 'collaborator_added',
                title: 'Anda bergabung dalam tim pengerjaan',
                message: 'Anda ditugaskan untuk ikut menangani tiket ini.',
                actor: $actor,
            );
        }

        return redirect(route('tickets.show', $ticket).'#activities')
            ->with('success', 'Tim pengerjaan sudah diperbarui.');
    }

    private function attachCollaborators(Request $request, Ticket $ticket, bool $required): array
    {
        $data = $request->validate([
            'technician_ids' => [$required ? 'required' : 'sometimes', 'array', 'list'],
            'technician_ids.*' => [
                'bail', 'required', 'integer', 'distinct',
                Rule::notIn([$ticket->assigned_to]),
                Rule::exists('users', 'id')->where('role', User::ROLE_IT_DEVELOPER)->where('is_active', true),
            ],
        ], [
            'technician_ids.required' => 'Pilih minimal satu rekan teknisi.',
            'technician_ids.*.not_in' => 'Teknisi utama sudah termasuk dalam tim pengerjaan.',
            'technician_ids.*.exists' => 'Pilih rekan dengan akun teknisi IT yang aktif.',
        ]);

        $ids = $data['technician_ids'] ?? [];
        if ($ids === []) {
            return [];
        }

        $addedIds = $ticket->collaborators()->syncWithoutDetaching($ids)['attached'];
        if ($addedIds !== []) {
            $this->auditTrailService->log(
                ticket: $ticket,
                actor: $request->user(),
                action: 'IT_ADD_COLLABORATORS',
                remarks: 'Menambahkan rekan ke tim pengerjaan.',
                payloadDiff: ['technician_ids_added' => $addedIds],
            );
        }

        return $addedIds;
    }

    public function removeCollaborator(Request $request, Ticket $ticket, User $collaborator): RedirectResponse
    {
        DB::transaction(function () use ($request, $ticket, $collaborator) {
            $current = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $this->authorize('manageCollaborators', $current);
            if ($current->collaborators()->detach($collaborator->id)) {
                $this->auditTrailService->log(
                    ticket: $current,
                    actor: $request->user(),
                    action: 'IT_REMOVE_COLLABORATOR',
                    remarks: 'Melepas rekan dari tim pengerjaan.',
                    payloadDiff: ['technician_id_removed' => $collaborator->id],
                );
            }
        }, 3);

        return redirect(route('tickets.show', $ticket).'#activities')
            ->with('success', 'Tim pengerjaan sudah diperbarui.');
    }

    /**
     * Kembalikan tiket yang sedang dikerjakan kembali ke Pool Antrean (Siap Dikerjakan).
     */
    public function releaseToPool(
        Request $request,
        Ticket $ticket,
        TicketStateMachine $stateMachine
    ): RedirectResponse {
        $this->authorize('releaseToPool', $ticket);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'reason.required' => 'Alasan pelepasan tiket ke antrean wajib diisi.',
            'reason.min' => 'Alasan pelepasan minimal 5 karakter.',
        ]);

        $actor = $request->user();
        $reason = trim($validated['reason']);
        DB::transaction(function () use ($ticket, $actor, $reason, $stateMachine) {
            $current = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $this->authorize('releaseToPool', $current);
            $previousDevName = $current->assignedTo?->name ?? $actor->name;

            TicketActivityLog::create([
                'ticket_id' => $current->id,
                'user_id' => $actor->id,
                'activity_type' => 'release_to_pool',
                'content' => "Tiket dikembalikan ke Pool Antrean oleh {$actor->name}. Alasan: {$reason}",
                'created_at' => now(),
            ]);

            $current->update(['assigned_to' => null]);
            $current->collaborators()->detach();
            $stateMachine->transition(
                ticket: $current,
                toStatus: Ticket::STATUS_READY_FOR_WORK,
                actor: $actor,
                action: 'IT_DEV_RELEASE_TO_POOL',
                remarks: "Penugasan {$previousDevName} dilepas kembali ke Pool Siap Dikerjakan. Alasan: {$reason}"
            );
        });

        return redirect()->route('tickets.show', $ticket)
            ->with('success', "Tiket {$ticket->ticket_number} telah dikembalikan ke Pool Antrean (Siap Dikerjakan).");
    }
}
