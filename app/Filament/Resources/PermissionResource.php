<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PermissionResource\Pages;
use App\Support\CaseSteps;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Each step of a criminal case and which roles may do it, in plain words. The
 * admin panel's own permissions are left out, because only administrators can
 * open the panel.
 */
class PermissionResource extends Resource
{
    protected static ?string $model = Permission::class;

    protected static ?string $navigationIcon = 'heroicon-o-key';

    protected static ?string $navigationGroup = 'Access Control';

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        $steps = array_keys(CaseSteps::STEPS);

        return RoleResource::inOrder(parent::getEloquentQuery()->with('roles')->whereIn('name', $steps), $steps);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Step')
                    ->formatStateUsing(fn (string $state) => CaseSteps::STEPS[$state])
                    ->wrap(),
                Tables\Columns\TextColumn::make('who')
                    ->label('Who can do it')
                    ->state(fn (Permission $record) => $record->roles->pluck('name')->reject('super_admin')->map(UserResource::roleLabel(...))->values()->all())
                    ->badge()
                    ->wrap()
                    ->placeholder('Administrator only'),
            ])
            ->actions([
                Tables\Actions\Action::make('locked')
                    ->label('Always theirs')
                    ->icon('heroicon-m-lock-closed')->color('gray')->disabled()
                    ->visible(fn (Permission $record) => CaseSteps::isLocked($record->name)),
                Tables\Actions\Action::make('change')
                    ->icon('heroicon-m-pencil-square')
                    ->visible(fn (Permission $record) => ! CaseSteps::isLocked($record->name))
                    ->authorize(fn () => auth()->user()->hasRole('super_admin'))
                    ->modalHeading(fn (Permission $record) => CaseSteps::STEPS[$record->name])
                    ->modalDescription('Tick who can do this step. Anyone with a step here can see every criminal case.')
                    ->modalWidth('lg')
                    ->modalSubmitActionLabel('Save')
                    ->fillForm(fn (Permission $record) => ['roles' => $record->roles->pluck('id')->intersect(CaseSteps::offeredRoles()->keys())->map(fn ($id) => (string) $id)->values()->all()])
                    ->form([
                        Forms\Components\CheckboxList::make('roles')
                            ->hiddenLabel()
                            ->options(fn () => CaseSteps::offeredRoles()->map(fn (Role $role) => UserResource::roleLabel($role->name))->all())
                            ->required()
                            ->validationMessages(['required' => 'Tick at least one role, so that somebody can do this step.']),
                        self::approval(),
                    ])
                    ->action(function (Permission $record, array $data, Tables\Actions\Action $action) {
                        self::attempt(fn () => CaseSteps::change($record->name, $data['roles'], $data['approval']), $action);
                    }),
            ])
            ->paginated(false);
    }

    public static function approval(): Forms\Components\TextInput
    {
        return Forms\Components\TextInput::make('approval')
            ->label('Who approved this?')
            ->placeholder('e.g. DPP, letter of 9 December')
            ->helperText('The AG and the DPP will get a message about this change.')
            ->required()
            ->maxLength(200);
    }

    /** Does it, or says why not and leaves the window open. */
    public static function attempt(\Closure $do, $action): void
    {
        try {
            $do();
        } catch (\Illuminate\Validation\ValidationException $e) {
            Notification::make()->danger()->title('Not saved')->body($e->getMessage())->send();
            $action->halt();
        }
        Notification::make()->success()->title('Saved')->send();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPermissions::route('/'),
        ];
    }
}
