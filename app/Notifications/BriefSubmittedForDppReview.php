<?php

namespace App\Notifications;

use App\Models\OAG\Crime\CaseReview;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BriefSubmittedForDppReview extends Notification
{
    use Queueable;

    protected CaseReview $review;

    /**
     * Not queued — this app has no queue worker running, so a queued
     * notification would just sit unsent in the jobs table.
     */
    public function __construct(CaseReview $review)
    {
        $this->review = $review;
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
        $case = $this->review->case;

        return (new MailMessage)
            ->subject('Brief & Charge Ready for Review — ' . ($case->case_name ?? 'Case #' . $case->id))
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line('The allocated lawyer has submitted a brief & charge for the following case and it is now awaiting your review.')
            ->line('Case: ' . ($case->case_name ?? 'N/A'))
            ->line('Police Case File Number: ' . ($case->case_file_number ?? 'N/A'))
            ->line('Lawyer: ' . ($case->lawyer->name ?? 'N/A'))
            ->action('Review Brief & Charge', route('crime.CaseReview.dppFinalizeForm', $this->review->id))
            ->line('No action is required until you have reviewed it.');
    }

    public function toArray($notifiable): array
    {
        $case = $this->review->case;

        return [
            'case_id' => $case->id,
            'case_name' => $case->case_name,
            'case_file_number' => $case->case_file_number,
            'review_id' => $this->review->id,
            'message' => 'Brief & charge ready for your review — ' . ($case->case_name ?? 'case #' . $case->id) . '.',
        ];
    }
}
