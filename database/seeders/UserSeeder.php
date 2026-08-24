<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Guarantees known-password logins with the right roles for the accounts
     * CriminalJusticeSystemSeeder creates (which inserts raw rows via
     * DB::table() and never assigns any role), so login + role access
     * survive migrate:fresh --seed instead of being patched by hand.
     *
     * Roles themselves (super_admin/staff/user/registrar/dpp/ag/law_clerk)
     * are created by RoleSeeder, which runs before this in DatabaseSeeder —
     * this only assigns them.
     */
    public function run()
    {
        $admin = User::updateOrCreate(
            ['email' => 'adminuser@example.com'],
            ['name' => 'Admin User', 'password' => Hash::make('Password123!')]
        );
        $admin->syncRoles(['super_admin', 'user']);

        // Named "Registrar", not "Lawyer 1" — this account only ever holds
        // the registrar role (case intake + court filing prep), never the
        // lawyer role, so a lawyer-style name was misleading about what it
        // can actually do.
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

        $assistant = User::updateOrCreate(
            ['email' => 'adminassistant@example.com'],
            ['name' => 'Admin Assistant', 'password' => Hash::make('Password123!')]
        );
        $assistant->syncRoles(['super_admin']);

        $agReviewer = User::updateOrCreate(
            ['email' => 'agreviewer@example.com'],
            ['name' => 'AG Reviewer', 'password' => Hash::make('Password123!')]
        );
        $agReviewer->syncRoles(['ag']);

        $dpp = User::updateOrCreate(
            ['email' => 'dpp@example.com'],
            ['name' => 'DPP', 'password' => Hash::make('Password123!')]
        );
        $dpp->syncRoles(['dpp']);

        $lawClerk = User::updateOrCreate(
            ['email' => 'lawclerk@example.com'],
            ['name' => 'Law Clerk', 'password' => Hash::make('Password123!')]
        );
        $lawClerk->syncRoles(['law_clerk']);
    }
}
