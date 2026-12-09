<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\User;
use App\Support\Mfa;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    public function getTitle(): string
    {
        return 'Edit ' . $this->getRecord()->getOriginal('name');
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ActionGroup::make(UserResource::mfaActions(Actions\Action::class))
                ->label(fn () => 'MFA: ' . Mfa::state($this->getRecord()))
                ->icon('heroicon-m-chevron-down')->iconPosition('after')->color('gray')->button(),
            Actions\DeleteAction::make()
                ->label('Delete user')
                ->outlined()
                ->hidden(fn (User $record) => $record->is(auth()->user()))
                ->modalHeading(fn (User $record) => "Delete {$record->name}?")
                ->modalDescription('Only for an account added by mistake. Someone who has worked on a case cannot be deleted, because the case records need their name.')
                ->using(fn (User $record) => self::deleteUnused($record))
                ->failureNotificationTitle('Not deleted: this person has work in the system'),
        ];
    }

    /** All or nothing: deleting a user takes their roles away first, even when the database then refuses. */
    private static function deleteUnused(User $user): bool
    {
        // The database would let these go and only blank out the name.
        foreach (['legal_tasks' => ['allocated_to', 'created_by', 'updated_by'], 'ag_reviews' => ['ag_signed_by'], 'court_hearings' => ['reminded_lawyer_id']] as $table => $columns) {
            if (DB::table($table)->whereAny($columns, '=', $user->id)->exists()) {
                return false;
            }
        }

        try {
            return DB::transaction(fn () => (bool) $user->delete());
        } catch (QueryException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }

            return false;
        }
    }

    protected function afterSave(): void
    {
        // Changing your own password must not sign you out.
        if ($this->getRecord()->is(auth()->user()) && $this->getRecord()->wasChanged('password')) {
            session()->put('password_hash_' . auth()->getDefaultDriver(), $this->getRecord()->getAuthPassword());
        }
    }

    protected function getRedirectUrl(): string
    {
        return UserResource::getUrl('index');
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Saved ' . $this->getRecord()->name;
    }
}
