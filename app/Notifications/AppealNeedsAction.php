<?php

namespace App\Notifications;

use App\Models\OAG\Crime\CriminalCase;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/** An appeal has reached the next person, who now has something to do. */
class AppealNeedsAction extends Notification
{
    use Queueable;

    /** Not queued — this app has no queue worker running. */
    public function __construct(protected CriminalCase $case, protected string $message, protected string $url)
    {
    }

    /** Tells each person; a failed mail never blocks the work itself. */
    public static function send(iterable $users, CriminalCase $case, string $message, string $url): void
    {
        foreach ($users as $user) {
            try {
                $user->notify(new self($case, $message, $url));
            } catch (\Throwable $e) {
                Log::warning('Appeal notification failed', [
                    'recipient_id' => $user->id, 'case_id' => $case->id, 'error' => $e->getMessage(),
                ]);
            }
        }
    }

    public function via($notifiable): array
    {
        // database first, so a mail failure never loses the in-app notice.
        return ['database', 'mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Appeal — ' . $this->case->case_name)
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line($this->message)
            ->line('Case: ' . $this->case->case_name)
            ->line('Police Case File Number: ' . $this->case->case_file_number)
            ->action('Open', $this->url);
    }

    public function toArray($notifiable): array
    {
        return [
            'case_id' => $this->case->id,
            'case_name' => $this->case->case_name,
            'case_file_number' => $this->case->case_file_number,
            'url' => $this->url,
            'message' => $this->message . ' — ' . $this->case->case_name . '.',
        ];
    }
}
