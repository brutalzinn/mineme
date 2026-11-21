<?php

use App\Livewire\ModpackWizard;
use App\Models\Modpack;
use App\Models\User;
use Livewire\Livewire;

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
    config(['auth.registration_enabled' => true]);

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

it('renders the creator pages in the Minecraft theme', function () {
    $user = User::factory()->create();
    $pack = Modpack::create([
        'user_id' => $user->id,
        'name' => 'Themed Pack',
        'slug' => 'themed-pack',
        'loader_type' => 'forge',
        'mc_version' => '1.20.1',
    ]);

    foreach ([
        route('modpacks.create'),
        route('modpacks.edit', $pack->slug),
        route('modpacks.settings', $pack->slug),
        route('modpacks.show', $pack->slug),
    ] as $url) {
        $this->actingAs($user)->get($url)
            ->assertOk()
            ->assertSee('mc-panel', false)
            ->assertDontSee('style="text-shadow', false)
            ->assertDontSee('sm:rounded-lg', false);
    }
});

it('renders a themed flash message', function () {
    $this->blade('<x-flash :status="$status" />', ['status' => 'Saved!'])
        ->assertSee('Saved!')
        ->assertSee('mc-alert-success', false)
        ->assertSee('data-testid="flash"', false);
});

it('disables publishing actions while they run', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)->test(ModpackWizard::class)
        ->set('step', 6)
        ->assertSeeHtml('wire:loading.attr="disabled"');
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

it('links to the latest Forge and Fabric mod releases on the landing page', function () {
    config(['services.mod_releases.repository' => 'acme/mineme']);

    $this->get('/')
        ->assertOk()
        ->assertSee('id="download"', false)
        ->assertSee('https://github.com/acme/mineme/releases/latest/download/mineme-forge-1.20.1.jar', false)
        ->assertSee('https://github.com/acme/mineme/releases/latest/download/mineme-fabric-1.20.1.jar', false)
        ->assertSee('https://github.com/acme/mineme/releases/latest/download/mineme-fabric-1.21.jar', false)
        ->assertSee('https://github.com/acme/mineme/releases/latest/download/mineme-neoforge-1.21.jar', false)
        ->assertSee('https://github.com/acme/mineme/releases/latest/download/mineme-forge-1.21.jar', false)
        ->assertSee('https://github.com/acme/mineme/releases/latest/download/mineme-forge-1.16.jar', false)
        ->assertSee('https://github.com/acme/mineme/releases/latest/download/mineme-forge-1.18.jar', false)
        ->assertSee('https://github.com/acme/mineme/releases/latest/download/mineme-forge-1.19.jar', false)
        ->assertSee('https://github.com/acme/mineme/releases/latest/download/mineme-fabric-1.18.jar', false)
        ->assertSee('https://github.com/acme/mineme/releases/latest/download/mineme-fabric-1.19.jar', false)
        ->assertSee('https://github.com/acme/mineme/releases/latest/download/mineme-fabric-1.16.jar', false)
        ->assertSee('https://github.com/acme/mineme/releases/latest/download/mineme-fabric-1.17.jar', false)
        ->assertSee('https://github.com/acme/mineme/releases/latest/download/mineme-forge-1.12.jar', false)
        ->assertSee('https://github.com/acme/mineme/releases/latest/download/mineme-neoforge-1.20.jar', false);
});
