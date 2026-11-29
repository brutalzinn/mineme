<x-app-layout>
    <div class="py-10">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ route('dashboard') }}" wire:navigate class="mc-btn mc-btn-stone mc-btn-sm">⬅ Back</a>
                <h1 class="mc-title text-3xl text-white flex-1 mc-shadow-text">{{ $modpack->name }}</h1>
                <a href="{{ route('modpacks.edit', $modpack->slug) }}" wire:navigate class="mc-btn mc-btn-green" data-testid="edit-modpack-link">📁 Change files</a>
                <a href="{{ route('modpacks.settings', $modpack->slug) }}" wire:navigate class="mc-btn mc-btn-stone">⚙️ Edit</a>
            </div>

            <x-flash />

            <div class="mc-panel">
                @if ($modpack->description)
                    <p class="text-lg mb-4">{{ $modpack->description }}</p>
                @endif
                <dl class="grid grid-cols-2 sm:grid-cols-3 gap-4">
                    <div><dt class="text-stone-500 text-sm">Player code</dt><dd class="font-mono font-bold">{{ $modpack->slug }}</dd></div>
                    <div><dt class="text-stone-500 text-sm">Minecraft</dt><dd class="font-bold">{{ $modpack->mc_version }} · {{ ucfirst($modpack->loader_type) }}</dd></div>
                    <div><dt class="text-stone-500 text-sm">Current version</dt><dd class="font-mono">{{ $modpack->head_commit_id ?? 'none yet' }}</dd></div>
                </dl>
            </div>

            <div class="mc-panel" x-data="{ copied: false }">
                <h2 class="mc-title text-xl mb-2">Share with players</h2>
                <p class="text-sm text-stone-600 mb-3">Players install the MineMe mod, start Minecraft, paste this pack link when the game asks for it, and click Save. No config files to edit.</p>
                <div class="flex gap-2">
                    <input type="text" readonly value="{{ route('modpacks.show', $modpack->slug) }}" class="mc-input flex-1 font-mono text-sm" data-testid="pack-link" x-on:focus="$el.select()">
                    <button type="button" class="mc-btn mc-btn-green mc-btn-sm" x-on:click="navigator.clipboard?.writeText(@js(route('modpacks.show', $modpack->slug))); copied = true; setTimeout(() => copied = false, 2000)" x-text="copied ? 'Copied!' : 'Copy link'">Copy link</button>
                </div>
            </div>

            <div class="mc-panel">
                <h2 class="mc-title text-xl mb-3">Files ({{ count($files) }})</h2>
                @if (count($files) === 0)
                    <div class="mc-empty">
                        <p class="text-3xl">📂</p>
                        <p class="mc-empty-title">No files yet.</p>
                        <p class="text-sm">Press "Change files" to add some.</p>
                    </div>
                @else
                    <ul class="divide-y-2 divide-stone-300">
                        @foreach ($files as $file)
                            <li class="py-2 flex justify-between gap-4">
                                <span class="font-mono break-all">{{ $file->file_path }}</span>
                                <span class="text-stone-500 whitespace-nowrap">{{ $file->blob ? Number::fileSize($file->blob->size_bytes) : '?' }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <div class="mc-panel">
                <h2 class="mc-title text-xl mb-3">History</h2>
                @forelse ($commits as $commit)
                    <div class="py-2 border-b-2 border-stone-300 last:border-0" data-testid="commit-row">
                        <div class="flex justify-between gap-4">
                            <span class="font-bold">{{ $commit->message ?: 'Update' }}</span>
                            <span class="text-sm text-stone-500 whitespace-nowrap">{{ $commit->created_at?->min(now())->diffForHumans() }}</span>
                        </div>
                        <div class="text-sm text-stone-600">
                            <span class="font-mono">{{ $commit->id }}</span>
                            · ➕ {{ $commit->added_count }} added · ✏️ {{ $commit->modified_count }} changed
                            @if ($commit->id === $modpack->head_commit_id)
                                · <span class="mc-badge mc-badge-green">current</span>
                            @elseif ($modpack->user_id === auth()->id())
                                <form method="POST" action="{{ route('modpacks.rollback', ['slug' => $modpack->slug, 'commit' => $commit->id]) }}" class="inline"
                                      onsubmit="return confirm('Roll the pack back to {{ $commit->id }}? Players will sync to this version on next launch. History is kept.')">
                                    @csrf
                                    <button type="submit" class="ml-2 mc-link" data-testid="rollback-{{ $commit->id }}">⏪ Roll back to this</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="mc-empty">
                        <p class="text-3xl">🕒</p>
                        <p class="mc-empty-title">No versions yet.</p>
                        <p class="text-sm">Your first publish will show up here.</p>
                    </div>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
