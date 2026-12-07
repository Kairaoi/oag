<?php

namespace App\Notifications;

use App\Models\OAG\Crime\AppealNotice;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The Registry recorded an appeal by the accused by mistake and cancelled it:
 * tells the people who were asked to act on it that nothing is needed.
 */
class AppealNoticeCancelled extends Notification
{
    use Queueable;

    /** Not queued — this app has no queue worker running. */
    public function __construct(protected AppealNotice $notice, protected string $reason)
    {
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
            ->subject('Appeal Recorded by Mistake — ' . $case->case_name)
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line('The Registry recorded an appeal by the accused in this case by mistake and has cancelled it. You do not need to do anything.')
            ->line('Case: ' . $case->case_name)
            ->line('Police Case File Number: ' . $case->case_file_number)
            ->line('Reason: ' . $this->reason);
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
            'message' => 'Appeal recorded by mistake and cancelled — ' . $case->case_name . '. Nothing to do.',
        ];
    }
}
