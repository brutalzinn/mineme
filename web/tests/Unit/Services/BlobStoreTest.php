<?php

use App\Models\FileBlob;
use App\Services\BlobStore;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');

    $this->store = new BlobStore;
    $this->tmpDir = sys_get_temp_dir().'/mineme-blob-store-test-'.uniqid();
    File::ensureDirectoryExists($this->tmpDir);
});

afterEach(function () {
    File::deleteDirectory($this->tmpDir);
});

function stageBlobFile(string $dir, string $name, string $content): string
{
    $path = $dir.'/'.$name;
    File::put($path, $content);

    return $path;
}

it('stores a file under a path sharded by its sha1', function () {
    $hash = sha1('hello blob');

    $blob = $this->store->store(stageBlobFile($this->tmpDir, 'a.txt', 'hello blob'));

    $expectedPath = 'blobs/'.substr($hash, 0, 2).'/'.substr($hash, 2, 4).'/'.$hash;
    expect($blob->hash)->toBe($hash)
        ->and($blob->size_bytes)->toBe(10)
        ->and($blob->storage_path)->toBe($expectedPath);
    expect(Storage::disk('public')->get($expectedPath))->toBe('hello blob');
});

it('stores identical content only once', function () {
    $first = $this->store->store(stageBlobFile($this->tmpDir, 'a.txt', 'same bytes'));
    $second = $this->store->store(stageBlobFile($this->tmpDir, 'b.jar', 'same bytes'));

    expect($second->hash)->toBe($first->hash)
        ->and(FileBlob::count())->toBe(1)
        ->and(Storage::disk('public')->allFiles())->toHaveCount(1);
});

it('reuses the row another process inserted while it was storing', function () {
    $hash = sha1('raced');
    $path = stageBlobFile($this->tmpDir, 'r.txt', 'raced');

    // Simulate the race: the row appears after store()'s initial lookup.
    FileBlob::creating(function (FileBlob $blob) use ($hash) {
        if ($blob->hash === $hash && FileBlob::find($hash) === null) {
            FileBlob::withoutEvents(fn () => FileBlob::create([
                'hash' => $hash,
                'size_bytes' => 5,
                'mime_type' => 'text/plain',
                'storage_path' => 'blobs/winner',
            ]));
        }
    });

    $blob = $this->store->store($path);

    expect($blob->storage_path)->toBe('blobs/winner')
        ->and(FileBlob::count())->toBe(1);
});
