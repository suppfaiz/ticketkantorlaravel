<?php

use App\Http\Controllers\AdminLoaController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\ApprovalDelegationController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExecutiveLoaApprovalController;
use App\Http\Controllers\ItHeadApprovalController;
use App\Http\Controllers\MeetingMinutesController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SupervisorApprovalController;
use App\Http\Controllers\TicketActivityController;
use App\Http\Controllers\TicketAssignmentController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TicketMeetingController;
use App\Http\Controllers\TicketReviewController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');

    Route::get('/tickets-calendar', [TicketController::class, 'calendar'])->name('tickets.calendar');
    Route::get('/tickets-export', [TicketController::class, 'exportCsv'])->name('tickets.export');
    Route::get('/tickets/{ticket}/print', [TicketController::class, 'print'])->name('tickets.print');
    Route::post('/tickets/{ticket}/submit-draft', [TicketController::class, 'submitDraft'])->name('tickets.submit-draft');
    Route::post('/tickets/{ticket}/cancel', [TicketController::class, 'cancel'])->name('tickets.cancel');
    Route::resource('tickets', TicketController::class);

    // Strictly Admin-Only User, Department & Request Category Management
    Route::middleware(['admin.only'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
        Route::patch('/users/{user}', [AdminUserController::class, 'update'])->name('users.update');
        Route::post('/departments', [AdminUserController::class, 'storeDepartment'])->name('departments.store');
        Route::delete('/departments/{department}', [AdminUserController::class, 'destroyDepartment'])->name('departments.destroy');
        Route::post('/categories', [AdminUserController::class, 'storeCategory'])->name('categories.store');
        Route::patch('/categories/{category}', [AdminUserController::class, 'updateCategory'])->name('categories.update');
        Route::delete('/categories/{category}', [AdminUserController::class, 'destroyCategory'])->name('categories.destroy');
        Route::get('/delegations', [ApprovalDelegationController::class, 'index'])->name('delegations.index');
        Route::post('/delegations', [ApprovalDelegationController::class, 'store'])->name('delegations.store');
        Route::delete('/delegations/{delegation}', [ApprovalDelegationController::class, 'destroy'])->name('delegations.destroy');
        Route::get('/loa', [AdminLoaController::class, 'index'])->name('loa.index');
        Route::post('/loa/assignments', [AdminLoaController::class, 'storeAssignment'])->name('loa.assignments.store');
        Route::put('/loa/assignments/{assignment}', [AdminLoaController::class, 'updateAssignment'])->name('loa.assignments.update');
        Route::patch('/loa/assignments/{assignment}/deactivate', [AdminLoaController::class, 'deactivateAssignment'])->name('loa.assignments.deactivate');
        Route::patch('/loa/levels/{level}', [AdminLoaController::class, 'updateLevel'])->name('loa.levels.update');
        Route::patch('/loa/stages/{assignment}', [AdminLoaController::class, 'updateStage'])->name('loa.stages.update');
    });

    // LOA Status Manual Sync
    Route::post('/tickets/{ticket}/sync-loa', [TicketController::class, 'syncLoaStatus'])
        ->name('tickets.sync-loa');
    Route::post('/tickets/{ticket}/it-head-decision', [TicketController::class, 'itHeadDecision'])
        ->name('tickets.it-head-decision');

    // Supervisor approval routes (Tahap B)
    Route::post('/tickets/{ticket}/supervisor-approve', [SupervisorApprovalController::class, 'approve'])
        ->name('tickets.supervisor-approve');
    Route::post('/tickets/{ticket}/supervisor-reject', [SupervisorApprovalController::class, 'reject'])
        ->name('tickets.supervisor-reject');
    Route::post('/tickets/{ticket}/supervisor-revise', [SupervisorApprovalController::class, 'revise'])
        ->name('tickets.supervisor-revise');

    // IT Head classification & decision routes (Tahap C)
    Route::post('/tickets/{ticket}/it-head-classify-approve', [ItHeadApprovalController::class, 'classifyAndApprove'])
        ->name('tickets.it-head-classify-approve');
    Route::post('/tickets/{ticket}/assign-and-timeline', [ItHeadApprovalController::class, 'updateAssignmentAndTimeline'])
        ->name('tickets.assign-and-timeline');
    Route::post('/tickets/{ticket}/it-head-reject', [ItHeadApprovalController::class, 'reject'])
        ->name('tickets.it-head-reject');
    Route::post('/tickets/{ticket}/it-head-revise', [ItHeadApprovalController::class, 'revise'])
        ->name('tickets.it-head-revise');

    // Executive LOA approval routes (Tahap C.1 Kadiv IT & Tahap C.2 Direksi)
    Route::post('/tickets/{ticket}/kadiv-approve', [ExecutiveLoaApprovalController::class, 'kadivApprove'])
        ->name('tickets.kadiv-approve');
    Route::post('/tickets/{ticket}/kadiv-reject', [ExecutiveLoaApprovalController::class, 'kadivReject'])
        ->name('tickets.kadiv-reject');
    Route::post('/tickets/{ticket}/direksi-approve', [ExecutiveLoaApprovalController::class, 'direksiApprove'])
        ->name('tickets.direksi-approve');
    Route::post('/tickets/{ticket}/direksi-reject', [ExecutiveLoaApprovalController::class, 'direksiReject'])
        ->name('tickets.direksi-reject');

    // Post-Direksi Major Meeting & Minutes routes (Tahap C.3, C.4, C.5)
    Route::get('/meetings/{meeting}', [TicketMeetingController::class, 'showInvitation'])
        ->name('meetings.show');
    Route::post('/tickets/{ticket}/schedule-meeting', [TicketMeetingController::class, 'scheduleMeeting'])
        ->name('tickets.schedule-meeting');
    Route::post('/tickets/{ticket}/submit-minutes', [TicketMeetingController::class, 'submitMinutes'])
        ->name('tickets.submit-minutes');
    Route::post('/tickets/{ticket}/approve-minutes', [TicketMeetingController::class, 'approveMinutes'])
        ->name('tickets.approve-minutes');
    Route::post('/tickets/{ticket}/revise-minutes', [TicketMeetingController::class, 'reviseMinutes'])
        ->name('tickets.revise-minutes');

    // Meeting Minutes routes (Tahap C Major)
    Route::get('/tickets/{ticket}/meeting-minutes/create', [MeetingMinutesController::class, 'create'])
        ->name('tickets.meeting-minutes.create');
    Route::post('/tickets/{ticket}/meeting-minutes', [MeetingMinutesController::class, 'store'])
        ->name('tickets.meeting-minutes.store');
    Route::post('/tickets/{ticket}/meeting-minutes/approve', [MeetingMinutesController::class, 'approve'])
        ->name('tickets.meeting-minutes.approve');

    // IT Developer Queue & Execution routes (Tahap D)
    Route::post('/tickets/{ticket}/self-assign', [TicketAssignmentController::class, 'selfAssign'])
        ->name('tickets.self-assign');
    Route::post('/tickets/{ticket}/collaborators/join', [TicketAssignmentController::class, 'joinWork'])
        ->name('tickets.collaborators.join');
    Route::post('/tickets/{ticket}/collaborators', [TicketAssignmentController::class, 'addCollaborators'])
        ->name('tickets.collaborators.store');
    Route::delete('/tickets/{ticket}/collaborators/{collaborator}', [TicketAssignmentController::class, 'removeCollaborator'])
        ->name('tickets.collaborators.destroy');
    Route::post('/tickets/{ticket}/release-to-pool', [TicketAssignmentController::class, 'releaseToPool'])
        ->name('tickets.release-to-pool');
    Route::post('/tickets/{ticket}/activities', [TicketActivityController::class, 'store'])
        ->name('tickets.activities.store');
    Route::post('/tickets/{ticket}/complete-work', [TicketActivityController::class, 'complete'])
        ->name('tickets.complete-work');

    // User Review & Closure routes (Tahap E)
    Route::post('/tickets/{ticket}/user-review', [TicketReviewController::class, 'store'])
        ->name('tickets.user-review');
    Route::post('/tickets/{ticket}/reviews/accept', [TicketReviewController::class, 'accept'])
        ->name('tickets.reviews.accept');
    Route::post('/tickets/{ticket}/reviews/revise', [TicketReviewController::class, 'revise'])
        ->name('tickets.reviews.revise');

    // Secure attachments download & delete
    Route::get('/tickets/{ticket}/attachments/{attachment}/download', [AttachmentController::class, 'download'])
        ->name('tickets.attachments.download');
    Route::delete('/tickets/{ticket}/attachments/{attachment}', [AttachmentController::class, 'destroy'])
        ->name('tickets.attachments.destroy');
    Route::get('/tickets/{ticket}/meeting-minutes/download', [AttachmentController::class, 'downloadMeetingMinutes'])
        ->name('tickets.meeting-minutes.download');

    // Profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Ticket Forum Discussion & Chat (Rate-limited for AJAX safety)
    Route::middleware(['throttle:60,1'])->group(function () {
        Route::post('/tickets/{ticket}/discussions', [ChatController::class, 'storeDiscussion'])
            ->name('tickets.discussions.store');
        Route::get('/chat/messages', [ChatController::class, 'index'])->name('chat.index');
        Route::post('/chat/messages', [ChatController::class, 'store'])->name('chat.store');
    });
});

require __DIR__.'/auth.php';
