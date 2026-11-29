<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ?? config('app.name', 'MineMe') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600|silkscreen:400,700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased text-stone-900">
        <div class="min-h-screen mc-bg flex flex-col">
            <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 mc-btn mc-btn-sm mc-btn-amber">
                Skip to content
            </a>

            <livewire:layout.navigation />

            <main id="main-content" class="flex-1">
                {{ $slot }}
            </main>

            <footer class="mt-10 border-t-4 border-black bg-stone-800 text-stone-300">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 flex flex-wrap items-center justify-between gap-2 text-sm">
                    <p class="font-bold">{{ config('app.name', 'MineMe') }} · Forge 1.20.1</p>
                    <p class="text-stone-400">Your modpack syncs on every launch.</p>
                </div>
            </footer>
        </div>
    </body>
</html>
