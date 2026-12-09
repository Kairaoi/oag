<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Filament\Resources\UserResource\RelationManagers;
use App\Models\User;
use App\Support\Mfa;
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
                    ->options(Role::pluck('name', 'id'))
                    ->helperText('Roles govern what this user can do (Crime module: dpp = DPP, user = Lawyer, registrar = Registrar / law clerk, ag = Attorney General, super_admin = admin panel). Each role\'s permissions are set under Roles.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable(),
                Tables\Columns\TextColumn::make('email')
                    ->searchable(),
                Tables\Columns\TextColumn::make('roles.name')
                    ->badge()
                    ->label('Roles'),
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
            ->filters([
                //
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                self::mfaAction('mfaOn', 'Turn on MFA', 'heroicon-o-lock-closed', [Mfa::OFF],
                    'They will set up an authenticator app on the next page they open. Unsaved work on their screen may be lost.',
                    Mfa::requireSetup(...)),
                self::mfaAction('mfaReset', 'Reset MFA', 'heroicon-o-arrow-path', [Mfa::ON],
                    'For a new or lost phone. They will scan a new code, and the old codes stop working.',
                    Mfa::requireSetup(...)),
                self::mfaAction('mfaOff', 'Turn off MFA', 'heroicon-o-lock-open', [Mfa::WAITING, Mfa::ON],
                    'They will sign in with only their password.',
                    Mfa::turnOff(...)),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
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
            ->action(function (User $record) use ($do) {
                $do($record);
                Notification::make()->success()->title('MFA for ' . $record->name . ': ' . Mfa::state($record->fresh()))->send();
            });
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
