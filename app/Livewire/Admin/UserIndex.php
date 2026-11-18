<?php

namespace App\Livewire\Admin;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Admin list of every account with its roles. Route requires `users.manage`.
 */
#[Layout('layouts.app')]
class UserIndex extends Component
{
    public string $search = '';

    public function delete(int $userId): void
    {
        abort_unless(Auth::user()->can('users.manage'), 403);

        if ($userId === Auth::id()) {
            session()->flash('error', "You can't delete your own account here.");

            return;
        }

        $user = User::findOrFail($userId);
        $user->delete();

        session()->flash('status', "\"{$user->name}\" was deleted.");
    }

    public function render(): View
    {
        $users = User::query()
            ->with('roles')
            ->withCount('modpacks')
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', '%'.$this->search.'%')
                ->orWhere('email', 'like', '%'.$this->search.'%')))
            ->orderBy('name')
            ->get();

        return view('livewire.admin.user-index', ['users' => $users]);
    }
}
