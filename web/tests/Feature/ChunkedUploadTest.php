<?php

use App\Models\User;
use App\Services\ChunkedUploadStore;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->storageRoot = sys_get_temp_dir().'/mineme-chunk-test-'.uniqid();
    app()->useStoragePath($this->storageRoot);
    $this->user = User::factory()->create();
});

afterEach(function () {
    File::deleteDirectory($this->storageRoot);
});

function startUpload(string $path, int $size, int $chunkCount): string
{
    return test()->actingAs(test()->user)
        ->postJson(route('uploads.start'), ['path' => $path, 'size' => $size, 'chunk_count' => $chunkCount])
        ->assertCreated()
        ->json('upload_id');
}

function putChunk(string $uploadId, int $index, string $body, ?string $sha1 = null)
{
    return test()->call('PUT', route('uploads.chunk', [$uploadId, $index]), [], [], [], [
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/octet-stream',
        'HTTP_X_CHUNK_SHA1' => $sha1 ?? sha1($body),
    ], $body);
}

it('assembles chunks sent out of order into the original file', function () {
    $chunkSize = ChunkedUploadStore::CHUNK_SIZE;
    $content = str_repeat('a', $chunkSize).str_repeat('b', $chunkSize).'tail';
    $uploadId = startUpload('mods/big.jar', strlen($content), 3);

    putChunk($uploadId, 2, 'tail')->assertOk();
    putChunk($uploadId, 0, substr($content, 0, $chunkSize))->assertOk();
    putChunk($uploadId, 1, substr($content, $chunkSize, $chunkSize))->assertOk();

    $result = $this->postJson(route('uploads.complete', $uploadId))
        ->assertOk()
        ->assertJson(['path' => 'mods/big.jar', 'hash' => sha1($content), 'size' => strlen($content)])
        ->json();

    $upload = app(ChunkedUploadStore::class)->find($this->user->id, $result['token']);
    expect(sha1_file($upload['absolutePath']))->toBe(sha1($content));
});

it('rejects a chunk whose SHA1 does not match', function () {
    $uploadId = startUpload('mods/a.jar', 5, 1);

    putChunk($uploadId, 0, 'hello', sha1('other'))->assertStatus(422);
});

it('rejects completion when the file hash or size does not match', function () {
    $uploadId = startUpload('mods/a.jar', 5, 1);
    putChunk($uploadId, 0, 'hello')->assertOk();
    $this->postJson(route('uploads.complete', $uploadId), ['sha1' => sha1('other')])->assertStatus(422);

    $uploadId = startUpload('mods/b.jar', 10, 1);
    putChunk($uploadId, 0, 'hello')->assertOk();
    $this->postJson(route('uploads.complete', $uploadId))->assertStatus(422);
});

it('rejects completion while chunks are missing', function () {
    $uploadId = startUpload('mods/a.jar', ChunkedUploadStore::CHUNK_SIZE + 1, 2);
    putChunk($uploadId, 1, 'x')->assertOk();

    $this->postJson(route('uploads.complete', $uploadId))->assertStatus(422);
});

it('rejects target paths that escape the pack', function (string $path) {
    $this->actingAs($this->user)
        ->postJson(route('uploads.start'), ['path' => $path, 'size' => 1, 'chunk_count' => 1])
        ->assertStatus(422);
})->with(['../escape.jar', 'mods/../../x', '/etc/passwd', 'C:/x.jar', 'mods\\x.jar']);

it('does not let another user touch an upload', function () {
    $uploadId = startUpload('mods/a.jar', 5, 1);

    $this->actingAs(User::factory()->create());
    putChunk($uploadId, 0, 'hello')->assertNotFound();
    $this->postJson(route('uploads.complete', $uploadId))->assertNotFound();
});

it('requires authentication', function () {
    $this->postJson(route('uploads.start'), ['path' => 'a', 'size' => 1, 'chunk_count' => 1])->assertUnauthorized();
});
