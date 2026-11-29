<?php

use App\Livewire\Actions\Logout;
use Livewire\Volt\Component;

new class extends Component
{
    /**
     * Log the current user out of the application.
     */
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }
}; ?>

{{-- Hotbar-style primary navigation. --}}
<nav x-data="{ open: false }" data-testid="mc-nav" class="sticky top-0 z-40 bg-stone-800 border-b-4 border-black shadow-[0_6px_0_rgba(0,0,0,0.35)]">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex h-16 items-center justify-between gap-4">
            <div class="flex items-center gap-2">
                {{-- Brand --}}
                <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center gap-3 shrink-0" aria-label="{{ config('app.name', 'MineMe') }} home">
                    <x-application-logo class="block h-10 w-10" />
                    <span class="mc-title text-xl text-white mc-shadow-text-sm hidden sm:inline">{{ config('app.name', 'MineMe') }}</span>
                </a>

                {{-- Navigation slots --}}
                <div class="hidden sm:flex sm:items-center sm:gap-1 sm:ms-6">
                    <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')" wire:navigate>
                        🧱 My Modpacks
                    </x-nav-link>
                    <x-nav-link href="/#download" :active="false">
                        ⬇️ Get the mod
                    </x-nav-link>
                    @can('users.manage')
                        <x-nav-link :href="route('admin.users.index')" :active="request()->routeIs('admin.*')" wire:navigate>
                            🛡️ Admin
                        </x-nav-link>
                    @endcan
                </div>
            </div>

            {{-- Settings dropdown --}}
            <div class="hidden sm:flex sm:items-center">
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="mc-btn mc-btn-stone mc-btn-sm">
                            <div x-data="{{ json_encode(['name' => auth()->user()->name]) }}" x-text="name" x-on:profile-updated.window="name = $event.detail.name"></div>
                            <span aria-hidden="true">▾</span>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        <x-dropdown-link :href="route('profile')" wire:navigate>
                            👤 Profile
                        </x-dropdown-link>

                        <button wire:click="logout" class="w-full text-start">
                            <x-dropdown-link>
                                🚪 Log Out
                            </x-dropdown-link>
                        </button>
                    </x-slot>
                </x-dropdown>
            </div>

            {{-- Hamburger --}}
            <div class="-me-2 flex items-center sm:hidden">
                <button @click="open = ! open" class="mc-btn mc-btn-stone mc-btn-icon" :aria-expanded="open" aria-label="Toggle navigation">
                    <svg x-show="! open" class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                    <svg x-show="open" x-cloak class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    {{-- Mobile menu --}}
    <div x-show="open" x-cloak class="sm:hidden border-t-4 border-black bg-stone-900">
        <div class="pt-2 pb-3 space-y-1">
            <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')" wire:navigate>
                🧱 My Modpacks
            </x-responsive-nav-link>
            <x-responsive-nav-link href="/#download" :active="false">
                ⬇️ Get the mod
            </x-responsive-nav-link>
            @can('users.manage')
                <x-responsive-nav-link :href="route('admin.users.index')" :active="request()->routeIs('admin.*')" wire:navigate>
                    🛡️ Admin
                </x-responsive-nav-link>
            @endcan
        </div>

        <div class="pt-4 pb-3 border-t-4 border-black">
            <div class="px-4 pb-2">
                <div class="font-bold text-base text-white" x-data="{{ json_encode(['name' => auth()->user()->name]) }}" x-text="name" x-on:profile-updated.window="name = $event.detail.name"></div>
                <div class="text-sm text-stone-400">{{ auth()->user()->email }}</div>
            </div>

            <div class="space-y-1">
                <x-responsive-nav-link :href="route('profile')" wire:navigate>
                    👤 Profile
                </x-responsive-nav-link>

                <button wire:click="logout" class="w-full text-start">
                    <x-responsive-nav-link>
                        🚪 Log Out
                    </x-responsive-nav-link>
                </button>
            </div>
        </div>
    </div>
</nav>
