<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * The Crime module workflow overhaul introduces DPP (case allocation,
     * brief & charge finalization) and Law Clerk (intake stamping, court
     * filing) as distinct roles. Same idempotent pattern as
     * 2026_07_07_000000_seed_crime_module_roles.php so this is safe to run
     * anywhere `php artisan migrate` runs, including production.
     */
    public function up(): void
    {
        foreach (['cm.dpp', 'cm.lawclerk'] as $name) {
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Intentionally left as a no-op: rolling this back would delete role
        // rows that real users may already be assigned to (via
        // model_has_roles), silently breaking their access.
    }
};
