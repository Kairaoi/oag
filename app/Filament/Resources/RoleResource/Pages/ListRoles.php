<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Resources\RoleResource;
use App\Filament\Resources\UserResource;
use Filament\Actions\Action;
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
        return [Action::make('users')->label('Go to Users')->url(UserResource::getUrl('index'))];
    }
}
