<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Someone who is blocked gets no more case messages, and no password-reset email.
        Event::listen(NotificationSending::class, fn (NotificationSending $event) => $event->notifiable instanceof User && $event->notifiable->blocked_at ? false : null);
    }
}
