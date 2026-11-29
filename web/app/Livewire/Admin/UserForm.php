<?php

namespace App\Livewire\Admin;

use App\Models\User;
use App\Support\Roles;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Admin form to register a new account or edit an existing one: name, email,
 * roles and direct permissions. New accounts get an initial password or a
 * password reset link by email.
 */
#[Layout('layouts.app')]
class UserForm extends Component
{
    #[Locked]
    public ?int $userId = null;

    public string $name = '';

    public string $email = '';

    /** @var list<string> */
    public array $roles = [Roles::Creator];

    /** @var list<string> */
    public array $permissions = [];

    /** 'password' sets an initial password, 'reset_link' emails a reset link. */
    public string $passwordMode = 'password';

    public string $password = '';

    public function mount(?User $user = null): void
    {
        if ($user?->exists) {
            $this->userId = $user->id;
            $this->name = $user->name;
            $this->email = $user->email;
            $this->roles = $user->getRoleNames()->values()->all();
            $this->permissions = $user->getDirectPermissions()->pluck('name')->values()->all();
        }
    }

    public function save()
    {
        abort_unless(Auth::user()->can(Roles::ManageUsers), 403);

        $creating = $this->userId === null;

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($this->userId)],
            'roles' => ['array'],
            'roles.*' => [Rule::exists('roles', 'name')],
            'permissions' => ['array'],
            'permissions.*' => [Rule::exists('permissions', 'name')],
            'passwordMode' => [Rule::in(['password', 'reset_link'])],
            'password' => $creating && $this->passwordMode === 'password'
                ? ['required', 'string', PasswordRule::defaults()]
                : ['nullable', 'string', PasswordRule::defaults()],
        ]);

        if ($this->userId === Auth::id() && ! in_array(Roles::Admin, $this->roles, true) && Auth::user()->hasRole(Roles::Admin)) {
            $this->addError('roles', "You can't remove your own admin role.");

            return;
        }

        $user = $creating ? new User : User::findOrFail($this->userId);
        $user->name = $this->name;
        $user->email = $this->email;

        if ($this->password !== '') {
            $user->password = $this->password;
        } elseif ($creating) {
            // Unknown random password until the user follows the reset link.
            $user->password = str()->random(40);
        }

        if ($creating) {
            $user->email_verified_at = now();
        }

        $user->save();
        $user->syncRoles($this->roles);
        $user->syncPermissions($this->permissions);

        if ($creating && $this->passwordMode === 'reset_link') {
            Password::sendResetLink(['email' => $user->email]);
        }

        session()->flash('status', $creating
            ? ($this->passwordMode === 'reset_link' ? "Account created. A password link was sent to {$user->email}." : 'Account created.')
            : 'Saved.');

        return $this->redirectRoute('admin.users.index', navigate: true);
    }

    public function render()
    {
        return view('livewire.admin.user-form', [
            'allRoles' => Role::orderBy('name')->pluck('name'),
            'allPermissions' => Permission::orderBy('name')->pluck('name'),
        ]);
    }
}
