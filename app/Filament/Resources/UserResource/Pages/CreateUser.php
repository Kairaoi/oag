<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Support\Mfa;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected static ?string $title = 'New user';

    protected static ?string $breadcrumb = 'New user';

    protected function afterCreate(): void
    {
        $this->record->mustChangePassword();
        $jobs = $this->record->roles()->pluck('name')->map(UserResource::roleLabel(...))->join(', ') ?: 'no job';
        \App\Support\AccountHistory::record("Added {$this->record->name} ({$this->record->email}) as $jobs" . (($this->data['mfa_on'] ?? false) ? ', with MFA' : ''), $this->record);
        if ($this->data['mfa_on'] ?? false) {
            UserResource::showSetupCode($this->record, Mfa::requireSetup($this->record));
        }
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Add user');
    }

    protected function getCreateAnotherFormAction(): Action
    {
        return parent::getCreateAnotherFormAction()->label('Add and start another');
    }

    protected function getRedirectUrl(): string
    {
        return UserResource::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return $this->record->name . ' can now sign in';
    }
}
