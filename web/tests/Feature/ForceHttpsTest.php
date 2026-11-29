<?php

use App\Providers\AppServiceProvider;

it('generates https urls when FORCE_HTTPS is enabled', function () {
    config(['app.force_https' => true]);
    (new AppServiceProvider(app()))->boot();

    expect(url('/login'))->toStartWith('https://');
});

it('keeps the request scheme when FORCE_HTTPS is disabled', function () {
    config(['app.force_https' => false]);
    (new AppServiceProvider(app()))->boot();

    expect(url('/login'))->toStartWith('http://');
});
