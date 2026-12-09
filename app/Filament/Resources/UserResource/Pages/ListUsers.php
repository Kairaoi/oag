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
        return 'Who can sign in, and who needs a phone code (MFA).';
    }

    public function getTabs(): array
    {
        $tabs = ['all' => Tab::make('All')->badge(User::count())];
        foreach (self::TABS as $key => [$label, $state]) {
            $tabs[$key] = Tab::make($label)
                ->badge(Mfa::whereState(User::query(), $state)->count())
                ->modifyQueryUsing(fn (Builder $query) => Mfa::whereState($query, $state));
        }

        if ($blocked = User::whereNotNull('blocked_at')->count()) {
            $tabs['blocked'] = Tab::make('Blocked')->badge($blocked)->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull('blocked_at'));
        }

        return $tabs;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('history')
                ->label('History')
                ->icon('heroicon-m-clock')->color('gray')
                ->modalHeading('Changes to user accounts')
                ->modalDescription('Every administrator gets a copy of each change. Changes to an administrator also go to the Attorney General.')
                ->modalContent(fn () => view('filament.permission-history', ['changes' => \App\Support\AccountHistory::all()]))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Close'),
            UserResource::mfaForAll(),
            Actions\CreateAction::make(),
        ];
    }
}
