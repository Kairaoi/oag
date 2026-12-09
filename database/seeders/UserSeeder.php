<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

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
        $admin = $this->account(
            ['email' => 'adminuser@example.com'],
            ['name' => 'Admin User']
        );
        $admin->syncRoles(['super_admin', 'user']);

        // The Registrar is also the law clerk (one person): registers files,
        // files the signed charge in court, returns files to the Police.
        $registrar = $this->account(
            ['email' => 'lawyer1@example.com'],
            ['name' => 'Registrar']
        );
        $registrar->syncRoles(['registrar']);

        foreach (['Lawyer 2', 'Lawyer 3'] as $name) {
            $lawyer = $this->account(
                ['email' => strtolower(str_replace(' ', '', $name)) . '@example.com'],
                ['name' => $name]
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
        $dpp = $this->account(
            ['email' => 'dpp@example.com'],
            ['name' => 'DPP']
        );
        $dpp->syncRoles(['dpp']);

        $agReviewer = $this->account(
            ['email' => 'agreviewer@example.com'],
            ['name' => 'AG Reviewer']
        );
        $agReviewer->syncRoles(['ag']);

        // Earlier test accounts for roles that are now one person: the Deputy
        // DPP / allocator (now the DPP) and the separate law clerk (now the
        // Registrar). Move what they did to that person and remove them.
        $this->retire(['deputydpp@example.com', 'allocator@example.com', 'adminassistant@example.com'], $dpp);
        $this->retire(['lawclerk@example.com'], $registrar);
    }

    /** The practice password is written here for all to read, so it is only for practice computers. */
    private function account(array $email, array $values): User
    {
        $user = User::firstOrNew($email);
        if (app()->environment('local', 'testing')) {
            $values['password'] = Hash::make('Password123!');
        } elseif (! $user->exists) {
            $values['password'] = Hash::make(Str::random(40));
        }
        $user->fill($values)->save();

        return $user;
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
