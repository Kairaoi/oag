<?php

namespace Database\Seeders;

use App\Support\CaseSteps;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::whereIn('name', [
            'Allocate:CriminalCase', 'Approve:CriminalCase', 'Reject:CriminalCase', 'Reallocate:CriminalCase',
            'Accept:Case', 'CloseInsufficientEvidence:Case', 'ApproveForCourt:Case',
            // Appeal filing is now gated to the DPP-allocated lawyer (or
            // Allocate:Case) instead of a dedicated permission — DPP allocates
            // the appeal lawyer in both the win- and lose-appealed cases, the
            // AG's role in appeals is advisory only.
            'RecordAppeal:Case',
        ])->delete();

        foreach ([
            'Create:Case', 'Allocate:Case', 'Reallocate:Case', 'Review:Case',
            'DecideAgReview:Case', 'Reject:Case',
            'FileCourtCase:Case',
            // Allocating a *judgment appeal* (as opposed to allocating the
            // original case, still DPP-only via Allocate:Case) — per the OAG
            // procedure's appeal clause, DPP normally does this, but "the AG
            // can also allocate direct" for a won-and-appealed case. Kept
            // distinct from Allocate:Case so AG doesn't also gain the power
            // to allocate original case files, which stays DPP-only.
            'AllocateAppeal:Case',
            // Registrar is the only one who creates a case — closes a gap
            // where case creation (and its accused/victim/incident intake
            // sub-steps) had no role gate at all.
            'RecordClosure:Case',
            'ReturnMagistratesReferral:Case',
            'DecideAppealGrounds:Case',
            'RecordCourtCase:Case',
            'RecordCourtOfAppeal:Case',
            'AcceptReject:Case',
            // Law Clerk returns a WON case's file to Police, closing it out —
            // the same tracked-closure pattern as RecordClosure:Case /
            // ReturnMagistratesReferral:Case, for the third (win) track.
            'RecordCourtCaseClosure:Case',
            // The Registry's two "physical handoff" confirmations: the
            // signed charge copy coming back from Court and being given to
            // the lawyer, and any court notice (PTC, etc.) arriving via the
            // pigeon hole and being relayed to the lawyer.
            'RecordCourtNotice:Case',
            // DPP: close a finished matter (procedure 15-16), and delete a
            // case record registered in error.
            'Close:Case', 'Delete:Case',
            // UserPolicy (and the Filament User resource) authorize against these,
            // but nothing previously created the rows — staff/super_admin synced
            // against permissions that didn't exist, so both ended up with none
            // of them and User management was unreachable for everyone.
            'ViewAny:User', 'View:User', 'Create:User', 'Update:User', 'Delete:User',
            'DeleteAny:User', 'Restore:User', 'RestoreAny:User', 'ForceDelete:User',
            'ForceDeleteAny:User', 'Replicate:User', 'Reorder:User',
        ] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        // Filament Shield permissions for the admin panel's Users / Roles /
        // Permissions pages — the same rows `php artisan shield:generate
        // --all --option=permissions --panel=admin` creates, so the Roles page
        // has permissions to tick after migrate:fresh --seed. (super_admin
        // bypasses these via Shield's super-admin gate.)
        $resourcePrefixes = config('filament-shield.permission_prefixes.resource');
        $shieldPermissions = [
            'user' => $resourcePrefixes,
            'permission' => $resourcePrefixes,
            // Shield's own RoleResource only exposes these six.
            'role' => ['view', 'view_any', 'create', 'update', 'delete', 'delete_any'],
        ];
        foreach ($shieldPermissions as $entity => $prefixes) {
            foreach ($prefixes as $prefix) {
                Permission::firstOrCreate(['name' => "{$prefix}_{$entity}", 'guard_name' => 'web']);
            }
        }

        $superAdmin = Role::firstOrCreate([
            'name' => 'super_admin',
            'guard_name' => 'web',
        ]);

        $superAdmin->syncPermissions(Permission::where('guard_name', 'web')->get());

        $staff = Role::firstOrCreate([
            'name' => 'staff',
            'guard_name' => 'web',
        ]);

        $staff->syncPermissions(
            Permission::whereIn('name', ['ViewAny:User', 'View:User'])->get(),
        );

        // The lawyer, Registrar, DPP and AG: what each may do is in CaseSteps.
        // Running this again must not undo the administrator's own changes.
        if (CaseSteps::history()->isEmpty()) {
            CaseSteps::applyDefaults();
        }
    }
}
