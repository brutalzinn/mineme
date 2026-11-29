<button {{ $attributes->merge(['type' => 'submit', 'class' => 'mc-btn mc-btn-red']) }}>
    {{ $slot }}
</button>
