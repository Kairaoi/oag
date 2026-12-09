<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PermissionResource\Pages;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Permission;

/**
 * Read-only: each step of a criminal case and which roles may do it, in plain
 * words. RoleSeeder sets this. The admin panel's own permissions are left out,
 * because only administrators can open the panel.
 */
class PermissionResource extends Resource
{
    protected static ?string $model = Permission::class;

    protected static ?string $navigationIcon = 'heroicon-o-key';

    protected static ?string $navigationGroup = 'Access Control';

    protected static ?int $navigationSort = 3;

    /** In the order of a case. Reject:Case and AllocateAppeal:Case open no step of their own. */
    public const STEPS = [
        'Create:Case' => 'Register a new case',
        'Allocate:Case' => 'Give a case or an appeal to a lawyer',
        'AcceptReject:Case' => 'Accept or turn down a case they were given',
        'Reallocate:Case' => 'Change the lawyer on a case',
        'Review:Case' => 'Check the lawyer\'s review',
        'DecideAgReview:Case' => 'Approve the charges sent by the DPP',
        'FileCourtCase:Case' => 'File the signed charge in court',
        'RecordCourtCase:Case' => 'Record the court case and its result',
        'RecordCourtNotice:Case' => 'Record court notices, judgment copies and appeals by the accused',
        'DecideAppealGrounds:Case' => 'Advise on an appeal after a lost case, and decide who handles an appeal by the accused',
        'RecordCourtOfAppeal:Case' => 'Record a Court of Appeal case',
        'RecordClosure:Case' => 'Return a file to the Police: more investigation needed, or case closed',
        'ReturnMagistratesReferral:Case' => 'Return a file to the Police: for the Magistrates\' Court',
        'RecordCourtCaseClosure:Case' => 'Return a file to the Police: case won',
        'Close:Case' => 'Close a finished case',
        'Delete:Case' => 'Delete a case registered by mistake',
    ];

    public static function getEloquentQuery(): Builder
    {
        return RoleResource::inOrder(parent::getEloquentQuery()->with('roles')->whereIn('name', array_keys(self::STEPS)), array_keys(self::STEPS));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Step')
                    ->formatStateUsing(fn (string $state) => self::STEPS[$state])
                    ->wrap(),
                Tables\Columns\TextColumn::make('who')
                    ->label('Who can do it')
                    ->state(fn (Permission $record) => $record->roles->pluck('name')->reject('super_admin')->map(UserResource::roleLabel(...))->values()->all())
                    ->badge()
                    ->placeholder('Administrator only'),
            ])
            ->paginated(false);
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
