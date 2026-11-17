<div>
    @if (session('status'))
        <div class="mc-panel mb-6 !bg-green-100 text-green-900 font-bold" data-testid="status">{{ session('status') }}</div>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
        <h1 class="mc-title text-3xl text-white" style="text-shadow:3px 3px 0 #000">My Modpacks</h1>
        <a href="{{ route('modpacks.create') }}" wire:navigate class="mc-btn mc-btn-green text-lg">➕ New Modpack</a>
    </div>

    @if ($modpacks->isEmpty() && $search === '')
        <div class="mc-panel text-center">
            <p class="text-2xl mb-2">📦</p>
            <p class="text-lg font-bold mb-4">You have no modpacks yet.</p>
            <a href="{{ route('modpacks.create') }}" wire:navigate class="mc-btn mc-btn-green">Make my first modpack</a>
        </div>
    @else
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="🔍 Find a modpack..." class="mc-input mb-6">

        @if ($modpacks->isEmpty())
            <div class="mc-panel text-center font-bold">No modpack called "{{ $search }}".</div>
        @endif

        <div class="grid gap-6 sm:grid-cols-2">
            @foreach ($modpacks as $modpack)
                <div class="mc-panel flex flex-col" wire:key="pack-{{ $modpack->id }}" data-testid="modpack-card">
                    <div class="flex gap-4 items-start mb-4">
                        @if ($modpack->cover_image)
                            <img src="{{ Storage::disk('public')->url($modpack->cover_image) }}" alt="" class="w-16 h-16 object-cover border-4 border-stone-800" style="image-rendering:pixelated">
                        @else
                            <div class="w-16 h-16 border-4 border-stone-800 bg-amber-700 flex items-center justify-center text-3xl">📦</div>
                        @endif
                        <div class="min-w-0">
                            <h2 class="mc-title text-xl truncate">{{ $modpack->name }}</h2>
                            <p class="text-sm text-stone-600">Minecraft {{ $modpack->mc_version }} · {{ ucfirst($modpack->loader_type) }}</p>
                            <p class="text-sm text-stone-600">{{ $modpack->commits_count }} {{ Str::plural('version', $modpack->commits_count) }}</p>
                        </div>
                    </div>
                    <div class="mt-auto grid grid-cols-3 gap-2">
                        <a href="{{ route('modpacks.show', $modpack->slug) }}" wire:navigate class="mc-btn mc-btn-blue !px-2 !text-sm">👀 Open</a>
                        <a href="{{ route('modpacks.edit', $modpack->slug) }}" wire:navigate class="mc-btn mc-btn-green !px-2 !text-sm">📁 Files</a>
                        <a href="{{ route('modpacks.settings', $modpack->slug) }}" wire:navigate class="mc-btn mc-btn-stone !px-2 !text-sm">⚙️ Edit</a>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
