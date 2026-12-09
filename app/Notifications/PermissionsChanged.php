<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Tells the administrators, the AG and the DPP that a role may now do more or less. Also the history of these changes. */
class PermissionsChanged extends Notification
{
    protected string $title = 'Permissions changed';

    public function __construct(private string $changeId, private string $what, private ?string $approval, private string $by)
    {
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        return [
            'change_id' => $this->changeId,
            'what' => $this->what,
            'approval' => $this->approval,
            'by' => $this->by,
            'url' => route('home'),
            'message' => "{$this->title} by {$this->by}. {$this->what}." . ($this->approval ? " Approved by: {$this->approval}" : ''),
        ];
    }
}
