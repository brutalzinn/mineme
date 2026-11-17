<?php

use App\Livewire\ModpackList;
use App\Livewire\ModpackSettings;
use App\Models\Modpack;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->pack = Modpack::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'Cool Pack', 'slug' => 'cool-pack',
        'loader_type' => 'forge', 'mc_version' => '1.20.1',
    ]);
});

it('lists modpacks on the dashboard', function () {
    $this->actingAs($this->user)->get(route('dashboard'))
        ->assertOk()->assertSeeLivewire(ModpackList::class)->assertSee('Cool Pack');
});

it('filters the list by search', function () {
    Livewire::actingAs($this->user)->test(ModpackList::class)
        ->set('search', 'zzz')->assertDontSee('cool-pack/settings')
        ->set('search', 'cool')->assertSee('Cool Pack');
});

it('renders the settings page and the show page', function () {
    $this->actingAs($this->user)->get(route('modpacks.settings', 'cool-pack'))->assertOk();
    $this->actingAs($this->user)->get(route('modpacks.show', 'cool-pack'))->assertOk()->assertSee('History');
});

it('updates details but keeps the slug', function () {
    Livewire::actingAs($this->user)->test(ModpackSettings::class, ['slug' => 'cool-pack'])
        ->set('name', 'Renamed')->set('description', 'Hi')->set('mcVersion', '1.20.2')
        ->call('save')->assertHasNoErrors();

    $this->pack->refresh();
    expect($this->pack->name)->toBe('Renamed')
        ->and($this->pack->description)->toBe('Hi')
        ->and($this->pack->mc_version)->toBe('1.20.2')
        ->and($this->pack->slug)->toBe('cool-pack');
});

it('requires a name', function () {
    Livewire::actingAs($this->user)->test(ModpackSettings::class, ['slug' => 'cool-pack'])
        ->set('name', '')->call('save')->assertHasErrors(['name']);
});

it('deletes a modpack', function () {
    Livewire::actingAs($this->user)->test(ModpackSettings::class, ['slug' => 'cool-pack'])
        ->call('delete')->assertRedirect(route('dashboard'));

    expect(Modpack::count())->toBe(0);
});
