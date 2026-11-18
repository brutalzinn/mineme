<?php

use App\Livewire\Admin\UserForm;
use App\Livewire\Admin\UserIndex;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['name' => 'Boss']);
});

it('forbids non-admins from the admin area', function (string $route) {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route($route, $route === 'admin.users.edit' ? $this->admin : []))->assertForbidden();
})->with(['admin.users.index', 'admin.users.create', 'admin.users.edit']);

it('forbids non-admins from calling the components directly', function () {
    $user = User::factory()->create();
    $target = User::factory()->create();

    Livewire::actingAs($user)->test(UserIndex::class)->call('delete', $target->id)->assertForbidden();
    expect($target->fresh())->not->toBeNull();
});

it('shows the admin nav link only to user managers', function () {
    $this->actingAs($this->admin)->get(route('dashboard'))->assertSee(route('admin.users.index'));
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertDontSee(route('admin.users.index'));
});

it('lists users with their roles', function () {
    User::factory()->create(['name' => 'Steve']);

    $this->actingAs($this->admin)->get(route('admin.users.index'))
        ->assertOk()->assertSee('Steve')->assertSee('Boss')->assertSee('admin')->assertSee('creator');
});

it('creates a user with an initial password', function () {
    Livewire::actingAs($this->admin)->test(UserForm::class)
        ->set('name', 'Alex')->set('email', 'alex@example.com')
        ->set('roles', ['creator'])->set('password', 'secret-pass-123')
        ->call('save')->assertHasNoErrors()->assertRedirect(route('admin.users.index'));

    $alex = User::where('email', 'alex@example.com')->firstOrFail();
    expect(Hash::check('secret-pass-123', $alex->password))->toBeTrue()
        ->and($alex->hasRole('creator'))->toBeTrue()
        ->and($alex->hasVerifiedEmail())->toBeTrue();
});

it('creates a user and emails a reset link', function () {
    Notification::fake();

    Livewire::actingAs($this->admin)->test(UserForm::class)
        ->set('name', 'Alex')->set('email', 'alex@example.com')
        ->set('passwordMode', 'reset_link')
        ->call('save')->assertHasNoErrors();

    Notification::assertSentTo(User::where('email', 'alex@example.com')->first(), ResetPassword::class);
});

it('validates new users', function () {
    Livewire::actingAs($this->admin)->test(UserForm::class)
        ->set('name', '')->set('email', $this->admin->email)->set('password', '')
        ->call('save')->assertHasErrors(['name', 'email', 'password']);
});

it('edits name, email, roles and direct permissions', function () {
    $user = User::factory()->create();

    Livewire::actingAs($this->admin)->test(UserForm::class, ['user' => $user])
        ->assertSet('roles', ['creator'])
        ->set('name', 'Renamed')->set('email', 'renamed@example.com')
        ->set('roles', ['admin'])->set('permissions', ['modpacks.manage-any'])
        ->call('save')->assertHasNoErrors();

    $user->refresh();
    expect($user->name)->toBe('Renamed')
        ->and($user->email)->toBe('renamed@example.com')
        ->and($user->getRoleNames()->all())->toBe(['admin'])
        ->and($user->getDirectPermissions()->pluck('name')->all())->toBe(['modpacks.manage-any']);
});

it('does not let an admin remove their own admin role', function () {
    Livewire::actingAs($this->admin)->test(UserForm::class, ['user' => $this->admin])
        ->set('roles', ['creator'])->call('save')->assertHasErrors(['roles']);

    expect($this->admin->fresh()->hasRole('admin'))->toBeTrue();
});

it('deletes a user but not yourself', function () {
    $user = User::factory()->create();

    Livewire::actingAs($this->admin)->test(UserIndex::class)
        ->call('delete', $user->id)
        ->call('delete', $this->admin->id);

    expect($user->fresh())->toBeNull()->and($this->admin->fresh())->not->toBeNull();
});
