<?php

namespace App\Notifications;

use App\Models\OAG\Crime\CourtNotice;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Digitizes the pigeon-hole chain: a court notice (PTC date, etc.) is left
 * at OAG's pigeon hole at the High Court, the driver brings it to the
 * Registry, and the Registry hands it on to the case's responsible lawyer —
 * this notification fires at that last handoff.
 */
class CourtNoticeGivenToLawyer extends Notification
{
    use Queueable;

    protected CourtNotice $notice;

    /**
     * Not queued — this app has no queue worker running, so a queued
     * notification would just sit unsent in the jobs table.
     */
    public function __construct(CourtNotice $notice)
    {
        $this->notice = $notice;
    }

    public function via($notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $case = $this->notice->case;

        return (new MailMessage)
            ->subject('Court Notice Received — ' . ($case->case_name ?? 'Case #' . $case->id))
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line('A ' . $this->notice->notice_type . ' notice for the following case has arrived via the pigeon hole and is ready for you at the Registry.')
            ->line('Case: ' . ($case->case_name ?? 'N/A'))
            ->line('Police Case File Number: ' . ($case->case_file_number ?? 'N/A'))
            ->when($this->notice->hearing_date, fn ($mail) => $mail->line(($this->notice->notice_type === 'PTC' ? 'PTC' : 'Hearing') . ' date: ' . $this->notice->hearing_date->format('l j M Y')))
            ->when($this->notice->notice_details, fn ($mail) => $mail->line('Details: ' . $this->notice->notice_details))
            ->action('View Case', route('crime.criminalCase.show', $case->id))
            ->line('Please collect it from the Registry.');
    }

    public function toArray($notifiable): array
    {
        $case = $this->notice->case;

        return [
            'case_id' => $case->id,
            'case_name' => $case->case_name,
            'case_file_number' => $case->case_file_number,
            'notice_type' => $this->notice->notice_type,
            'message' => $this->notice->notice_type . ' notice received via the pigeon hole and given to you — ' . ($case->case_name ?? 'case #' . $case->id) . '.'
                . ($this->notice->hearing_date ? ($this->notice->notice_type === 'PTC' ? ' PTC on ' : ' Hearing on ') . $this->notice->hearing_date->format('j M Y') . '.' : ''),
        ];
    }
}
