<?php

use App\Services\ChunkedUploadStore;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->originalStoragePath = storage_path();
    $this->storageDir = sys_get_temp_dir().'/mineme-prune-test-'.uniqid();
    File::ensureDirectoryExists($this->storageDir);
    app()->useStoragePath($this->storageDir);
});

afterEach(function () {
    app()->useStoragePath($this->originalStoragePath);
    File::deleteDirectory($this->storageDir);
});

it('removes stale chunked and assembled uploads but keeps fresh ones', function () {
    $store = app(ChunkedUploadStore::class);

    $staleChunks = $store->start(1, 'mods/stale.jar', 3, 1);
    $staleDone = $store->start(1, 'mods/stale-done.jar', 3, 1);
    $store->putChunk(1, $staleDone, 0, 'abc');
    $staleToken = $store->complete(1, $staleDone)['token'];

    $twoDaysAgo = now()->subDays(2)->getTimestamp();
    touch(storage_path('app/mineme-chunks/'.$staleChunks), $twoDaysAgo);
    touch(storage_path('app/mineme-staging/uploads/'.$staleToken), $twoDaysAgo);
    touch(storage_path('app/mineme-staging/uploads/'.$staleToken.'.json'), $twoDaysAgo);

    $freshChunks = $store->start(1, 'mods/fresh.jar', 3, 1);
    $freshDone = $store->start(1, 'mods/fresh-done.jar', 3, 1);
    $store->putChunk(1, $freshDone, 0, 'xyz');
    $freshToken = $store->complete(1, $freshDone)['token'];

    $this->artisan('app:prune-chunked-uploads')
        ->expectsOutput('Removed 3 stale upload(s).')
        ->assertSuccessful();

    expect(File::isDirectory(storage_path('app/mineme-chunks/'.$staleChunks)))->toBeFalse()
        ->and($store->find(1, $staleToken))->toBeNull()
        ->and(File::isDirectory(storage_path('app/mineme-chunks/'.$freshChunks)))->toBeTrue()
        ->and($store->find(1, $freshToken))->not->toBeNull();
});

it('honours a custom age threshold', function () {
    $store = app(ChunkedUploadStore::class);
    $uploadId = $store->start(1, 'mods/a.jar', 3, 1);
    touch(storage_path('app/mineme-chunks/'.$uploadId), now()->subHours(3)->getTimestamp());

    $this->artisan('app:prune-chunked-uploads', ['--hours' => 4])->assertSuccessful();
    expect(File::isDirectory(storage_path('app/mineme-chunks/'.$uploadId)))->toBeTrue();

    $this->artisan('app:prune-chunked-uploads', ['--hours' => 2])->assertSuccessful();
    expect(File::isDirectory(storage_path('app/mineme-chunks/'.$uploadId)))->toBeFalse();
});
