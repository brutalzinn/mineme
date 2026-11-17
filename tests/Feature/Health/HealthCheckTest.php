<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('returns 200 from the /up health endpoint', function () {
    $this->get('/up')->assertOk();
});

it('can reach the database with a real query', function () {
    $result = DB::select('select 1 as ok');

    expect($result[0]->ok)->toBe(1);
});

it('has the database queue infrastructure in place', function () {
    // The database queue driver is configured...
    expect(config('queue.connections.database.driver'))->toBe('database');

    // ...and its backing tables exist after migrations run.
    expect(Schema::hasTable('jobs'))->toBeTrue()
        ->and(Schema::hasTable('failed_jobs'))->toBeTrue();
});

it('does not rely on redis for queues or cache', function () {
    expect(config('queue.default'))->not->toBe('redis')
        ->and(config('cache.default'))->not->toBe('redis');
});
