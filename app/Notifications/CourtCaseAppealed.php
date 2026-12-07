<?php

namespace App\Notifications;

use App\Models\OAG\Crime\AppealNotice;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Procedure 15(3): the accused has appealed a judgment the OAG won, and the
 * law clerk has recorded it — the AG either allocates the appeal directly
 * or sends it to the DPP for allocation.
 */
class CourtCaseAppealed extends Notification
{
    use Queueable;

    protected AppealNotice $notice;

    /** Not queued — this app has no queue worker running. */
    public function __construct(AppealNotice $notice)
    {
        $this->notice = $notice;
    }

    public function via($notifiable): array
    {
        // database first, so a mail failure never loses the in-app notice.
        return ['database', 'mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $case = $this->notice->case;

        return (new MailMessage)
            ->subject('Appeal Lodged by the Accused — ' . ($case->case_name ?? 'Case #' . $case->id))
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line('The accused has appealed a judgment in the following case, and the Registry has recorded it.')
            ->line('Case: ' . ($case->case_name ?? 'N/A'))
            ->line('Police Case File Number: ' . ($case->case_file_number ?? 'N/A'))
            ->line('You may allocate the appeal directly, or send it to the DPP to allocate.')
            ->action('Open the Appeal', route('crime.appeal-notices.show', $this->notice->id));
    }

    public function toArray($notifiable): array
    {
        $case = $this->notice->case;

        return [
            'case_id' => $case->id,
            'case_name' => $case->case_name,
            'case_file_number' => $case->case_file_number,
            'appeal_notice_id' => $this->notice->id,
            'url' => route('crime.appeal-notices.show', $this->notice->id),
            'message' => 'Appeal lodged by the accused — ' . ($case->case_name ?? 'case #' . $case->id) . '.',
        ];
    }
}
