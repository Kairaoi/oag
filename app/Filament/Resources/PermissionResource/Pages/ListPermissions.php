<?php

namespace App\Filament\Resources\PermissionResource\Pages;

use App\Filament\Resources\PermissionResource;
use Filament\Resources\Pages\ListRecords;

class ListPermissions extends ListRecords
{
    protected static string $resource = PermissionResource::class;

    public function getSubheading(): string
    {
        return 'Who can do each step of a criminal case. Administrators can do them all. This page is only for reading.';
    }
}
