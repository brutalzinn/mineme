<?php

use App\Models\User;

/*
 * Guards the "every page wears the Minecraft theme" requirement: the shell,
 * the guest card and the landing page must use the mc-* design system rather
 * than the stock Breeze/Tailwind look.
 */

it('renders the MineMe landing page', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('MineMe')
        ->assertSee('Forge 1.20.1')
        ->assertSee(route('login'), false)
        ->assertDontSee('Laravel has the most extensive');
});

it('renders the guest shell in the Minecraft theme', function (string $path) {
    $this->get($path)
        ->assertOk()
        ->assertSee('mc-bg', false)
        ->assertSee('mc-panel', false)
        ->assertSee('data-testid="guest-card"', false);
})->with(['/login', '/register', '/forgot-password']);

it('renders the profile area in the Minecraft theme', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/profile')
        ->assertOk()
        ->assertSee('mc-panel', false)
        ->assertSee('data-testid="danger-zone"', false)
        ->assertSee('Profile Information')
        ->assertSee('Update Password')
        ->assertSee('Delete Account');
});

it('renders the authenticated shell with the hotbar nav and footer', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/dashboard')
        ->assertOk()
        ->assertSee('mc-bg', false)
        ->assertSee('data-testid="mc-nav"', false)
        ->assertSee('Forge 1.20.1')
        ->assertSee('My Modpacks');
});
