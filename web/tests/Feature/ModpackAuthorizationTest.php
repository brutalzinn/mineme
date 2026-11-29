<?php

use App\Livewire\CommitEditor;
use App\Livewire\ModpackList;
use App\Livewire\ModpackSettings;
use App\Models\Modpack;
use App\Models\User;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->other = User::factory()->create();
    $this->pack = Modpack::create([
        'user_id' => $this->owner->id,
        'name' => 'Owned Pack', 'slug' => 'owned-pack',
        'loader_type' => 'forge', 'mc_version' => '1.20.1',
    ]);
});

it('lets the owner open, edit files and change settings', function () {
    $this->actingAs($this->owner)->get(route('modpacks.show', 'owned-pack'))->assertOk();
    $this->actingAs($this->owner)->get(route('modpacks.edit', 'owned-pack'))->assertOk();
    $this->actingAs($this->owner)->get(route('modpacks.settings', 'owned-pack'))->assertOk();
});

it('forbids other users from every pack page', function (string $route) {
    $this->actingAs($this->other)->get(route($route, 'owned-pack'))->assertForbidden();
})->with(['modpacks.show', 'modpacks.edit', 'modpacks.settings']);

it('forbids other users from rolling back', function () {
    $this->actingAs($this->other)->post(route('modpacks.rollback', ['owned-pack', 'abc123abc123']))->assertForbidden();
});

it('forbids other users in the Livewire components', function () {
    Livewire::actingAs($this->other)->test(CommitEditor::class, ['slug' => 'owned-pack'])->assertForbidden();
    Livewire::actingAs($this->other)->test(ModpackSettings::class, ['slug' => 'owned-pack'])->assertForbidden();
});

it('lists only the user\'s own packs on the dashboard', function () {
    Livewire::actingAs($this->other)->test(ModpackList::class)->assertDontSee('Owned Pack');
    Livewire::actingAs($this->owner)->test(ModpackList::class)->assertSee('Owned Pack');
});

it('lets modpacks.manage-any see and edit every pack', function () {
    $this->other->givePermissionTo('modpacks.manage-any');

    Livewire::actingAs($this->other)->test(ModpackList::class)->assertSee('Owned Pack')->assertSee('owned-pack/settings');
    $this->actingAs($this->other)->get(route('modpacks.settings', 'owned-pack'))->assertOk();
    $this->actingAs($this->other)->get(route('modpacks.edit', 'owned-pack'))->assertOk();
});

it('lets the admin role manage every pack without explicit permissions', function () {
    $admin = User::factory()->create();
    $admin->syncRoles(['admin']);
    $admin->syncPermissions([]);
    Role::findByName('admin')->syncPermissions([]);

    $this->actingAs($admin)->get(route('modpacks.settings', 'owned-pack'))->assertOk();
    $this->actingAs($admin)->get(route('admin.users.index'))->assertOk();
});

it('requires modpacks.create to make a new pack', function () {
    $this->other->syncRoles([]);

    $this->actingAs($this->other)->get(route('modpacks.create'))->assertForbidden();
    $this->actingAs($this->owner)->get(route('modpacks.create'))->assertOk();
});
