<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Filament\Resources\UserResource\RelationManagers;
use App\Models\User;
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
use Illuminate\Support\Facades\Hash;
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
                Forms\Components\TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                Forms\Components\TextInput::make('email')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                Forms\Components\TextInput::make('password')
                    ->password()
                    ->required(fn (string $context): bool => $context === 'create')
                    ->maxLength(255)
                    ->dehydrateStateUsing(fn (?string $state) => Hash::make($state))
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->helperText(fn (string $context): string => $context === 'edit' ? 'Leave blank to keep the current password.' : ''),
                Forms\Components\Select::make('roles')
                    ->relationship('roles', 'name')
                    ->multiple()
                    ->preload()
                    ->getOptionLabelFromRecordUsing(fn (Role $record) => self::roleLabel($record->name))
                    ->helperText('What this person can do in the system. Each role\'s permissions are set under Roles.'),
            ]);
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
                    ->state(fn (User $record) => $record->roles->pluck('name')->reject(self::isOldRole(...))->map(self::roleLabel(...))->values()->all())
                    ->badge()
                    ->wrap()
                    ->placeholder('No role'),
                Tables\Columns\TextColumn::make('mfa')
                    ->label('MFA')
                    ->state(fn (User $record) => Mfa::state($record))
                    ->badge()
                    ->color(fn (string $state) => [Mfa::ON => 'success', Mfa::WAITING => 'warning'][$state] ?? 'gray'),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\ActionGroup::make([
                    self::mfaAction('mfaOn', 'Turn on MFA', 'heroicon-o-lock-closed', [Mfa::OFF],
                        'They will set up an authenticator app on the next page they open. Unsaved work on their screen may be lost.',
                        Mfa::requireSetup(...)),
                    self::mfaAction('mfaReset', 'Reset MFA', 'heroicon-o-arrow-path', [Mfa::ON],
                        'For a new or lost phone. They will scan a new code, and the old codes stop working.',
                        Mfa::requireSetup(...)),
                    self::mfaAction('mfaOff', 'Turn off MFA', 'heroicon-o-lock-open', [Mfa::WAITING, Mfa::ON],
                        'They will sign in with only their password.',
                        Mfa::turnOff(...)),
                ])->label('MFA')->icon('heroicon-m-shield-check')->color('gray')->button()->size('sm')->outlined(),
            ])
            ->defaultSort('name')
            ->emptyStateHeading('No users here');
    }

    private static function mfaAction(string $name, string $label, string $icon, array $states, string $explain, \Closure $do): Tables\Actions\Action
    {
        return Tables\Actions\Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color('gray')
            ->visible(fn (User $record) => in_array(Mfa::state($record), $states, true))
            ->authorize(fn () => auth()->user()->hasRole('super_admin'))
            ->requiresConfirmation()
            ->modalHeading(fn (User $record) => "$label for {$record->name}?")
            ->modalDescription($explain)
            ->action(function (User $record, $livewire) use ($do) {
                $do($record);
                self::setUpOwnMfa($livewire);
                Notification::make()->success()->title('MFA for ' . $record->name . ': ' . Mfa::state($record->fresh()))->send();
            });
    }

    /** An administrator who has just turned it on for themselves goes straight to the setup page. */
    private static function setUpOwnMfa($livewire): void
    {
        $me = auth()->user()->fresh();
        if ($me->mfa_required && ! Mfa::passed(request(), $me)) {
            $livewire->redirect(self::getUrl('index'));
        }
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
            ->action(function ($livewire) use ($do) {
                $count = $do();
                self::setUpOwnMfa($livewire);
                Notification::make()->success()->title("MFA changed for $count user(s)")->send();
            });

        return ActionGroup::make([
            $action('mfaAllOn', 'Turn on MFA for all', 'heroicon-o-lock-closed', false,
                'Everyone, including you, will need a code from their phone. People who already use MFA keep their setup. Tell staff first: anyone signed in must set it up at once, and unsaved work may be lost.',
                Mfa::requireForAll(...)),
            $action('mfaAllOff', 'Turn off MFA for all', 'heroicon-o-lock-open', true,
                'Everyone will sign in with only their password. If you turn it on again later, everyone must scan a new code.',
                Mfa::turnOffForAll(...))->color('danger'),
        ])->label('MFA for all')->icon('heroicon-o-shield-check')->color('gray')->button();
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
