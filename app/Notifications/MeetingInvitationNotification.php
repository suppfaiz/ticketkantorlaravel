<?php

namespace App\Notifications;

use App\Models\MeetingMinutes;
use Illuminate\Notifications\Notification;

class MeetingInvitationNotification extends Notification
{
    public function __construct(private readonly MeetingMinutes $meeting) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $ticket = $this->meeting->ticket;

        return [
            'event' => 'meeting_invited',
            'title' => 'Undangan rapat koordinasi',
            'message' => collect([$this->meeting->formattedMeetingTime(), $this->meeting->meeting_location])->filter()->implode(' · '),
            'ticket_id' => $ticket->id,
            'ticket_number' => $ticket->ticket_number,
            'ticket_title' => $ticket->title,
            'meeting_id' => $this->meeting->id,
            'url' => route('meetings.show', $this->meeting, absolute: false),
        ];
    }
}
