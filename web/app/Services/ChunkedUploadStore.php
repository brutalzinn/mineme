<?php

namespace App\Services;

use App\Support\ModpackPath;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Resumable chunked uploads for the modpack file drop zone.
 *
 * Plain filesystem, no DB table and no extra service:
 * - in-progress uploads live in storage/app/mineme-chunks/{uploadId}/
 *   (meta.json + one "chunk-{index}" file per chunk; re-sending a chunk
 *   overwrites it, so a client can resume or retry any chunk);
 * - completed uploads are assembled into
 *   storage/app/mineme-staging/uploads/{token} with a {token}.json sidecar,
 *   and Livewire hosts later claim them by token.
 *
 * Every upload belongs to the user who started it; lookups by another user
 * behave as "not found".
 */
class ChunkedUploadStore
{
    public const CHUNK_SIZE = 5 * 1024 * 1024;

    public const MAX_FILE_BYTES = 4 * 1024 * 1024 * 1024;

    /**
     * @throws InvalidArgumentException when the path is unsafe or the size/chunk count is inconsistent
     */
    public function start(int $userId, string $path, int $size, int $chunkCount): string
    {
        $path = ModpackPath::normalize($path);

        if ($size < 0 || $size > self::MAX_FILE_BYTES) {
            throw new InvalidArgumentException('Invalid file size.');
        }

        if ($chunkCount !== max(1, (int) ceil($size / self::CHUNK_SIZE))) {
            throw new InvalidArgumentException('Chunk count does not match the file size.');
        }

        $uploadId = (string) Str::uuid();
        File::ensureDirectoryExists($this->chunkDir($uploadId));
        File::put($this->chunkDir($uploadId).'/meta.json', json_encode([
            'user_id' => $userId,
            'path' => $path,
            'size' => $size,
            'chunk_count' => $chunkCount,
        ]));

        return $uploadId;
    }

    /**
     * @throws InvalidArgumentException when the chunk index, size or SHA1 is wrong
     */
    public function putChunk(int $userId, string $uploadId, int $index, string $body, ?string $sha1 = null): bool
    {
        $meta = $this->pendingMeta($userId, $uploadId);

        if ($meta === null) {
            return false;
        }

        if ($index < 0 || $index >= $meta['chunk_count']) {
            throw new InvalidArgumentException('Chunk index out of range.');
        }

        if (strlen($body) > self::CHUNK_SIZE) {
            throw new InvalidArgumentException('Chunk is too large.');
        }

        if ($sha1 !== null && $sha1 !== '' && ! hash_equals(strtolower($sha1), sha1($body))) {
            throw new InvalidArgumentException('Chunk checksum mismatch.');
        }

        File::put($this->chunkDir($uploadId).'/chunk-'.$index, $body);

        return true;
    }

    /**
     * Assemble the chunks, verify the total size (and the whole-file SHA1
     * when the client sent one) and return the claim token.
     *
     * @return array{token: string, path: string, hash: string, size: int}|null null when the upload is unknown
     *
     * @throws InvalidArgumentException when chunks are missing or the size/hash does not match
     */
    public function complete(int $userId, string $uploadId, ?string $expectedSha1 = null): ?array
    {
        $meta = $this->pendingMeta($userId, $uploadId);

        if ($meta === null) {
            return null;
        }

        $dir = $this->chunkDir($uploadId);

        for ($index = 0; $index < $meta['chunk_count']; $index++) {
            if (! File::exists($dir.'/chunk-'.$index)) {
                throw new InvalidArgumentException("Chunk {$index} is missing.");
            }
        }

        $token = (string) Str::uuid();
        File::ensureDirectoryExists($this->uploadsDir());
        $target = $this->uploadsDir().'/'.$token;

        $out = fopen($target, 'wb');

        for ($index = 0; $index < $meta['chunk_count']; $index++) {
            $in = fopen($dir.'/chunk-'.$index, 'rb');
            stream_copy_to_stream($in, $out);
            fclose($in);
        }

        fclose($out);

        $size = (int) filesize($target);
        $hash = (string) sha1_file($target);

        $sizeMatches = $size === $meta['size'];
        $hashMatches = $expectedSha1 === null || $expectedSha1 === '' || hash_equals(strtolower($expectedSha1), $hash);

        File::deleteDirectory($dir);

        if (! $sizeMatches || ! $hashMatches) {
            File::delete($target);

            throw new InvalidArgumentException($sizeMatches ? 'File checksum mismatch.' : 'File size mismatch.');
        }

        File::put($target.'.json', json_encode([
            'user_id' => $userId,
            'path' => $meta['path'],
            'hash' => $hash,
            'size' => $size,
        ]));

        return ['token' => $token, 'path' => $meta['path'], 'hash' => $hash, 'size' => $size];
    }

    /**
     * Look up a completed upload owned by the user.
     *
     * @return array{path: string, absolutePath: string, hash: string, size: int}|null
     */
    public function find(int $userId, string $token): ?array
    {
        if (! Str::isUuid($token)) {
            return null;
        }

        $target = $this->uploadsDir().'/'.$token;
        $meta = $this->readJson($target.'.json');

        if ($meta === null || $meta['user_id'] !== $userId || ! File::exists($target)) {
            return null;
        }

        return [
            'path' => $meta['path'],
            'absolutePath' => $target,
            'hash' => $meta['hash'],
            'size' => $meta['size'],
        ];
    }

    /**
     * Remove a completed upload once its host has copied it.
     */
    public function forget(string $token): void
    {
        if (Str::isUuid($token)) {
            File::delete([$this->uploadsDir().'/'.$token, $this->uploadsDir().'/'.$token.'.json']);
        }
    }

    /**
     * Delete abandoned chunk dirs and unclaimed uploads.
     *
     * @return int number of entries removed
     */
    public function pruneOlderThan(CarbonInterface $cutoff): int
    {
        $removed = 0;

        foreach (File::directories($this->chunksRoot()) as $dir) {
            if (File::lastModified($dir) < $cutoff->getTimestamp()) {
                File::deleteDirectory($dir);
                $removed++;
            }
        }

        foreach (File::files($this->uploadsDir()) as $file) {
            if ($file->getMTime() < $cutoff->getTimestamp()) {
                File::delete($file->getPathname());
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * @return array{user_id: int, path: string, size: int, chunk_count: int}|null
     */
    protected function pendingMeta(int $userId, string $uploadId): ?array
    {
        if (! Str::isUuid($uploadId)) {
            return null;
        }

        $meta = $this->readJson($this->chunkDir($uploadId).'/meta.json');

        return $meta !== null && $meta['user_id'] === $userId ? $meta : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function readJson(string $file): ?array
    {
        if (! File::exists($file)) {
            return null;
        }

        $data = json_decode((string) File::get($file), true);

        return is_array($data) ? $data : null;
    }

    protected function chunkDir(string $uploadId): string
    {
        return $this->chunksRoot().'/'.$uploadId;
    }

    protected function chunksRoot(): string
    {
        $root = storage_path('app/mineme-chunks');
        File::ensureDirectoryExists($root);

        return $root;
    }

    protected function uploadsDir(): string
    {
        $dir = storage_path('app/mineme-staging/uploads');
        File::ensureDirectoryExists($dir);

        return $dir;
    }
}
