@props(['active'])

@php
$classes = ($active ?? false)
            ? 'inline-flex items-center px-3 py-2 text-sm font-bold text-white border-b-4 border-yellow-400 bg-black/25 focus:outline-none'
            : 'inline-flex items-center px-3 py-2 text-sm font-bold text-stone-100 border-b-4 border-transparent hover:bg-black/20 hover:border-stone-400 focus:outline-none';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
