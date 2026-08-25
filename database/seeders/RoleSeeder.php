<?php

namespace Database\Seeders;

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

        // The generic lawyer role — case-handling permissions here are for
        // actions that need a lawyer but not a *specific* one (Court Case /
        // Court of Appeal recording, Accept/Reject). Submitting a brief and
        // working an allocated appeal are deliberately NOT permission-gated
        // — those are identity checks (lawyer_id / allocated_to ownership),
        // not a blanket "any lawyer can do this" grant.
        $user = Role::firstOrCreate([
            'name' => 'user',
            'guard_name' => 'web',
        ]);

        $user->syncPermissions(
            Permission::whereIn('name', ['RecordCourtCase:Case', 'RecordCourtOfAppeal:Case', 'AcceptReject:Case'])->get(),
        );

        // Criminal case workflow actors (see the diagram this module was built
        // from: Registrar / Law Clerk / DPP / AG). Each gets only the
        // permissions their stage of the workflow needs — `submitBrief` isn't
        // here because it's gated by lawyer_id identity, not a permission.
        $registrar = Role::firstOrCreate(['name' => 'registrar', 'guard_name' => 'web']);
        $registrar->syncPermissions(
            Permission::whereIn('name', ['Create:Case', 'RecordClosure:Case'])->get(),
        );

        $dpp = Role::firstOrCreate(['name' => 'dpp', 'guard_name' => 'web']);
        $dpp->syncPermissions(
            Permission::whereIn('name', ['Allocate:Case', 'Reallocate:Case', 'Review:Case', 'Reject:Case', 'AllocateAppeal:Case'])->get(),
        );

        $ag = Role::firstOrCreate(['name' => 'ag', 'guard_name' => 'web']);
        $ag->syncPermissions(
            // AllocateAppeal:Case: "the AG can also allocate direct" — the
            // procedure's exception for a won-and-appealed case, letting AG
            // allocate the appeal without waiting on DPP.
            Permission::whereIn('name', ['DecideAgReview:Case', 'DecideAppealGrounds:Case', 'AllocateAppeal:Case'])->get(),
        );

        $lawClerk = Role::firstOrCreate(['name' => 'law_clerk', 'guard_name' => 'web']);
        $lawClerk->syncPermissions(
            Permission::whereIn('name', ['FileCourtCase:Case', 'ReturnMagistratesReferral:Case', 'RecordCourtCaseClosure:Case', 'RecordCourtNotice:Case'])->get(),
        );
    }
}
