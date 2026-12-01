<?php

use App\Models\User;
use App\Support\Roles;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;

it('creates a verified admin from the configured credentials', function () {
    config(['app.admin.email' => 'owner@example.com', 'app.admin.password' => 'secret-pass']);

    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', 'owner@example.com')->firstOrFail();
    expect($admin->hasRole(Roles::Admin))->toBeTrue()
        ->and($admin->email_verified_at)->not->toBeNull()
        ->and(Hash::check('secret-pass', $admin->password))->toBeTrue();
});

it('skips the admin when no credentials are configured', function () {
    config(['app.admin.email' => null, 'app.admin.password' => null]);

    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBe(0);
});
