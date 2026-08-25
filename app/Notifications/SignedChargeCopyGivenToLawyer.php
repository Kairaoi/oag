<?php

namespace App\Notifications;

use App\Models\OAG\Crime\RegistryDispatch;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The other half of the filing loop: the Registry collects the stamped
 * copy of the signed charge back from Court and hands it to the
 * responsible lawyer.
 */
class SignedChargeCopyGivenToLawyer extends Notification
{
    use Queueable;

    protected RegistryDispatch $dispatch;

    /**
     * Not queued — this app has no queue worker running, so a queued
     * notification would just sit unsent in the jobs table.
     */
    public function __construct(RegistryDispatch $dispatch)
    {
        $this->dispatch = $dispatch;
    }

    public function via($notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $case = $this->dispatch->case;

        return (new MailMessage)
            ->subject('Signed Charge Copy Received — ' . ($case->case_name ?? 'Case #' . $case->id))
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line('The Registry has collected the stamped copy of the signed charge back from Court and it is ready for you.')
            ->line('Case: ' . ($case->case_name ?? 'N/A'))
            ->line('Police Case File Number: ' . ($case->case_file_number ?? 'N/A'))
            ->action('View Case', route('crime.criminalCase.show', $case->id))
            ->line('Please collect your copy from the Registry.');
    }

    public function toArray($notifiable): array
    {
        $case = $this->dispatch->case;

        return [
            'case_id' => $case->id,
            'case_name' => $case->case_name,
            'case_file_number' => $case->case_file_number,
            'message' => 'Signed charge copy received from Court and given to you — ' . ($case->case_name ?? 'case #' . $case->id) . '.',
        ];
    }
}
