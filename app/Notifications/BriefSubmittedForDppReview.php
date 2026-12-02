<?php

namespace App\Notifications;

use App\Models\OAG\Crime\AgReview;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Procedure step 5-6: the allocated lawyer has used "Submit to DPP", and the
 * file (brief, charge, recommendation) is waiting for the DPP's review.
 */
class BriefSubmittedForDppReview extends Notification
{
    use Queueable;

    protected AgReview $submission;

    /**
     * Not queued — this app has no queue worker running, so a queued
     * notification would just sit unsent in the jobs table.
     */
    public function __construct(AgReview $submission)
    {
        $this->submission = $submission;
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
        $case = $this->submission->case;

        return (new MailMessage)
            ->subject('File Submitted for DPP Review — ' . ($case->case_name ?? 'Case #' . $case->id))
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line('The allocated lawyer has submitted the following file (brief, charge and recommendation) and it is now awaiting your review.')
            ->line('Case: ' . ($case->case_name ?? 'N/A'))
            ->line('Police Case File Number: ' . ($case->case_file_number ?? 'N/A'))
            ->line('Lawyer: ' . ($case->lawyer->name ?? 'N/A'))
            ->action('Review Submission', route('crime.ag-reviews.show', $this->submission->id))
            ->line('No action is required until you have reviewed it.');
    }

    public function toArray($notifiable): array
    {
        $case = $this->submission->case;

        return [
            'case_id' => $case->id,
            'case_name' => $case->case_name,
            'case_file_number' => $case->case_file_number,
            'ag_review_id' => $this->submission->id,
            'url' => route('crime.ag-reviews.show', $this->submission->id),
            'message' => 'File submitted for your review — ' . ($case->case_name ?? 'case #' . $case->id) . '.',
        ];
    }
}
