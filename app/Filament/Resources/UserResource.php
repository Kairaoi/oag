<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Filament\Resources\UserResource\RelationManagers;
use App\Http\Controllers\Auth\SetupSlipController;
use App\Models\User;
use App\Rules\OwnPassword;
use App\Support\AccountHistory;
use App\Support\CaseSteps;
use App\Support\Mfa;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\HtmlString;
use Spatie\Permission\Models\Role;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'Access Control';

    protected static ?int $navigationSort = 1;

    private const ROLE_LABELS = [
        'super_admin' => 'Administrator', 'dpp' => 'DPP', 'ag' => 'Attorney General',
        'registrar' => 'Registrar', 'user' => 'Lawyer', 'staff' => 'Staff',
    ];

    /** How each MFA action reads in the history. */
    private const MFA_DONE = ['mfaOn' => 'Turned on MFA for', 'mfaNewCode' => 'Made a new setup code for', 'mfaReset' => 'Reset MFA for', 'mfaOff' => 'Turned off MFA for'];

    public const ROLE_WORK = [
        'user' => 'Reviews the cases given to them and takes them to court.',
        'registrar' => 'Registers new cases, files charges in court and returns files to the Police.',
        'dpp' => 'Gives cases to lawyers, decides on their reviews and closes cases.',
        'ag' => 'Approves the charges sent by the DPP and advises on appeals.',
        'staff' => 'Can sign in, but cannot see criminal cases.',
        'super_admin' => 'Manages users, roles and MFA. Give this to very few people.',
    ];

    public static function roleLabel(string $name): string
    {
        return self::ROLE_LABELS[$name] ?? (self::isOldRole($name) ? "$name (old, not used)" : $name);
    }

    private static function isOldRole(string $name): bool
    {
        return str_starts_with($name, 'cm.');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('roles');
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Their account')
                    ->columnSpan(1)
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('Full name')
                            ->required()
                            ->autofocus()
                            ->autocomplete(false)
                            ->maxLength(255),
                        Forms\Components\TextInput::make('email')
                            ->helperText('They sign in with this.')
                            ->email()
                            ->required()
                            ->autocomplete(false)
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->validationMessages(['unique' => 'Someone already has an account with this email.']),
                        // Shown as typed: the administrator has to pass it on to the person.
                        Forms\Components\TextInput::make('password')
                            ->label(fn (string $context) => $context === 'edit' ? 'New password' : 'Password')
                            ->required(fn (string $context): bool => $context === 'create')
                            ->autocomplete('off')
                            ->minLength(10)
                            ->rule(new OwnPassword)
                            ->maxLength(255)
                            ->dehydrateStateUsing(fn (?string $state) => Hash::make($state))
                            ->dehydrated(fn (?string $state) => filled($state))
                            ->suffixAction(Forms\Components\Actions\Action::make('makePassword')
                                ->label('Make one for me')
                                ->link()
                                ->action(fn (Forms\Set $set) => $set('password', implode('-', [Mfa::randomText(), Mfa::randomText(), Mfa::randomText()]))))
                            ->helperText(fn (string $context): string => $context === 'edit'
                                ? 'Only if they forgot theirs. They must choose their own when they sign in.'
                                : 'Write it down before you save, then give it to them. They must choose their own when they sign in.'),
                        Forms\Components\Toggle::make('mfa_on')
                            ->label('Ask for a phone code (MFA)')
                            ->helperText(fn () => Mfa::needsSetupCode() ? 'After you save, you get a setup code to give them in person.' : 'They connect their phone the first time they sign in.')
                            ->default(true)
                            ->dehydrated(false)
                            ->visibleOn('create'),
                    ]),
                Forms\Components\Section::make('What do they do?')
                    ->description('Tick their job. Most people need only one.')
                    ->columnSpan(1)
                    ->schema([
                        // The old cm.* roles are not offered; anyone who has one keeps it.
                        Forms\Components\CheckboxList::make('roles')
                            ->hiddenLabel()
                            ->validationAttribute('job')
                            ->relationship('roles', 'name', fn (Builder $query) => $query->where('roles.name', 'not like', 'cm.%'))
                            ->options(fn () => self::currentRoles()->mapWithKeys(fn (Role $role) => [$role->id => self::roleLabel($role->name)])->all())
                            ->descriptions(fn () => self::currentRoles()->mapWithKeys(fn (Role $role) => [$role->id => CaseSteps::describe($role)])->filter()->all())
                            ->required(fn (string $context): bool => $context === 'create')
                            ->validationMessages(['required' => 'Tick at least one job.'])
                            // So there is always an administrator left.
                            ->rule(fn (?User $record) => function (string $attribute, $value, \Closure $fail) use ($record) {
                                $admin = Role::findByName('super_admin', 'web')->id;
                                if ($record?->is(auth()->user()) && ! in_array($admin, (array) $value)) {
                                    $fail('You cannot take Administrator away from yourself. Another administrator can do it.');
                                } elseif ($record?->isLastAdmin() && ! in_array($admin, (array) $value)) {
                                    $fail(User::LAST_ADMIN);
                                }
                            }),
                    ]),
            ]);
    }

    /** The roles in use, in the order of ROLE_WORK, then any added later. */
    private static function currentRoles(): Collection
    {
        $order = array_flip(array_keys(self::ROLE_WORK));

        return Role::where('guard_name', 'web')->orderBy('name')->get()
            ->reject(fn (Role $role) => self::isOldRole($role->name))
            ->sortBy(fn (Role $role) => $order[$role->name] ?? count($order));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->weight('semibold')
                    ->description(fn (User $record) => $record->email)
                    ->searchable(['name', 'email'])
                    ->sortable(),
                // The old cm.* roles no longer do anything, so they are left out here.
                Tables\Columns\TextColumn::make('role_names')
                    ->label('What they do')
                    ->state(fn (User $record) => $record->roles->pluck('name')->reject(self::isOldRole(...))->map(self::roleLabel(...))
                        ->when($record->blocked_at, fn ($labels) => $labels->prepend('Blocked'))->values()->all())
                    ->badge()
                    ->color(fn (string $state) => $state === 'Blocked' ? 'danger' : 'primary')
                    ->wrap()
                    ->placeholder('No role'),
                Tables\Columns\TextColumn::make('mfa')
                    ->label('MFA')
                    ->state(fn (User $record) => Mfa::state($record))
                    ->badge()
                    ->color(fn (string $state) => [Mfa::ON => 'success', Mfa::WAITING => 'warning'][$state] ?? 'gray'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\ActionGroup::make(self::mfaActions(Tables\Actions\Action::class))
                    ->label('MFA')->icon('heroicon-m-chevron-down')->iconPosition('after')->color('gray')->button()->size('sm')->outlined(),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('slips')
                    ->label(fn () => Mfa::needsSetupCode() ? 'Turn on MFA and print slips' : 'Turn on MFA')
                    ->icon('heroicon-m-lock-closed')
                    ->authorize(fn () => auth()->user()->hasRole('super_admin'))
                    ->requiresConfirmation()
                    ->modalDescription(fn () => (Mfa::needsSetupCode() ? 'Each person you ticked gets a new setup code on a paper slip, for you to hand out. ' : '') . 'People who already use MFA, or are blocked, are left out. Anyone signed in must stop and set it up, and unsaved work may be lost.')
                    ->action(function (Collection $records, $livewire) {
                        $codes = $records->filter(fn (User $user) => ! $user->blocked_at && Mfa::state($user) !== Mfa::ON)
                            ->mapWithKeys(fn (User $user) => [$user->id => Mfa::requireSetup($user)])->all();
                        if ($codes === []) {
                            Notification::make()->warning()->title('Everyone you ticked already uses MFA or is blocked')->send();

                            return;
                        }
                        AccountHistory::record('Turned on MFA for ' . AccountHistory::names(User::findMany(array_keys($codes))), User::findMany(array_keys($codes)));
                        Notification::make()->success()->title('MFA turned on for ' . count($codes) . ' user(s)')->send();
                        self::printSlips($livewire, $codes);
                    }),
            ])
            ->defaultSort('name')
            ->searchPlaceholder('Search name or email')
            ->paginated(fn () => User::count() > 10)
            ->emptyStateHeading('No users here');
    }

    /** MFA for one user, as a menu on the list ($type is the table's Action) or on the edit page. */
    public static function mfaActions(string $type): array
    {
        return [
            self::mfaAction($type, 'mfaOn', 'Turn on MFA', 'heroicon-o-lock-closed', [Mfa::OFF],
                (Mfa::needsSetupCode() ? 'You will get a setup code to give them in person. ' : '') . 'They connect their phone on the next page they open, and unsaved work on their screen may be lost.',
                Mfa::requireSetup(...)),
            ...(Mfa::needsSetupCode() ? [self::mfaAction($type, 'mfaNewCode', 'New setup code', 'heroicon-o-key', [Mfa::WAITING],
                'If they lost the setup code, or it was never given to them. The old setup code stops working.',
                Mfa::requireSetup(...))] : []),
            self::mfaAction($type, 'mfaReset', 'Reset MFA', 'heroicon-o-arrow-path', [Mfa::ON],
                'For a new or lost phone. Make sure it is really them asking. The old phone stops working.' . (Mfa::needsSetupCode() ? ' You will get a new setup code to give them in person.' : ''),
                Mfa::requireSetup(...)),
            self::mfaAction($type, 'mfaOff', 'Turn off MFA', 'heroicon-o-lock-open', [Mfa::WAITING, Mfa::ON],
                'They will sign in with only their password.',
                Mfa::turnOff(...)),
        ];
    }

    private static function mfaAction(string $type, string $name, string $label, string $icon, array $states, string $explain, \Closure $do): Tables\Actions\Action|Action
    {
        return $type::make($name)
            ->label($label)
            ->icon($icon)
            ->color('gray')
            ->visible(fn (User $record) => in_array(Mfa::state($record), $states, true))
            ->authorize(fn () => auth()->user()->hasRole('super_admin'))
            ->requiresConfirmation()
            ->modalHeading(fn (User $record) => "$label for {$record->name}?")
            ->modalDescription($explain)
            ->action(function (User $record, $livewire) use ($do, $name) {
                $code = $do($record);
                AccountHistory::record(self::MFA_DONE[$name] . ' ' . $record->name, $record);
                Notification::make()->success()->title('MFA for ' . $record->name . ': ' . Mfa::state($record->refresh()))->send();
                if ($code && self::setUpOwnMfa($code)) {
                    $livewire->redirect(self::getUrl('index'));
                } elseif ($code) {
                    self::showSetupCode($record, $code);
                }
            });
    }

    /** An administrator who has just turned it on for themselves goes straight to the setup page. */
    private static function setUpOwnMfa(string $code): bool
    {
        if (! Mfa::isSetupCode(auth()->user()->fresh(), $code)) {
            return false;
        }
        session()->put('mfa_own_setup', Crypt::encryptString($code));

        return true;
    }

    /** Opens the slips to print. An administrator who is one of these people sets up their own phone first, then comes to the slips. */
    private static function printSlips($livewire, array $codes): void
    {
        if ($mine = $codes[auth()->id()] ?? null) {
            self::setUpOwnMfa($mine);
        }
        if (! Mfa::needsSetupCode()) {
            $livewire->redirect(self::getUrl('index'));

            return;
        }
        SetupSlipController::keep(array_diff_key($codes, [auth()->id() => true]));
        $livewire->redirect(route('setup-slips'));
    }

    /** Stays on the screen until the administrator closes it; the code cannot be shown again. */
    public static function showSetupCode(User $user, string $code): void
    {
        if (! Mfa::needsSetupCode()) {
            return;
        }
        Notification::make()->warning()->persistent()
            ->title('Write down the setup code')
            ->body(new HtmlString(e($user->name) . ': <strong style="font-family:monospace;font-size:1.1em">' . e($code) . '</strong><br><br>Give it to them face to face. Do not send it by email. It is shown only once.'))
            ->send();
    }

    /** One control for every user: turn MFA on or off for all. */
    public static function mfaForAll(): ActionGroup
    {
        $action = fn (string $name, string $label, string $icon, bool $now, string $explain, \Closure $do) => Action::make($name)
            ->label($label)
            ->icon($icon)
            ->visible(fn () => User::where('mfa_required', $now)->exists())
            ->authorize(fn () => auth()->user()->hasRole('super_admin'))
            ->requiresConfirmation()
            ->modalHeading("$label?")
            ->modalDescription($explain)
            ->action(function ($livewire) use ($do, $label) {
                $result = $do();
                AccountHistory::record(str_replace(['Turn on', 'Turn off'], ['Turned on', 'Turned off'], $label) . ' (' . (is_array($result) ? count($result) : $result) . ' people)', User::role('super_admin')->get());
                Notification::make()->success()->title('MFA changed for ' . (is_array($result) ? count($result) : $result) . ' user(s)')->send();
                if (is_array($result)) {
                    self::printSlips($livewire, $result);
                }
            });

        return ActionGroup::make([
            $action('mfaAllOn', 'Turn on MFA for all', 'heroicon-o-lock-closed', false,
                'Everyone, including you, will need a code from their phone. ' . (Mfa::needsSetupCode() ? 'You will get a paper slip to print for each person, with their setup code. ' : '') . 'People who already use MFA keep their setup. Tell staff first: anyone signed in must stop and set it up, and unsaved work may be lost.',
                Mfa::requireForAll(...)),
            $action('mfaAllOff', 'Turn off MFA for all', 'heroicon-o-lock-open', true,
                'Everyone will sign in with only their password. If you turn it on again later, everyone must scan a new code.',
                Mfa::turnOffForAll(...))->color('danger'),
        ])->label('MFA for all')->icon('heroicon-m-chevron-down')->iconPosition('after')->color('gray')->button();
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
