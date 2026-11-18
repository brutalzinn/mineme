<div class="py-10">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
        <x-flash />
        <x-flash :status="session('error')" variant="error" />

        <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
            <h1 class="mc-title text-3xl text-white mc-shadow-text">🛡️ Players</h1>
            <a href="{{ route('admin.users.create') }}" wire:navigate class="mc-btn mc-btn-green text-lg">➕ New Player</a>
        </div>

        <input type="search" wire:model.live.debounce.300ms="search" placeholder="🔍 Find by name or email..." class="mc-input mb-6">

        <div class="mc-panel overflow-x-auto">
            <table class="mc-table w-full" data-testid="users-table">
                <thead>
                    <tr>
                        <th class="text-left">Name</th>
                        <th class="text-left">Email</th>
                        <th class="text-left">Roles</th>
                        <th class="text-left">Packs</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr wire:key="user-{{ $user->id }}">
                            <td class="font-bold">{{ $user->name }}</td>
                            <td class="break-all">{{ $user->email }}</td>
                            <td>
                                @forelse ($user->roles as $role)
                                    <span class="mc-badge {{ $role->name === 'admin' ? 'mc-badge-red' : 'mc-badge-green' }}">{{ $role->name }}</span>
                                @empty
                                    <span class="mc-badge mc-badge-stone">none</span>
                                @endforelse
                            </td>
                            <td>{{ $user->modpacks_count }}</td>
                            <td class="text-right whitespace-nowrap">
                                <a href="{{ route('admin.users.edit', $user) }}" wire:navigate class="mc-btn mc-btn-stone mc-btn-sm">⚙️ Edit</a>
                                @if ($user->id !== auth()->id())
                                    <button type="button" wire:click="delete({{ $user->id }})"
                                        wire:confirm="Delete {{ $user->name }}? Their {{ $user->modpacks_count }} modpack(s) will be deleted too."
                                        class="mc-btn mc-btn-red mc-btn-sm">🗑️</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center py-6">No players found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
