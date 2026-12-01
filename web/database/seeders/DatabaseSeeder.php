<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\Roles;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the roles and the admin account from ADMIN_EMAIL / ADMIN_PASSWORD.
     */
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        $email = config('app.admin.email');
        $password = config('app.admin.password');

        if (blank($email) || blank($password)) {
            $this->command?->warn('ADMIN_EMAIL / ADMIN_PASSWORD not set; skipping the admin account.');

            return;
        }

        $admin = User::updateOrCreate(['email' => $email], [
            'name' => 'Admin',
            'password' => Hash::make($password),
            'email_verified_at' => now(),
        ]);

        $admin->assignRole(Roles::Admin);
    }
}
