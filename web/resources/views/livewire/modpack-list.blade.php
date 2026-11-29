<div>
    <x-flash class="mb-6" />

    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
        <h1 class="mc-title text-3xl text-white mc-shadow-text">My Modpacks</h1>
        @can('create', App\Models\Modpack::class)
            <a href="{{ route('modpacks.create') }}" wire:navigate class="mc-btn mc-btn-green text-lg">➕ New Modpack</a>
        @endcan
    </div>

    @if ($modpacks->isEmpty() && $search === '')
        <div class="mc-panel text-center">
            <div class="mc-empty">
                <p class="text-4xl">📦</p>
                <p class="mc-empty-title">You have no modpacks yet.</p>
                <p class="mb-4">Create one, drop your files in, and your friends stay in sync.</p>
                @can('create', App\Models\Modpack::class)
                    <a href="{{ route('modpacks.create') }}" wire:navigate class="mc-btn mc-btn-green">Make my first modpack</a>
                @endcan
            </div>
        </div>
    @else
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="🔍 Find a modpack..." class="mc-input mb-6">

        @if ($modpacks->isEmpty())
            <div class="mc-panel">
                <div class="mc-empty">
                    <p class="text-3xl">🔍</p>
                    <p class="mc-empty-title">No modpack called "{{ $search }}".</p>
                </div>
            </div>
        @endif

        <div class="grid gap-6 sm:grid-cols-2">
            @foreach ($modpacks as $modpack)
                <div class="mc-panel flex flex-col" wire:key="pack-{{ $modpack->id }}" data-testid="modpack-card">
                    <div class="flex gap-4 items-start mb-4">
                        @if ($modpack->cover_image)
                            <img src="{{ Storage::disk('public')->url($modpack->cover_image) }}" alt="" class="w-16 h-16 object-cover mc-pixel">
                        @else
                            <div class="w-16 h-16 mc-slot flex items-center justify-center text-3xl">📦</div>
                        @endif
                        <div class="min-w-0">
                            <h2 class="mc-title text-xl truncate">{{ $modpack->name }}</h2>
                            <p class="text-sm text-stone-600">Minecraft {{ $modpack->mc_version }} · {{ ucfirst($modpack->loader_type) }}</p>
                            <p class="text-sm text-stone-600">{{ $modpack->commits_count }} {{ Str::plural('version', $modpack->commits_count) }}</p>
                        </div>
                    </div>
                    <div class="mt-auto grid grid-cols-1 sm:grid-cols-3 gap-2">
                        <a href="{{ route('modpacks.show', $modpack->slug) }}" wire:navigate class="mc-btn mc-btn-blue mc-btn-sm">👀 Open</a>
                        @can('update', $modpack)
                            <a href="{{ route('modpacks.edit', $modpack->slug) }}" wire:navigate class="mc-btn mc-btn-green mc-btn-sm">📁 Files</a>
                            <a href="{{ route('modpacks.settings', $modpack->slug) }}" wire:navigate class="mc-btn mc-btn-stone mc-btn-sm">⚙️ Edit</a>
                        @endcan
                    </div>
                    <button type="button" class="mc-btn mc-btn-stone mc-btn-sm mt-2" x-data="{ copied: false }" data-testid="copy-pack-link"
                            x-on:click="navigator.clipboard?.writeText(@js(route('modpacks.show', $modpack->slug))); copied = true; setTimeout(() => copied = false, 2000)"
                            x-text="copied ? '✅ Link copied, send it to your friends' : '🔗 Copy pack link for players'">🔗 Copy pack link for players</button>
                </div>
            @endforeach
        </div>
    @endif
</div>
