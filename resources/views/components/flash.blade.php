@props(['status' => null, 'variant' => 'success'])

@php
    $message = $status ?? session('status');

    $variantClass = match ($variant) {
        'error' => 'mc-alert-error',
        'warning' => 'mc-alert-warning',
        'info' => 'mc-alert-info',
        default => 'mc-alert-success',
    };

    $icon = match ($variant) {
        'error' => '⛔',
        'warning' => '⚠️',
        'info' => 'ℹ️',
        default => '✅',
    };
@endphp

@if ($message)
    <div {{ $attributes->merge(['class' => 'mc-alert '.$variantClass.' mb-6', 'data-testid' => 'flash']) }} role="status">
        <span aria-hidden="true">{{ $icon }}</span>
        <span>{{ $message }}</span>
    </div>
@endif
