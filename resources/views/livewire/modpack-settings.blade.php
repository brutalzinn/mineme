<div class="py-10" x-data="{ confirmDelete: false }">
    <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <a href="{{ route('dashboard') }}" wire:navigate class="mc-btn mc-btn-stone mc-btn-sm">⬅ Back</a>

        <x-flash class="mb-0" />

        <form wire:submit="save" class="mc-panel space-y-5">
            <h1 class="mc-title text-2xl">Edit {{ $modpack->name }}</h1>

            <div>
                <label for="name" class="block font-bold mb-1">Name</label>
                <input id="name" type="text" wire:model="name" class="mc-input">
                <x-input-error :messages="$errors->get('name')" class="mt-1" />
            </div>

            <div>
                <label for="description" class="block font-bold mb-1">Description <span class="font-normal text-stone-500">(optional)</span></label>
                <textarea id="description" rows="3" wire:model="description" class="mc-input"></textarea>
                <x-input-error :messages="$errors->get('description')" class="mt-1" />
            </div>

            <div>
                <label for="mcVersion" class="block font-bold mb-1">Minecraft version</label>
                <input id="mcVersion" type="text" wire:model="mcVersion" class="mc-input">
                <x-input-error :messages="$errors->get('mcVersion')" class="mt-1" />
            </div>

            <div>
                <span class="block font-bold mb-1">Picture</span>
                <div class="flex items-center gap-4">
                    @if ($coverImage)
                        <img src="{{ $coverImage->temporaryUrl() }}" alt="" class="w-20 h-20 object-cover mc-pixel">
                    @elseif ($modpack->cover_image && ! $removeCover)
                        <img src="{{ Storage::disk('public')->url($modpack->cover_image) }}" alt="" class="w-20 h-20 object-cover mc-pixel">
                    @else
                        <div class="w-20 h-20 mc-slot flex items-center justify-center text-3xl">📦</div>
                    @endif
                    <div class="space-y-2">
                        <label class="mc-btn mc-btn-blue mc-btn-sm">
                            🖼️ Choose picture
                            <input type="file" wire:model="coverImage" accept="image/*" class="hidden">
                        </label>
                        @if ($modpack->cover_image && ! $coverImage)
                            <label class="flex items-center gap-2 text-sm font-bold cursor-pointer"><input type="checkbox" wire:model.live="removeCover" class="mc-checkbox"> Remove picture</label>
                        @endif
                    </div>
                </div>
                <x-input-error :messages="$errors->get('coverImage')" class="mt-1" />
            </div>

            <p class="mc-hint">Players connect with the code <code class="font-mono bg-stone-200 px-1 border border-stone-400">{{ $modpack->slug }}</code>. It never changes.</p>

            <button type="submit" class="mc-btn mc-btn-green w-full text-lg" wire:loading.attr="disabled">💾 Save</button>
        </form>

        <div class="mc-panel" data-testid="ftp-moved">
            <h2 class="mc-title text-xl mb-2">📡 SFTP uploads</h2>
            <p class="mc-hint">
                SFTP access now lives in the
                <a href="{{ route('modpacks.edit', $modpack->slug) }}" class="mc-link">file editor →</a>
            </p>
        </div>

        <div class="mc-panel mc-panel-danger" data-testid="danger-zone">
            <h2 class="mc-title text-xl text-red-700 mb-2">Danger zone</h2>
            <p class="mb-4">Deleting removes this modpack and all its versions. You can't undo it.</p>

            <button type="button" x-show="!confirmDelete" x-on:click="confirmDelete = true" class="mc-btn mc-btn-red" data-testid="delete-start">🗑️ Delete modpack</button>

            <div x-show="confirmDelete" x-cloak class="space-y-3">
                <p class="font-bold text-lg">Are you sure you want to delete "{{ $modpack->name }}"?</p>
                <div class="flex flex-wrap gap-3">
                    <button type="button" wire:click="delete" class="mc-btn mc-btn-red" data-testid="delete-confirm">Yes, delete it</button>
                    <button type="button" x-on:click="confirmDelete = false" class="mc-btn mc-btn-stone">No, keep it</button>
                </div>
            </div>
        </div>
    </div>
</div>
