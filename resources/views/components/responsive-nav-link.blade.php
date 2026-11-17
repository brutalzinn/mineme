@props(['active'])

@php
$classes = ($active ?? false)
            ? 'block w-full border-l-4 border-yellow-400 bg-black/25 px-4 py-2 text-start text-base font-bold text-white focus:outline-none'
            : 'block w-full border-l-4 border-transparent px-4 py-2 text-start text-base font-bold text-stone-100 hover:bg-black/20 hover:border-stone-400 focus:outline-none';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
