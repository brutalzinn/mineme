<?php

use App\Models\User;
use App\Support\Roles;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Roles must exist everywhere (prod, tests) without a manual db:seed, and
 * accounts created before roles existed keep their right to publish packs.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new RolesAndPermissionsSeeder)->run();

        User::query()->each(fn (User $user) => $user->assignRole(Roles::Creator));
    }

    public function down(): void
    {
        //
    }
};
