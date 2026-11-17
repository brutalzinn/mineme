<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'MineMe') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600|silkscreen:400,700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-stone-900 antialiased">
        <div class="min-h-screen mc-bg flex flex-col sm:justify-center items-center pt-8 pb-10 sm:pt-0 px-4">
            <a href="/" wire:navigate class="flex items-center gap-3 mb-6" aria-label="{{ config('app.name', 'MineMe') }} home">
                <x-application-logo class="h-14 w-14" />
                <span class="mc-title text-3xl text-white mc-shadow-text">{{ config('app.name', 'MineMe') }}</span>
            </a>

            <div class="w-full sm:max-w-md mc-panel" data-testid="guest-card">
                {{ $slot }}
            </div>

            <a href="/" wire:navigate class="mt-6 text-sm font-bold text-white underline mc-shadow-text-sm hover:text-yellow-200">
                ⬅ Back to the home page
            </a>
        </div>
    </body>
</html>
