@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'mc-alert mc-alert-success text-sm']) }} role="status">
        <span aria-hidden="true">✅</span>
        <span>{{ $status }}</span>
    </div>
@endif
