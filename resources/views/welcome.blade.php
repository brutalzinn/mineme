<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ config('app.name', 'MineMe') }} — your modpack, always in sync</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600|silkscreen:400,700&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="antialiased font-sans text-stone-900">
        <div class="min-h-screen mc-bg flex flex-col">
            <header class="border-b-4 border-black bg-stone-800 text-white">
                <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
                    <a href="/" class="flex items-center gap-3" aria-label="MineMe home">
                        <x-application-logo class="h-10 w-10" />
                        <span class="mc-title text-xl mc-shadow-text-sm">MineMe</span>
                    </a>

                    <livewire:welcome.navigation />
                </div>
            </header>

            <main class="flex-1">
                <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-10 space-y-8">
                    {{-- Hero --}}
                    <section class="mc-panel">
                        <p class="mc-badge mc-badge-green mb-4">Forge 1.20.1</p>
                        <h1 class="mc-title text-3xl sm:text-4xl md:text-5xl mb-4">Your modpack,<br>always in sync.</h1>
                        <p class="text-lg text-stone-700 max-w-2xl mb-6">
                            MineMe keeps every player on the same mods, configs and resource packs. The mod checks the
                            modpack on launch, downloads what changed and then starts Minecraft — no "which version are
                            we on?" messages in the group chat.
                        </p>

                        <div class="flex flex-wrap items-center gap-3">
                            @auth
                                <a href="{{ route('dashboard') }}" wire:navigate class="mc-btn mc-btn-green">🧱 My modpacks</a>
                                <a href="{{ route('modpacks.create') }}" wire:navigate class="mc-btn mc-btn-blue">➕ New modpack</a>
                            @else
                                @if (config('auth.registration_enabled'))
                                    <a href="{{ route('register') }}" wire:navigate class="mc-btn mc-btn-green">Create an account</a>
                                @endif
                                <a href="{{ route('login') }}" wire:navigate class="mc-btn mc-btn-stone">Log in</a>
                            @endauth
                        </div>
                    </section>

                    {{-- Player steps --}}
                    <section aria-labelledby="player-steps">
                        <h2 id="player-steps" class="mc-title text-2xl text-white mc-shadow-text mb-4">Playing with friends</h2>

                        <div class="grid gap-6 sm:grid-cols-3">
                            <div class="mc-panel-flat">
                                <div class="mc-slot w-12 h-12 flex items-center justify-center text-2xl mb-3">1️⃣</div>
                                <h3 class="mc-title-sm mb-1">Install Forge or Fabric</h3>
                                <p class="text-sm text-stone-700">Use the Forge or Fabric 1.20.1 installer for your launcher.</p>
                            </div>

                            <div class="mc-panel-flat">
                                <div class="mc-slot w-12 h-12 flex items-center justify-center text-2xl mb-3">2️⃣</div>
                                <h3 class="mc-title-sm mb-1">Drop the jar in mods/</h3>
                                <p class="text-sm text-stone-700">Put the <a href="#download" class="underline">MineMe jar</a> in the game's <code class="font-mono">mods</code> folder.</p>
                            </div>

                            <div class="mc-panel-flat">
                                <div class="mc-slot w-12 h-12 flex items-center justify-center text-2xl mb-3">3️⃣</div>
                                <h3 class="mc-title-sm mb-1">Play</h3>
                                <p class="text-sm text-stone-700">The pack syncs on launch. A restart prompt appears when files changed.</p>
                            </div>
                        </div>
                    </section>

                    {{-- Mod downloads --}}
                    @php($releases = 'https://github.com/'.config('services.mod_releases.repository').'/releases')
                    <section id="download" class="mc-panel" aria-labelledby="download-title">
                        <h2 id="download-title" class="mc-title text-2xl mb-2">Download the mod</h2>
                        <p class="mb-4 text-stone-700">Pick the jar for your loader and Minecraft version and drop it in your <code class="font-mono">mods</code> folder.</p>
                        <div class="flex flex-wrap items-center gap-3">
                            <a href="{{ $releases }}/latest/download/mineme-forge-1.20.1.jar" class="mc-btn mc-btn-green">⬇️ Forge 1.20.1</a>
                            <a href="{{ $releases }}/latest/download/mineme-fabric-1.20.1.jar" class="mc-btn mc-btn-blue">⬇️ Fabric 1.20.1</a>
                            <a href="{{ $releases }}/latest/download/mineme-fabric-1.16.jar" class="mc-btn mc-btn-blue">⬇️ Fabric 1.16.5</a>
                            <a href="{{ $releases }}/latest/download/mineme-fabric-1.17.jar" class="mc-btn mc-btn-blue">⬇️ Fabric 1.17.1</a>
                            <a href="{{ $releases }}/latest/download/mineme-fabric-1.18.jar" class="mc-btn mc-btn-blue">⬇️ Fabric 1.18.2</a>
                            <a href="{{ $releases }}/latest/download/mineme-fabric-1.19.jar" class="mc-btn mc-btn-blue">⬇️ Fabric 1.19.2</a>
                            <a href="{{ $releases }}/latest/download/mineme-fabric-1.21.jar" class="mc-btn mc-btn-blue">⬇️ Fabric 1.21.x</a>
                            <a href="{{ $releases }}/latest/download/mineme-forge-1.12.jar" class="mc-btn mc-btn-blue">⬇️ Forge 1.12.2</a>
                            <a href="{{ $releases }}/latest/download/mineme-forge-1.16.jar" class="mc-btn mc-btn-blue">⬇️ Forge 1.16.5</a>
                            <a href="{{ $releases }}/latest/download/mineme-forge-1.18.jar" class="mc-btn mc-btn-blue">⬇️ Forge 1.18.2</a>
                            <a href="{{ $releases }}/latest/download/mineme-forge-1.19.jar" class="mc-btn mc-btn-blue">⬇️ Forge 1.19.2</a>
                            <a href="{{ $releases }}/latest/download/mineme-forge-1.21.jar" class="mc-btn mc-btn-blue">⬇️ Forge 1.21.x</a>
                            <a href="{{ $releases }}/latest/download/mineme-neoforge-1.20.jar" class="mc-btn mc-btn-blue">⬇️ NeoForge 1.20.5–1.20.6</a>
                            <a href="{{ $releases }}/latest/download/mineme-neoforge-1.21.jar" class="mc-btn mc-btn-blue">⬇️ NeoForge 1.21.x</a>
                            <a href="{{ $releases }}" class="text-sm underline text-stone-700">All releases</a>
                        </div>
                    </section>

                    {{-- Creator section --}}
                    <section class="mc-panel-dark">
                        <h2 class="mc-title text-2xl mb-2">Made a modpack?</h2>
                        <p class="mb-4 text-stone-300">
                            Publish it here once. Every player gets the same files, and every change becomes a version
                            you can roll back to.
                        </p>
                        <a href="{{ route('dashboard') }}" wire:navigate class="mc-btn mc-btn-green">Go to my modpacks</a>
                    </section>
                </div>
            </main>

            <footer class="border-t-4 border-black bg-stone-800 text-stone-300 mt-8">
                <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-5 flex flex-wrap items-center justify-between gap-2 text-sm">
                    <p class="font-bold">MineMe · Forge 1.20.1</p>
                    <p class="text-stone-400">Sync on every launch.</p>
                </div>
            </footer>
        </div>
    </body>
</html>
