<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\User;
use App\Support\Mfa;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    /** The dashboard's cards open these tabs. */
    public const TABS = ['on' => ['MFA on', Mfa::ON], 'waiting' => ['Waiting for setup', Mfa::WAITING], 'off' => ['MFA off', Mfa::OFF]];

    public function getSubheading(): string
    {
        return 'Everyone who can sign in, what they do, and whether they need a phone code (MFA).';
    }

    public function getTabs(): array
    {
        $tabs = ['all' => Tab::make('All')->badge(User::count())];
        foreach (self::TABS as $key => [$label, $state]) {
            $tabs[$key] = Tab::make($label)
                ->badge(Mfa::whereState(User::query(), $state)->count())
                ->modifyQueryUsing(fn (Builder $query) => Mfa::whereState($query, $state));
        }

        return $tabs;
    }

    protected function getHeaderActions(): array
    {
        return [
            UserResource::mfaForAll(),
            Actions\CreateAction::make(),
        ];
    }
}
