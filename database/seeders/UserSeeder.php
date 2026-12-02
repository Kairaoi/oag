<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Guarantees known-password logins with the right roles for the accounts
     * CriminalJusticeSystemSeeder creates (which inserts raw rows via
     * DB::table() and never assigns any role), so login + role access
     * survive migrate:fresh --seed instead of being patched by hand.
     *
     * Roles and their permissions (super_admin, staff, user, registrar, dpp,
     * ag) are created by RoleSeeder, which runs before this in
     * DatabaseSeeder — this only assigns them.
     */
    public function run()
    {
        $admin = User::updateOrCreate(
            ['email' => 'adminuser@example.com'],
            ['name' => 'Admin User', 'password' => Hash::make('Password123!')]
        );
        $admin->syncRoles(['super_admin', 'user']);

        // The Registrar is also the law clerk (one person): registers files,
        // files the signed charge in court, returns files to the Police.
        $registrar = User::updateOrCreate(
            ['email' => 'lawyer1@example.com'],
            ['name' => 'Registrar', 'password' => Hash::make('Password123!')]
        );
        $registrar->syncRoles(['registrar']);

        foreach (['Lawyer 2', 'Lawyer 3'] as $name) {
            $lawyer = User::updateOrCreate(
                ['email' => strtolower(str_replace(' ', '', $name)) . '@example.com'],
                ['name' => $name, 'password' => Hash::make('Password123!')]
            );
            $lawyer->syncRoles(['user']);
        }

        // The Director of Public Prosecutions — Head of the Criminal
        // Prosecution Division, who also does the Deputy DPP's allocation.
        // This account used to be seeded as "Admin Assistant"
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
        $dpp->syncRoles(['dpp']);

        $agReviewer = User::updateOrCreate(
            ['email' => 'agreviewer@example.com'],
            ['name' => 'AG Reviewer', 'password' => Hash::make('Password123!')]
        );
        $agReviewer->syncRoles(['ag']);

        // Earlier test accounts for roles that are now one person: the Deputy
        // DPP / allocator (now the DPP) and the separate law clerk (now the
        // Registrar). Move what they did to that person and remove them.
        $this->retire(['deputydpp@example.com', 'allocator@example.com', 'adminassistant@example.com'], $dpp);
        $this->retire(['lawclerk@example.com'], $registrar);
    }

    private function retire(array $emails, User $successor): void
    {
        foreach ($emails as $email) {
            $old = User::where('email', $email)->first();
            if (!$old || $old->id === $successor->id) {
                continue;
            }
            foreach ([['cases', 'allocated_by'], ['cases', 'updated_by'], ['case_reallocations', 'created_by'], ['case_reallocations', 'updated_by'],
                      ['registry_dispatches', 'dispatched_by'], ['registry_dispatches', 'created_by'], ['police_returns', 'returned_by'], ['police_returns', 'created_by']] as [$table, $column]) {
                DB::table($table)->where($column, $old->id)->update([$column => $successor->id]);
            }
            $old->syncRoles([]);
            try {
                $old->delete();
            } catch (\Illuminate\Database\QueryException $e) {
                // Still referenced elsewhere: keep the account, with no role.
            }
        }
    }
}
