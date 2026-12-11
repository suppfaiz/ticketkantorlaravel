<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class TicketService
{
    protected AuditTrailService $auditTrailService;

    protected TicketStateMachine $stateMachine;

    public function __construct(
        AuditTrailService $auditTrailService,
        TicketStateMachine $stateMachine,
        private DivisionLoaApprover $divisionLoaApprover,
    ) {
        $this->auditTrailService = $auditTrailService;
        $this->stateMachine = $stateMachine;
    }

    /**
     * Generate collision-safe ticket number: TICK-YYYYMMDD-XXXX
     */
    public function generateTicketNumber(): string
    {
        $todayPrefix = 'TICK-'.date('Ymd').'-';

        return DB::transaction(function () use ($todayPrefix) {
            $latest = Ticket::where('ticket_number', 'LIKE', $todayPrefix.'%')
                ->lockForUpdate()
                ->orderByDesc('ticket_number')
                ->value('ticket_number');

            if ($latest) {
                $lastSequence = (int) substr($latest, -4);
                $newSequence = str_pad((string) ($lastSequence + 1), 4, '0', STR_PAD_LEFT);
            } else {
                $newSequence = '0001';
            }

            return $todayPrefix.$newSequence;
        });
    }

    public function submissionApprover(User $requester, ?Ticket $draft = null): ?User
    {
        return $this->submissionPlan($requester, $draft)[0];
    }

    /** @return array{?User, ?int, ?string} */
    private function submissionPlan(User $requester, ?Ticket $draft = null): array
    {
        if (in_array(config('services.loa.driver'), ['api', 'enterprise'], true)) {
            if (blank($requester->sso_id)) {
                throw ValidationException::withMessages([
                    'supervisor' => 'ID pengguna API belum terhubung. Hubungi administrator sebelum mengajukan tiket.',
                ]);
            }

            return [null, null, null];
        }

        $divisionReviewer = $this->divisionLoaApprover->resolve($requester);
        if ($divisionReviewer) {
            return [$divisionReviewer, (int) $requester->department_id, $divisionReviewer->isDivisionHead() ? 'kabag_divisi' : 'supervisor'];
        }

        $approver = $draft?->supervisor ?? $requester->supervisor;
        if ((! $approver || $approver->is($requester)) && ($requester->isSupervisor() || $requester->isAdmin())) {
            return [null, null, null];
        }

        if (! $approver) {
            throw ValidationException::withMessages([
                'supervisor' => 'Approver belum ditetapkan. Hubungi administrator untuk mengatur atasan langsung atau jalur LOA divisi Anda.',
            ]);
        }

        if (! $approver->is_active || ! $approver->isEligibleLoaApprover() || $approver->is($requester)) {
            throw ValidationException::withMessages([
                'supervisor' => 'Atasan langsung tidak berwenang menyetujui tiket ini. Hubungi administrator untuk memperbarui LOA.',
            ]);
        }

        return [$approver, null, null];
    }

    private function submissionStatus(?User $approver): string
    {
        return $approver || in_array(config('services.loa.driver'), ['api', 'enterprise'], true)
            ? Ticket::STATUS_WAITING_SUPERVISOR
            : Ticket::STATUS_WAITING_IT_HEAD;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<UploadedFile>  $attachments
     */
    public function createTicket(User $requester, array $data, array $attachments = []): Ticket
    {
        return DB::transaction(function () use ($requester, $data, $attachments) {
            [$approver, $loaDepartmentId, $loaStageCode] = $this->submissionPlan($requester);
            $isDraft = (bool) ($data['is_draft'] ?? false);
            $status = $isDraft
                ? Ticket::STATUS_DRAFT
                : $this->submissionStatus($approver);

            $ticket = Ticket::create([
                'ticket_number' => $this->generateTicketNumber(),
                'requester_id' => $requester->id,
                'supervisor_id' => $approver?->id ?? ($status === Ticket::STATUS_WAITING_IT_HEAD ? $requester->id : null),
                'loa_department_id' => $loaDepartmentId,
                'loa_stage_code' => $loaStageCode,
                'category' => $data['category'],
                'priority' => $data['priority'] ?? 'Low',
                'title' => $data['title'],
                'description' => $data['description'],
                'status' => $status,
                'submitted_at' => $isDraft ? null : now(),
                'approved_by_supervisor_at' => $status === Ticket::STATUS_WAITING_IT_HEAD ? now() : null,
            ]);

            // Save attachments to private storage
            foreach ($attachments as $file) {
                if ($file instanceof UploadedFile) {
                    $storedPath = $file->store('tickets/'.$ticket->id, 'local');
                    TicketAttachment::create([
                        'ticket_id' => $ticket->id,
                        'uploader_id' => $requester->id,
                        'file_name' => $file->getClientOriginalName(),
                        'stored_path' => $storedPath,
                        'file_size_bytes' => $file->getSize(),
                        'mime_type' => $file->getClientMimeType(),
                        'created_at' => now(),
                    ]);
                }
            }

            // Record audit log
            $this->auditTrailService->log(
                ticket: $ticket,
                actor: $requester,
                action: $isDraft ? 'SAVE_DRAFT' : 'SUBMIT_TICKET',
                fromStatus: null,
                toStatus: $status,
                remarks: $isDraft ? 'Tiket disimpan sebagai draf' : 'Tiket baru berhasil diajukan'
            );

            if (! $isDraft) {
                $this->stateMachine->dispatchStatusNotification(
                    $ticket,
                    $status,
                    $requester,
                    $approver?->isDivisionHead()
                        ? 'Permohonan tiket baru menunggu persetujuan Kabag Divisi.'
                        : 'Permohonan tiket baru berhasil diajukan.'
                );
            }

            return $ticket;
        });
    }

    public function submitDraft(Ticket $ticket, User $actor): Ticket
    {
        return DB::transaction(function () use ($ticket, $actor) {
            $ticket = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            if ($ticket->status !== Ticket::STATUS_DRAFT) {
                throw ValidationException::withMessages(['status' => 'Tiket ini sudah tidak berstatus Draf.']);
            }

            return $this->transitionDraft($ticket, $actor);
        });
    }

    private function transitionDraft(Ticket $ticket, User $actor): Ticket
    {
        [$approver, $loaDepartmentId, $loaStageCode] = $this->submissionPlan($ticket->requester, $ticket);
        $ticket->update([
            'supervisor_id' => $approver?->id,
            'loa_department_id' => $loaDepartmentId,
            'loa_stage_code' => $loaStageCode,
            'submitted_at' => now(),
        ]);
        $ticket->setRelation('supervisor', $approver);

        return $this->stateMachine->transition(
            ticket: $ticket,
            toStatus: $this->submissionStatus($approver),
            actor: $actor,
            action: 'SUBMIT_DRAFT_TICKET',
            remarks: 'Draf tiket diajukan resmi oleh pemohon.'
        );
    }

    /**
     * Resubmit/update ticket post-revision.
     *
     * @param  array<string, mixed>  $data
     * @param  array<UploadedFile>  $attachments
     */
    public function updateTicket(Ticket $ticket, User $requester, array $data, array $attachments = []): Ticket
    {
        return DB::transaction(function () use ($ticket, $requester, $data, $attachments) {
            $ticket = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            if (! $requester->can('update', $ticket)) {
                throw ValidationException::withMessages(['status' => 'Tiket sudah tidak dapat diubah.']);
            }

            $ticket->update([
                'category' => $data['category'] ?? $ticket->category,
                'priority' => $data['priority'] ?? $ticket->priority,
                'title' => $data['title'] ?? $ticket->title,
                'description' => $data['description'] ?? $ticket->description,
            ]);

            if ($ticket->status === Ticket::STATUS_DRAFT) {
                $this->transitionDraft($ticket, $requester);
            }

            // Save new attachments
            foreach ($attachments as $file) {
                if ($file instanceof UploadedFile) {
                    $storedPath = $file->store('tickets/'.$ticket->id, 'local');
                    TicketAttachment::create([
                        'ticket_id' => $ticket->id,
                        'uploader_id' => $requester->id,
                        'file_name' => $file->getClientOriginalName(),
                        'stored_path' => $storedPath,
                        'file_size_bytes' => $file->getSize(),
                        'mime_type' => $file->getClientMimeType(),
                        'created_at' => now(),
                    ]);
                }
            }

            // Resubmit if in revision status
            if ($ticket->status === Ticket::STATUS_REVISION_REQUESTER ||
                $ticket->status === Ticket::STATUS_REVISION_BY_IT_HEAD) {

                $bypassesSupervisor = ! in_array(config('services.loa.driver'), ['api', 'enterprise'], true)
                    && ($ticket->requester->isSupervisor() || $ticket->requester->isAdmin())
                    && (! $ticket->supervisor_id || (int) $ticket->supervisor_id === (int) $ticket->requester_id);

                $targetStatus = $bypassesSupervisor
                    ? Ticket::STATUS_WAITING_IT_HEAD
                    : Ticket::STATUS_WAITING_SUPERVISOR;

                $action = ($ticket->status === Ticket::STATUS_REVISION_BY_IT_HEAD)
                    ? 'RESUBMIT_TO_SUPERVISOR_AFTER_IT_REVISION'
                    : 'RESUBMIT_TICKET';

                $this->stateMachine->transition(
                    ticket: $ticket,
                    toStatus: $targetStatus,
                    actor: $requester,
                    action: $action,
                    remarks: 'Tiket diperbarui dan diajukan kembali oleh pemohon'
                );
            }

            return $ticket;
        });
    }
}
