<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * A change to someone's account, made by an administrator or on the server.
 * Every administrator keeps a copy, which is also the Users history. A change
 * that touches an administrator is an alert, and the AG is told too.
 */
class AccountChanged extends Notification
{
    public function __construct(private string $changeId, private string $what, private string $by, private bool $alert)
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
            'by' => $this->by,
            'approval' => null,
            'alert' => $this->alert,
            'url' => $notifiable->hasRole('super_admin') ? route('filament.admin.resources.users.index') : route('home'),
            'message' => ($this->alert ? 'Administrator account changed' : 'Account changed') . " by {$this->by}. {$this->what}.",
        ];
    }
}
