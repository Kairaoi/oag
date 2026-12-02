<?php

namespace App\Notifications;

use App\Models\OAG\Crime\RegistryDispatch;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ChargeFiledInCourt extends Notification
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
        // database first: channels run in this order and a thrown exception
        // (e.g. mail server unreachable) stops the rest from running — the
        // in-app notification must not be lost just because mail failed.
        return ['database', 'mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $case = $this->dispatch->case;

        return (new MailMessage)
            ->subject('Charge Filed in Court — ' . ($case->case_name ?? 'Case #' . $case->id))
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line('The signed charge for the following case has been filed in Court by the Law Clerk.')
            ->line('Case: ' . ($case->case_name ?? 'N/A'))
            ->line('Police Case File Number: ' . ($case->case_file_number ?? 'N/A'))
            ->line('Filed to: ' . $this->dispatch->dispatched_to)
            ->line('Date Filed: ' . \Carbon\Carbon::parse($this->dispatch->date_dispatched)->format('d F Y'))
            ->action('View Case', route('crime.criminalCase.show', $case->id))
            ->line('No action is required — this is a notification only.');
    }

    public function toArray($notifiable): array
    {
        $case = $this->dispatch->case;

        return [
            'case_id' => $case->id,
            'case_name' => $case->case_name,
            'case_file_number' => $case->case_file_number,
            'date_dispatched' => $this->dispatch->date_dispatched,
            'message' => 'Charge filed in Court for ' . ($case->case_name ?? 'case #' . $case->id) . '.',
        ];
    }
}
