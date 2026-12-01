<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Guarantees known-password logins with the crime module's cm.admin/cm.user
     * roles for the accounts CriminalJusticeSystemSeeder creates (which inserts
     * raw rows via DB::table() and never assigns any role), so login + role
     * access survive migrate:fresh --seed instead of being patched by hand.
     */
    public function run()
    {
        Role::firstOrCreate(['name' => 'cm.admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'cm.user', 'guard_name' => 'web']);
        // Registration-only role: can create/register a case (and add accused/
        // victim/incident, which carry no role restriction of their own) but
        // holds none of cm.user's powers (accept/reject, case review, court
        // case, appeal, court of appeal) or cm.admin's (allocate/reallocate).
        Role::firstOrCreate(['name' => 'cm.registrar', 'guard_name' => 'web']);
        // AG Review gate: approves/rejects a case before it can be dispatched
        // to court — distinct from cm.admin (allocation) and cm.user (review).
        Role::firstOrCreate(['name' => 'cm.ag', 'guard_name' => 'web']);
        // Allocation-only (e.g. a Deputy DPP): allocates/reallocates cases on
        // the DPP's behalf, without the DPP's other powers. Not assigned to
        // anyone by default — the DPP allocates.
        // See CriminalCaseAllocateRequest::ROLES.
        Role::firstOrCreate(['name' => 'cm.allocator', 'guard_name' => 'web']);
        // System administration: the only role User::canAccessPanel() lets
        // into the Filament admin panel (/admin — users & roles). Without it
        // seeded, nobody can reach the panel after migrate:fresh --seed.
        Role::firstOrCreate(['name' => 'cm.sysadmin', 'guard_name' => 'web']);

        // Filament Shield permissions for the admin panel's Users / Roles /
        // Permissions pages — the same 30 rows `php artisan shield:generate
        // --all --option=permissions --panel=admin` creates. Seeded here so the
        // Roles page has permissions to tick after migrate:fresh --seed.
        // (cm.sysadmin itself bypasses these via Shield's super_admin gate.)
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
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = User::updateOrCreate(
            ['email' => 'adminuser@example.com'],
            ['name' => 'Admin User', 'password' => Hash::make('Password123!')]
        );
        $admin->syncRoles(['cm.admin', 'cm.user', 'cm.sysadmin']);

        // Named "Registrar", not "Lawyer 1" — this account only ever holds
        // cm.registrar (case intake + Registry dispatch), never cm.user, so a
        // lawyer-style name was misleading about what it can actually do.
        $registrar = User::updateOrCreate(
            ['email' => 'lawyer1@example.com'],
            ['name' => 'Registrar', 'password' => Hash::make('Password123!')]
        );
        $registrar->syncRoles(['cm.registrar']);

        foreach (['Lawyer 2', 'Lawyer 3'] as $name) {
            $lawyer = User::updateOrCreate(
                ['email' => strtolower(str_replace(' ', '', $name)) . '@example.com'],
                ['name' => $name, 'password' => Hash::make('Password123!')]
            );
            $lawyer->syncRoles(['cm.user']);
        }

        // The Director of Public Prosecutions — Head of the Criminal
        // Prosecution Division (role cm.admin): allocates files, reviews the
        // lawyer's brief and charge, and submits files to the AG. This
        // account used to be seeded as "Admin Assistant"
        // (adminassistant@example.com); rename it in place so its history
        // (allocations, reviews) stays attached to the same user.
        if (!User::where('email', 'dpp@example.com')->exists()) {
            User::where('email', 'adminassistant@example.com')
                ->update(['email' => 'dpp@example.com']);
        }
        $dpp = User::updateOrCreate(
            ['email' => 'dpp@example.com'],
            ['name' => 'DPP', 'password' => Hash::make('Password123!')]
        );
        $dpp->syncRoles(['cm.admin']);

        $agReviewer = User::updateOrCreate(
            ['email' => 'agreviewer@example.com'],
            ['name' => 'AG Reviewer', 'password' => Hash::make('Password123!')]
        );
        $agReviewer->syncRoles(['cm.ag']);

        // The DPP and the Deputy DPP are one person, so the DPP account above
        // does the allocation too and no separate allocation-only account is
        // seeded. The cm.allocator role stays available (created above) for a
        // deputy appointed later. Remove the earlier test accounts that held
        // it, moving any allocations they made to the DPP.
        foreach (['deputydpp@example.com', 'allocator@example.com'] as $email) {
            $old = User::where('email', $email)->first();
            if (!$old) {
                continue;
            }
            \Illuminate\Support\Facades\DB::table('cases')->where('allocated_by', $old->id)->update(['allocated_by' => $dpp->id]);
            \Illuminate\Support\Facades\DB::table('cases')->where('updated_by', $old->id)->update(['updated_by' => $dpp->id]);
            \Illuminate\Support\Facades\DB::table('case_reallocations')->where('created_by', $old->id)->update(['created_by' => $dpp->id]);
            \Illuminate\Support\Facades\DB::table('case_reallocations')->where('updated_by', $old->id)->update(['updated_by' => $dpp->id]);
            $old->syncRoles([]);
            try {
                $old->delete();
            } catch (\Illuminate\Database\QueryException $e) {
                // Still referenced elsewhere: keep the account, with no role.
            }
        }
    }
}
