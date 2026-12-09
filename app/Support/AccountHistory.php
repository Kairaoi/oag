<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\AccountChanged;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Who changed which account, and when, so no administrator can act unseen.
 * Kept as notifications, like the permissions history: every administrator
 * gets a copy. Changes that touch an administrator arrive unread, as an alert,
 * and go to the AG as well; the rest are filed as already read.
 */
class AccountHistory
{
    /** @param  User|iterable<User>  $users  the accounts changed; $alert defaults to whether any of them is an administrator */
    public static function record(string $what, User|iterable $users, ?bool $alert = null): void
    {
        $users = collect($users instanceof User ? [$users] : $users);
        $alert ??= $users->contains(fn (User $user) => $user->hasRole('super_admin'));
        $changeId = (string) Str::uuid();
        $by = auth()->user()?->name ?? 'A command on the server';

        $recipients = User::role($alert ? ['super_admin', 'ag'] : ['super_admin'])->get();
        $recipients->each->notify(new AccountChanged($changeId, $what, $by, $alert));

        // Only alerts wait to be read, and never by the person who made the change.
        DB::table('notifications')->where('type', AccountChanged::class)->where('data', 'like', '%"change_id":"' . $changeId . '"%')
            ->when($alert, fn ($query) => $query->where('notifiable_id', auth()->id()))
            ->update(['read_at' => now()]);
    }

    /** Newest first. */
    public static function all(int $limit = 200): Collection
    {
        return CaseSteps::history(AccountChanged::class)->take($limit);
    }

    /** "Lawyer 2", "Lawyer 2 and DPP", "Lawyer 2, DPP and 3 more". */
    public static function names(iterable $users): string
    {
        $names = collect($users)->map(fn (User $user) => $user->name)->values();

        return match (true) {
            $names->count() <= 2 => $names->join(' and '),
            $names->count() <= 5 => $names->slice(0, -1)->join(', ') . ' and ' . $names->last(),
            default => $names->take(3)->join(', ') . ' and ' . ($names->count() - 3) . ' more',
        };
    }
}
