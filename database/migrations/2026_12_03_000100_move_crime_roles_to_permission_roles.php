<?php

use Database\Seeders\RoleSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * The crime module now checks permissions held by the roles RoleSeeder
     * defines (registrar, dpp, ag, user, super_admin) instead of the older
     * cm.* roles. Real accounts on a running server were given cm.* roles by
     * hand, so give each of them the matching new role. The old roles are
     * left in place (nothing checks them any more), so this is safe to run
     * more than once and loses nothing.
     */
    private const MAP = [
        'cm.registrar' => 'registrar',
        'cm.lawclerk' => 'registrar',   // the law clerk is the Registrar
        'law_clerk' => 'registrar',
        'cm.admin' => 'dpp',
        'cm.dpp' => 'dpp',
        'cm.allocator' => 'dpp',        // the Deputy DPP is the DPP
        'cm.user' => 'user',
        'cm.ag' => 'ag',
        'cm.sysadmin' => 'super_admin',
    ];

    public function up(): void
    {
        (new RoleSeeder())->run();

        foreach (self::MAP as $old => $new) {
            $oldRole = Role::where('name', $old)->where('guard_name', 'web')->first();
            $newRole = Role::where('name', $new)->where('guard_name', 'web')->first();
            if (!$oldRole || !$newRole) {
                continue;
            }

            $holders = DB::table('model_has_roles')->where('role_id', $oldRole->id)->get(['model_type', 'model_id']);
            foreach ($holders as $holder) {
                DB::table('model_has_roles')->insertOrIgnore([
                    'role_id' => $newRole->id,
                    'model_type' => $holder->model_type,
                    'model_id' => $holder->model_id,
                ]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Intentionally a no-op: the old roles were never removed.
    }
};
