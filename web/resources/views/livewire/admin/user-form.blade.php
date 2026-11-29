<div class="py-10">
    <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <a href="{{ route('admin.users.index') }}" wire:navigate class="mc-btn mc-btn-stone mc-btn-sm">⬅ Back</a>

        <form wire:submit="save" class="mc-panel space-y-5">
            <h1 class="mc-title text-2xl">{{ $userId ? 'Edit '.$name : 'New player' }}</h1>

            <div>
                <label for="name" class="block font-bold mb-1">Name</label>
                <input id="name" type="text" wire:model="name" class="mc-input">
                <x-input-error :messages="$errors->get('name')" class="mt-1" />
            </div>

            <div>
                <label for="email" class="block font-bold mb-1">Email</label>
                <input id="email" type="email" wire:model="email" class="mc-input">
                <x-input-error :messages="$errors->get('email')" class="mt-1" />
            </div>

            <div>
                <span class="block font-bold mb-1">Roles</span>
                <div class="flex flex-wrap gap-4">
                    @foreach ($allRoles as $role)
                        <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" value="{{ $role }}" wire:model="roles" class="mc-checkbox"> {{ $role }}</label>
                    @endforeach
                </div>
                <x-input-error :messages="$errors->get('roles')" class="mt-1" />
            </div>

            <div>
                <span class="block font-bold mb-1">Extra permissions <span class="font-normal text-stone-500">(on top of the roles)</span></span>
                <div class="flex flex-wrap gap-4">
                    @foreach ($allPermissions as $permission)
                        <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" value="{{ $permission }}" wire:model="permissions" class="mc-checkbox"> <code>{{ $permission }}</code></label>
                    @endforeach
                </div>
                <x-input-error :messages="$errors->get('permissions')" class="mt-1" />
            </div>

            @if ($userId)
                <div>
                    <label for="password" class="block font-bold mb-1">New password <span class="font-normal text-stone-500">(leave empty to keep)</span></label>
                    <input id="password" type="password" wire:model="password" class="mc-input" autocomplete="new-password">
                    <x-input-error :messages="$errors->get('password')" class="mt-1" />
                </div>
            @else
                <div>
                    <span class="block font-bold mb-1">Password</span>
                    <div class="flex flex-wrap gap-4 mb-2">
                        <label class="flex items-center gap-2 cursor-pointer"><input type="radio" value="password" wire:model.live="passwordMode"> Set a password now</label>
                        <label class="flex items-center gap-2 cursor-pointer"><input type="radio" value="reset_link" wire:model.live="passwordMode"> Email them a link to choose one</label>
                    </div>
                    @if ($passwordMode === 'password')
                        <input id="password" type="password" wire:model="password" class="mc-input" autocomplete="new-password">
                    @endif
                    <x-input-error :messages="$errors->get('password')" class="mt-1" />
                </div>
            @endif

            <button type="submit" class="mc-btn mc-btn-green w-full text-lg" wire:loading.attr="disabled">💾 Save</button>
        </form>
    </div>
</div>
