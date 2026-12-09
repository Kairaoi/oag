<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\User;
use App\Support\AccountHistory;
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
                ->using(function (User $record) {
                    $wasAdmin = $record->hasRole('super_admin');
                    $deleted = self::deleteUnused($record);
                    if ($deleted) {
                        AccountHistory::record("Deleted {$record->name} ({$record->email})", [], $wasAdmin);
                    }

                    return $deleted;
                })
                ->failureNotificationTitle(fn (User $record) => $record->isLastAdmin() ? User::LAST_ADMIN : 'Not deleted: this person has work in the system. Use Block sign-in instead.'),
        ];
    }

    public function getSubheading(): ?string
    {
        $since = $this->getRecord()->blocked_at;

        return $since ? 'Blocked since ' . $since->timezone('Pacific/Tarawa')->format('j M Y') . '. They cannot sign in.' : null;
    }

    private static function setBlocked(User $user, bool $blocked): void
    {
        try {
            $user->setBlocked($blocked);
        } catch (\DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            return;
        }
        AccountHistory::record(($blocked ? 'Blocked sign-in for ' : 'Unblocked sign-in for ') . $user->name, $user);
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
        if ($user->isLastAdmin()) {
            return false;
        }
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

    /** The account as it was, to tell the history what changed. */
    private array $before = [];

    protected function beforeSave(): void
    {
        $user = $this->getRecord();
        $this->before = ['name' => $user->getOriginal('name'), 'email' => $user->getOriginal('email'), 'roles' => $user->roles()->pluck('name')->all()];
    }

    protected function afterSave(): void
    {
        $this->recordChanges();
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

    private function recordChanges(): void
    {
        $user = $this->getRecord();
        $roles = $user->roles()->pluck('name')->all();
        $label = fn (array $names) => collect($names)->map(UserResource::roleLabel(...))->join(', ');
        $changes = array_filter([
            $user->name !== $this->before['name'] ? "name was {$this->before['name']}" : null,
            $user->email !== $this->before['email'] ? "email changed from {$this->before['email']} to {$user->email}" : null,
            ($given = array_diff($roles, $this->before['roles'])) ? 'given ' . $label($given) : null,
            ($taken = array_diff($this->before['roles'], $roles)) ? $label($taken) . ' taken away' : null,
            $user->wasChanged('password') ? 'new password set' : null,
        ]);
        if ($changes) {
            AccountHistory::record("Changed {$user->name}: " . implode('; ', $changes), $user, in_array('super_admin', [...$roles, ...$this->before['roles']], true));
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
