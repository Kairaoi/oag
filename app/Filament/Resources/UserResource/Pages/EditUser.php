<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\User;
use App\Support\Mfa;
use Filament\Actions;
use Filament\Notifications\Notification;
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
            Actions\Action::make('block')
                ->label('Block sign-in')
                ->icon('heroicon-m-no-symbol')->color('warning')
                ->hidden(fn (User $record) => $record->blocked_at || $record->is(auth()->user()))
                ->authorize(fn () => auth()->user()->hasRole('super_admin'))
                ->requiresConfirmation()
                ->modalHeading(fn (User $record) => "Block {$record->name}?")
                ->modalDescription(fn (User $record) => 'They are signed out and cannot sign in again until you unblock them. Their name stays on their cases.' . self::openCases($record))
                ->action(fn (User $record) => self::setBlocked($record, true)),
            Actions\Action::make('unblock')
                ->label('Unblock sign-in')
                ->icon('heroicon-m-check-circle')->color('success')
                ->visible(fn (User $record) => (bool) $record->blocked_at)
                ->authorize(fn () => auth()->user()->hasRole('super_admin'))
                ->requiresConfirmation()
                ->modalHeading(fn (User $record) => "Unblock {$record->name}?")
                ->modalDescription('They can sign in again with the same password and the same role.')
                ->action(fn (User $record) => self::setBlocked($record, false)),
            Actions\DeleteAction::make()
                ->label('Delete user')
                ->outlined()
                ->hidden(fn (User $record) => $record->is(auth()->user()))
                ->modalHeading(fn (User $record) => "Delete {$record->name}?")
                ->modalDescription('Only for an account added by mistake. Someone who has worked on a case cannot be deleted, because the case records need their name.')
                ->using(fn (User $record) => self::deleteUnused($record))
                ->failureNotificationTitle('Not deleted: this person has work in the system. Use Block sign-in instead.'),
        ];
    }

    public function getSubheading(): ?string
    {
        $since = $this->getRecord()->blocked_at;

        return $since ? 'Blocked since ' . $since->timezone('Pacific/Tarawa')->format('j M Y') . '. They cannot sign in.' : null;
    }

    private static function setBlocked(User $user, bool $blocked): void
    {
        $user->setBlocked($blocked);
        Notification::make()->success()->title($user->name . ($blocked ? ' is blocked' : ' can sign in again'))->send();
    }

    private static function openCases(User $user): string
    {
        $open = CriminalCase::where('lawyer_id', $user->id)->whereIn('status', ['allocated', 'reallocated', 'accepted'])->count();

        return $open ? " They still have $open open criminal " . ($open === 1 ? 'case' : 'cases') . ': ask the DPP to change the lawyer.' : '';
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
        if (! $this->getRecord()->wasChanged('password')) {
            return;
        }
        if ($this->getRecord()->is(auth()->user())) {
            // Changing your own password must not sign you out.
            session()->put('password_hash_' . auth()->getDefaultDriver(), $this->getRecord()->getAuthPassword());
        } else {
            $this->getRecord()->mustChangePassword();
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
