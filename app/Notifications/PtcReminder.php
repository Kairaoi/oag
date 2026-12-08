<?php

namespace App\Notifications;

use App\Models\OAG\Crime\CourtHearing;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent to the assigned lawyer a few days before a PTC or any other hearing (hearings:remind-ptc). */
class PtcReminder extends Notification
{
    public function __construct(protected CourtHearing $hearing)
    {
    }

    public function via($notifiable): array
    {
        return ['database', 'mail'];
    }

    /** "PTC", "Trial", "Bail hearing"... */
    private function hearingName(): string
    {
        return match ($this->hearing->hearing_type) {
            CourtHearing::TYPE_PTC => 'PTC',
            'Other' => 'Court hearing',
            default => $this->hearing->typeLabel(),
        };
    }

    private function message(): string
    {
        return 'Reminder: ' . $this->hearingName() . ' on ' . $this->hearing->hearing_date->format('l j M Y') . ' — ' . $this->hearing->case->case_name . '.';
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->hearingName() . ' on ' . $this->hearing->hearing_date->format('j M Y') . ' — ' . $this->hearing->case->case_name)
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line($this->message())
            ->line('Police Case File Number: ' . ($this->hearing->case->case_file_number ?? 'N/A'))
            ->when($this->hearing->hearing_notes, fn ($mail) => $mail->line('Notes: ' . $this->hearing->hearing_notes))
            ->action('View hearing', route('crime.court-hearings.show', $this->hearing->id));
    }

    public function toArray($notifiable): array
    {
        return [
            'case_id' => $this->hearing->case_id,
            'url' => route('crime.court-hearings.show', $this->hearing->id),
            'message' => $this->message(),
        ];
    }
}
