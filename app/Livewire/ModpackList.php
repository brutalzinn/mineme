<?php

namespace App\Livewire;

use App\Models\Modpack;
use Livewire\Component;

/**
 * Dashboard list of every modpack (no ownership checks for now, see docs/decisions.md).
 */
class ModpackList extends Component
{
    public string $search = '';

    public function render()
    {
        $modpacks = Modpack::query()
            ->when($this->search !== '', fn ($q) => $q->where('name', 'like', '%'.$this->search.'%'))
            ->withCount('commits')
            ->latest('updated_at')
            ->get();

        return view('livewire.modpack-list', ['modpacks' => $modpacks]);
    }
}
