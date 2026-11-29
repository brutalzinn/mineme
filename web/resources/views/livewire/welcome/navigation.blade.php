{{-- Guest header links for the landing page. --}}
<nav class="-mx-2 flex items-center gap-2">
    @auth
        <a href="{{ url('/dashboard') }}" class="mc-btn mc-btn-green mc-btn-sm">Dashboard</a>
    @else
        <a href="{{ route('login') }}" class="mc-btn mc-btn-stone mc-btn-sm">Log in</a>

        @if (config('auth.registration_enabled'))
            <a href="{{ route('register') }}" class="mc-btn mc-btn-green mc-btn-sm">Register</a>
        @endif
    @endauth
</nav>
