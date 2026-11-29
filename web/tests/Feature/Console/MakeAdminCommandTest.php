<?php

use App\Models\User;

it('makes an existing user an admin', function () {
    $user = User::factory()->create(['email' => 'first@example.com']);

    $this->artisan('app:make-admin', ['email' => 'first@example.com'])->assertSuccessful();

    expect($user->fresh()->hasRole('admin'))->toBeTrue();
});

it('fails for an unknown email', function () {
    $this->artisan('app:make-admin', ['email' => 'nobody@example.com'])->assertFailed();
});
