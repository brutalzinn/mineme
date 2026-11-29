<?php

namespace App\Livewire;

use App\Models\Modpack;
use App\Support\Roles;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Dashboard list: the user's own modpacks, or every pack for `modpacks.manage-any` (and admins).
 */
class ModpackList extends Component
{
    public string $search = '';

    public function render()
    {
        $user = Auth::user();

        $modpacks = Modpack::query()
            ->unless($user->can(Roles::ManageAnyModpack), fn ($q) => $q->where('user_id', $user->id))
            ->when($this->search !== '', fn ($q) => $q->where('name', 'like', '%'.$this->search.'%'))
            ->withCount('commits')
            ->latest('updated_at')
            ->get();

        return view('livewire.modpack-list', ['modpacks' => $modpacks]);
    }
}
