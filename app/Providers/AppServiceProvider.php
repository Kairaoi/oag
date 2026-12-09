<?php

namespace App\Providers;

use App\Models\User;
use App\Rules\OwnPassword;
use App\Support\SecuritySettings;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Auth\Events\Login;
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

        // Someone who signs in with the practice password, or another well-known one, has to choose their own.
        $known = false;
        Event::listen(Attempting::class, function (Attempting $event) use (&$known) {
            $known = OwnPassword::isKnown((string) ($event->credentials['password'] ?? ''));
        });
        Event::listen(Login::class, function (Login $event) use (&$known) {
            if ($known && $event->user instanceof User) {
                $event->user->mustChangePassword();
            }
            $known = false;

            if ($event->user instanceof User && SecuritySettings::passwordMinutes() > 0) {
                // An account from before this was turned on starts counting now.
                if (! $event->user->password_changed_at) {
                    $event->user->forceFill(['password_changed_at' => now()])->save();
                }
                session()->forget('password_expired');
                if ($event->user->passwordExpiresAt()->isPast()) {
                    session()->put('password_expired', true);
                }
            }
        });
    }
}
