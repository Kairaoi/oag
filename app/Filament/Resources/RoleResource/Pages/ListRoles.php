<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Resources\PermissionResource;
use App\Filament\Resources\RoleResource;
use App\Filament\Resources\UserResource;
use App\Support\CaseSteps;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;

class ListRoles extends ListRecords
{
    protected static string $resource = RoleResource::class;

    public function getSubheading(): string
    {
        return 'The jobs in the system and who has them. To change someone\'s role, edit them under Users.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('users')->label('Go to Users')->color('gray')->url(UserResource::getUrl('index')),
            Action::make('newRole')
                ->label('New role')
                ->authorize(fn () => auth()->user()->hasRole('super_admin'))
                ->modalDescription('For a new job made of steps that already exist. If someone is only standing in for the DPP or AG, tick DPP or AG for them under Users instead.')
                ->modalWidth('lg')
                ->modalSubmitActionLabel('Add role')
                ->form([
                    TextInput::make('name')
                        ->label('Name of the job')
                        ->placeholder('e.g. Assistant Registrar')
                        ->required()
                        ->maxLength(50)
                        ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                            if ($problem = CaseSteps::problemWithName((string) $value)) {
                                $fail($problem);
                            }
                        }),
                    CheckboxList::make('steps')
                        ->label('What can they do?')
                        ->helperText('They will also see every criminal case.')
                        ->options(CaseSteps::movable())
                        ->required()
                        ->validationMessages(['required' => 'Tick at least one step.']),
                    PermissionResource::approval(),
                ])
                ->action(fn (array $data, Action $action) => PermissionResource::attempt(fn () => CaseSteps::addRole($data['name'], $data['steps'], $data['approval']), $action)),
        ];
    }
}
