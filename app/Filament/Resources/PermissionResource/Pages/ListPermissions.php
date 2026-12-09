<?php

namespace App\Filament\Resources\PermissionResource\Pages;

use App\Filament\Resources\PermissionResource;
use App\Support\CaseSteps;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListPermissions extends ListRecords
{
    protected static string $resource = PermissionResource::class;

    public function getSubheading(): string
    {
        return 'Who can do each step of a criminal case. Administrators can do them all.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('history')
                ->label('History')
                ->icon('heroicon-m-clock')->color('gray')
                ->modalHeading('Changes to roles and permissions')
                ->modalContent(fn () => view('filament.permission-history', ['changes' => CaseSteps::history()]))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Close'),
            Action::make('normal')
                ->label('Back to normal')
                ->icon('heroicon-m-arrow-uturn-left')->color('warning')
                ->hidden(fn () => CaseSteps::isNormal())
                ->authorize(fn () => auth()->user()->hasRole('super_admin'))
                ->modalHeading('Put everything back to normal?')
                ->modalDescription('The Lawyer, Registrar, DPP and Attorney General get their original steps again. Roles you added keep their steps.')
                ->modalWidth('lg')
                ->modalSubmitActionLabel('Back to normal')
                ->form([PermissionResource::approval()])
                ->action(fn (array $data, Action $action) => PermissionResource::attempt(fn () => CaseSteps::backToNormal($data['approval']), $action)),
        ];
    }
}
