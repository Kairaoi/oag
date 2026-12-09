<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RoleResource\Pages;
use App\Models\User;
use BezhanSalleh\FilamentShield\Contracts\HasShieldPermissions;
use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Role;

/**
 * The roles, what each is for and who has it. Read-only: the code depends on
 * these roles by name, and Shield's own edit form knows only the admin panel's
 * permissions, so saving a role there removed all its case permissions.
 * RoleSeeder sets what each role may do; people get roles on the Users page.
 */
class RoleResource extends Resource implements HasShieldPermissions
{
    protected static ?string $model = Role::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationGroup = 'Access Control';

    protected static ?int $navigationSort = 2;

    public static function getPermissionPrefixes(): array
    {
        return ['view', 'view_any', 'create', 'update', 'delete', 'delete_any'];
    }

    /** Without the old cm.* roles, which no longer do anything. */
    public static function getEloquentQuery(): Builder
    {
        return self::inOrder(parent::getEloquentQuery()->with('users')->where('name', 'not like', 'cm.%'), array_keys(UserResource::ROLE_WORK));
    }

    /** Sorts by a list of names; anything not in the list comes last. */
    public static function inOrder(Builder $query, array $names): Builder
    {
        $cases = implode(' ', array_map(fn (int $i) => "when ? then $i", array_keys($names)));

        return $query->orderByRaw("case name $cases else " . count($names) . ' end', $names)->orderBy('name');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Role')
                    ->weight('semibold')
                    ->formatStateUsing(fn (string $state) => UserResource::roleLabel($state)),
                Tables\Columns\TextColumn::make('work')
                    ->label('What they do')
                    ->state(fn (Role $record) => UserResource::ROLE_WORK[$record->name] ?? null)
                    ->wrap(),
                Tables\Columns\TextColumn::make('people')
                    ->label('Who has it')
                    ->state(fn (Role $record) => $record->users->sortBy('name')->map(fn (User $user) => $user->name)->values()->all())
                    ->badge()
                    ->wrap()
                    ->placeholder('Nobody'),
            ])
            ->paginated(false);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListRoles::route('/')];
    }

    public static function getSlug(): string
    {
        return Utils::getResourceSlug();
    }
}
