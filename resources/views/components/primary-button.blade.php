<button {{ $attributes->merge(['type' => 'submit', 'class' => 'mc-btn mc-btn-green']) }}>
    {{ $slot }}
</button>
