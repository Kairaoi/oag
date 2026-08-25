<?php

namespace App\Notifications;

use App\Models\OAG\Crime\CourtCase;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Digitizes "the law clerk will bring up the appeal to the AG" from the OAG
 * appeal procedure (clause 15.3) — sent to the AG (and DPP) the moment a won,
 * judged court case is flagged as appealed by the other party, since it's
 * the AG who now decides whether to allocate the appeal directly or leave
 * it for DPP.
 */
class CourtCaseAppealed extends Notification
{
    use Queueable;

    protected CourtCase $courtCase;

    /**
     * Not queued — this app has no queue worker running, so a queued
     * notification would just sit unsent in the jobs table.
     */
    public function __construct(CourtCase $courtCase)
    {
        $this->courtCase = $courtCase;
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
        $case = $this->courtCase->case;

        return (new MailMessage)
            ->subject('Won Judgment Appealed — ' . ($case->case_name ?? 'Case #' . $case->id))
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line('The other party has appealed a judgment OAG won in the following case.')
            ->line('Case: ' . ($case->case_name ?? 'N/A'))
            ->line('Police Case File Number: ' . ($case->case_file_number ?? 'N/A'))
            ->line('You may allocate the appeal directly, or leave it for DPP to allocate.')
            ->action('Allocate Appeal', route('crime.appeal.create', $case->id))
            ->line('No action is required until the appeal has been allocated to a lawyer.');
    }

    public function toArray($notifiable): array
    {
        $case = $this->courtCase->case;

        return [
            'case_id' => $case->id,
            'case_name' => $case->case_name,
            'case_file_number' => $case->case_file_number,
            'court_case_id' => $this->courtCase->id,
            'message' => 'Won judgment appealed — ' . ($case->case_name ?? 'case #' . $case->id) . ' — awaiting appeal allocation.',
        ];
    }
}
