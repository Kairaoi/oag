<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\UserResource;
use App\Models\User;
use App\Support\Mfa;
use Filament\Widgets\Widget;

/** What the administrator should look at, and shortcuts to the usual jobs. */
class AdminTasks extends Widget
{
    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected static string $view = 'filament.widgets.admin-tasks';

    protected function getViewData(): array
    {
        $users = User::with('roles')->orderBy('name')->get();
        $names = fn ($list) => $list->pluck('name')->implode(', ');
        $admins = $users->filter(fn (User $user) => $user->hasRole('super_admin'));
        $noRole = $users->filter(fn (User $user) => $user->roles->isEmpty());
        $waiting = $users->filter(fn (User $user) => Mfa::state($user) === Mfa::WAITING);
        $openAdmins = $admins->filter(fn (User $user) => Mfa::state($user) !== Mfa::ON);

        $tasks = [];
        if ($admins->count() === 1) {
            $tasks[] = ['There is only one administrator', 'If that person is away or loses their phone, nobody can manage accounts. Add a second one.', 'Add a user', UserResource::getUrl('create')];
        }
        if ($openAdmins->isNotEmpty()) {
            $tasks[] = ['Administrator without MFA', $names($openAdmins) . '. Administrators can change every account, so protect them first.', 'Open users', UserResource::getUrl('index')];
        }
        if ($waiting->isNotEmpty()) {
            $tasks[] = ['Ask these people to set up MFA', $names($waiting) . '. They sign in and scan the code with their phone.', 'Show them', UserResource::getUrl('index', ['tableFilters' => ['mfa' => ['value' => Mfa::WAITING]]])];
        }
        if ($noRole->isNotEmpty()) {
            $tasks[] = ['Users without a role', $names($noRole) . '. Give each one a role so they can do their work.', 'Open users', UserResource::getUrl('index')];
        }

        return ['tasks' => $tasks];
    }
}
