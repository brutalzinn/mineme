<?php

namespace App\Policies;

use App\Models\Modpack;
use App\Models\User;
use App\Support\Roles;

/**
 * Owners manage their own packs; `modpacks.manage-any` manages every pack.
 * Admins pass everything through the Gate::before hook in AppServiceProvider.
 */
class ModpackPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Modpack $modpack): bool
    {
        return $this->ownsOrManagesAny($user, $modpack);
    }

    public function create(User $user): bool
    {
        return $user->can(Roles::CreateModpacks);
    }

    public function update(User $user, Modpack $modpack): bool
    {
        return $this->ownsOrManagesAny($user, $modpack);
    }

    public function delete(User $user, Modpack $modpack): bool
    {
        return $this->ownsOrManagesAny($user, $modpack);
    }

    protected function ownsOrManagesAny(User $user, Modpack $modpack): bool
    {
        return $modpack->user_id === $user->id || $user->can(Roles::ManageAnyModpack);
    }
}
