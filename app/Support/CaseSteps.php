<?php

namespace App\Support;

use App\Filament\Resources\UserResource;
use App\Models\User;
use App\Notifications\PermissionsChanged;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The steps of a criminal case and which roles may do them. The administrator
 * changes this on the Permissions page; every change is kept as a message to
 * the administrators, the AG and the DPP, which is also the history.
 */
class CaseSteps
{
    /** What each role may do to begin with, and after "Back to normal". */
    public const DEFAULTS = [
        // Submitting a brief and working an allocated appeal go by who the lawyer on the case is, not by permission.
        'user' => ['RecordCourtCase:Case', 'RecordCourtOfAppeal:Case', 'AcceptReject:Case'],
        // The Registrar and the law clerk are one person, so this role holds all the registry work.
        'registrar' => [
            'Create:Case', 'RecordClosure:Case', 'FileCourtCase:Case',
            'ReturnMagistratesReferral:Case', 'RecordCourtCaseClosure:Case', 'RecordCourtNotice:Case',
        ],
        'dpp' => ['Allocate:Case', 'Reallocate:Case', 'Review:Case', 'Reject:Case', 'AllocateAppeal:Case', 'Close:Case', 'Delete:Case'],
        // AllocateAppeal:Case: "the AG can also allocate direct" an appeal by the accused.
        'ag' => ['DecideAgReview:Case', 'DecideAppealGrounds:Case', 'AllocateAppeal:Case'],
    ];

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
        'RecordClosure:Case' => 'Return files to the Police',
        'Close:Case' => 'Close a finished case',
        'Delete:Case' => 'Delete a case registered by mistake',
    ];

    /** Permissions that always move together with a step. */
    private const TOGETHER = ['RecordClosure:Case' => ['ReturnMagistratesReferral:Case', 'RecordCourtCaseClosure:Case']];

    /** The lawyer's steps belong to the lawyer on the case; the AG's are the check on the DPP. */
    private const LOCKED = [
        'AcceptReject:Case' => 'user', 'RecordCourtCase:Case' => 'user', 'RecordCourtOfAppeal:Case' => 'user',
        'DecideAgReview:Case' => 'ag', 'DecideAppealGrounds:Case' => 'ag',
    ];

    /**
     * Lawyer and Staff are left out: holding one of these steps shows a person
     * every criminal case, and a lawyer sees only their own.
     */
    private const MAIN_ROLES = ['registrar', 'dpp', 'ag'];

    /** Names the code gives a meaning to. */
    private const RESERVED = ['panel_user', 'civil.user', 'administrator', 'senior counsel'];

    public static function isLocked(string $step): bool
    {
        return isset(self::LOCKED[$step]);
    }

    /** The steps that can be given to another role. */
    public static function movable(): array
    {
        return array_diff_key(self::STEPS, self::LOCKED);
    }

    public static function isCustom(string $role): bool
    {
        return ! isset(UserResource::ROLE_WORK[$role]) && ! str_starts_with($role, 'cm.') && ! in_array(Str::lower($role), self::RESERVED, true);
    }

    /** The roles a movable step can be given to, by id. */
    public static function offeredRoles(): Collection
    {
        return Role::where('guard_name', 'web')->orderBy('name')->get()
            ->filter(fn (Role $role) => in_array($role->name, self::MAIN_ROLES, true) || self::isCustom($role->name))
            ->keyBy('id')->toBase();
    }

    /** What a role does, in words: the fixed text, or for an added role its steps. */
    public static function describe(Role $role): ?string
    {
        return UserResource::ROLE_WORK[$role->name]
            ?? (implode('. ', array_intersect_key(self::STEPS, $role->permissions->keyBy('name')->all())) ?: null);
    }

    /** Who does a step, to tell them about it. An administrator can do everything, but is not asked to. */
    public static function people(string $step): Collection
    {
        return User::whereHas('roles', fn ($role) => $role->where('name', '!=', 'super_admin')
            ->whereHas('permissions', fn ($permission) => $permission->where('name', $step)))->get();
    }

    public static function change(string $step, array $roleIds, string $approval): void
    {
        abort_unless(isset(self::movable()[$step]), 403);
        $offered = self::offeredRoles();
        $chosen = $offered->only($roleIds);
        if (! User::whereNull('blocked_at')->whereHas('roles', fn ($role) => $role->whereIn('roles.id', $chosen->keys()))->exists()) {
            throw ValidationException::withMessages(['roles' => 'Nobody has this role yet, so nobody could do the step. Tick another role too.']);
        }

        $names = fn (Collection $roles) => $roles->map(fn (Role $role) => UserResource::roleLabel($role->name))->implode(', ') ?: 'nobody';
        $before = $offered->filter(fn (Role $role) => $role->hasPermissionTo(self::permission($step)));
        if ($before->keys()->sort()->values()->all() === $chosen->keys()->sort()->values()->all()) {
            return;
        }

        self::save(function () use ($offered, $chosen, $step) {
            $permissions = self::permissions([$step]);
            foreach ($offered as $id => $role) {
                $chosen->has($id) ? $role->givePermissionTo($permissions) : $permissions->each(fn ($permission) => $role->revokePermissionTo($permission));
            }
        }, self::STEPS[$step] . ': was ' . $names($before) . ', now ' . $names($chosen), $approval);
    }

    public static function addRole(string $name, array $steps, string $approval): void
    {
        $name = trim($name);
        $steps = array_values(array_intersect(array_keys(self::movable()), $steps));
        if ($problem = $steps === [] ? 'Tick at least one step.' : self::problemWithName($name)) {
            throw ValidationException::withMessages(['name' => $problem]);
        }

        self::save(fn () => Role::create(['name' => $name, 'guard_name' => 'web'])->givePermissionTo(self::permissions($steps)),
            "New role $name: " . implode('; ', array_intersect_key(self::STEPS, array_flip($steps))), $approval);
    }

    public static function problemWithName(string $name): ?string
    {
        $taken = Role::pluck('name')->merge(Role::pluck('name')->map(UserResource::roleLabel(...)))->map(fn ($role) => Str::lower($role));

        return $taken->contains(Str::lower(trim($name))) || ! self::isCustom(trim($name)) ? 'This name is already used. Choose another one.' : null;
    }

    /** Only an added role that nobody has, and whose steps another role can do too. */
    public static function canDelete(Role $role): bool
    {
        return self::isCustom($role->name) && ! $role->users()->exists()
            && $role->permissions->every(fn (Permission $permission) => $permission->roles()->whereNotIn('name', [$role->name, 'super_admin'])->exists());
    }

    public static function deleteRole(Role $role): void
    {
        abort_unless(self::canDelete($role), 403);
        self::save(fn () => $role->delete(), "Role {$role->name} deleted", 'Nobody had this role');
    }

    /** Whether the main roles still do exactly what they did to begin with. */
    public static function isNormal(): bool
    {
        $roles = Role::with('permissions')->whereIn('name', array_keys(self::DEFAULTS))->get();

        return $roles->every(fn (Role $role) => $role->permissions->pluck('name')->sort()->values()->all() === collect(self::DEFAULTS[$role->name])->sort()->values()->all());
    }

    /** Added roles keep their steps. */
    public static function backToNormal(string $approval): void
    {
        self::save(self::applyDefaults(...), 'The main roles were put back to normal', $approval);
    }

    public static function applyDefaults(): void
    {
        foreach (self::DEFAULTS as $name => $permissions) {
            Role::findOrCreate($name, 'web')->syncPermissions(array_map(self::permission(...), $permissions));
        }
    }

    /** Every change, newest first: what, who approved it, by whom and when. */
    public static function history(string $type = PermissionsChanged::class): Collection
    {
        return DB::table('notifications')->where('type', $type)->latest()->get()
            ->map(fn ($row) => (object) (json_decode($row->data, true) + ['at' => $row->created_at]))
            ->unique('change_id')->values();
    }

    private static function save(\Closure $change, string $what, string $approval): void
    {
        DB::transaction(function () use ($change, $what, $approval) {
            $change();
            $notice = new PermissionsChanged((string) Str::uuid(), $what, $approval, auth()->user()->name);
            User::role(['super_admin', 'ag', 'dpp'])->get()->each->notify($notice);
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private static function permissions(array $steps): Collection
    {
        return collect($steps)->flatMap(fn (string $step) => [$step, ...(self::TOGETHER[$step] ?? [])])->map(self::permission(...));
    }

    private static function permission(string $name): Permission
    {
        return Permission::findOrCreate($name, 'web');
    }
}
