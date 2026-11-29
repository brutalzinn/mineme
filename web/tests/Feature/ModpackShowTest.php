<?php

use App\Livewire\ModpackList;
use App\Models\Modpack;
use App\Models\User;
use Livewire\Livewire;

it('shows the pack link players paste into the mod', function () {
    $owner = User::factory()->create();
    Modpack::create([
        'user_id' => $owner->id,
        'name' => 'Friends Pack', 'slug' => 'friends-pack',
        'loader_type' => 'forge', 'mc_version' => '1.20.1',
    ]);

    $this->actingAs($owner)
        ->get(route('modpacks.show', 'friends-pack'))
        ->assertOk()
        ->assertSee('Share with players')
        ->assertSee('value="'.route('modpacks.show', 'friends-pack').'"', false);
});

it('lets owners copy the pack link straight from the dashboard', function () {
    $owner = User::factory()->create();
    Modpack::create([
        'user_id' => $owner->id,
        'name' => 'Friends Pack', 'slug' => 'friends-pack',
        'loader_type' => 'forge', 'mc_version' => '1.20.1',
    ]);

    Livewire::actingAs($owner)
        ->test(ModpackList::class)
        ->assertSee('Copy pack link for players')
        ->assertSee(route('modpacks.show', 'friends-pack'));
});
