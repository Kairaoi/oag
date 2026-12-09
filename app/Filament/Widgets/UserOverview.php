<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\UserResource;
use App\Models\User;
use App\Support\Mfa;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** How many accounts there are and how far MFA has got. Each card opens those users. */
class UserOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected static ?string $pollingInterval = null;

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $count = User::all()->countBy(Mfa::state(...));
        $card = fn (string $label, string $tab, string $state, string $hint, string $icon, string $color) => Stat::make($label, $count->get($state, 0))
            ->description($hint)->descriptionIcon($icon)->color($color)
            ->url(UserResource::getUrl('index', ['activeTab' => $tab]));

        return [
            Stat::make('Users', $count->sum())->description('Everyone with an account')->descriptionIcon('heroicon-m-users')
                ->color('primary')->url(UserResource::getUrl('index')),
            $card('MFA on', 'on', Mfa::ON, 'Sign in with a phone code', 'heroicon-m-lock-closed', 'success'),
            $card('Waiting for setup', 'waiting', Mfa::WAITING, 'Still have to scan the code', 'heroicon-m-clock', 'warning'),
            $card('MFA off', 'off', Mfa::OFF, 'Sign in with only a password', 'heroicon-m-lock-open', 'gray'),
        ];
    }
}
