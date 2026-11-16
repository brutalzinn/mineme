<?php

namespace App\Services;

use App\Models\FileBlob;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Storage;

/**
 * Content-addressable storage for modpack files.
 *
 * Every file is identified by the SHA1 hash of its contents. Files are
 * stored once, sharded two levels deep by the first bytes of their hash, and
 * deduplicated automatically — storing the same bytes twice is a no-op.
 */
class BlobStore
{
    protected const DISK = 'public';

    /**
     * Ingest a local file into content-addressable storage, returning the
     * (possibly already-existing) FileBlob row for its contents.
     */
    public function store(string $localPath): FileBlob
    {
        $hash = hash_file('sha1', $localPath);

        if ($hash === false) {
            throw new \RuntimeException("Unable to hash file at [{$localPath}].");
        }

        $existing = FileBlob::find($hash);

        if ($existing) {
            return $existing;
        }

        $storagePath = $this->shardedPath($hash);
        $mimeType = $this->detectMimeType($localPath);
        $sizeBytes = filesize($localPath) ?: 0;

        $disk = Storage::disk(self::DISK);
        $stream = fopen($localPath, 'r');
        $disk->put($storagePath, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }

        try {
            return FileBlob::create([
                'hash' => $hash,
                'size_bytes' => $sizeBytes,
                'mime_type' => $mimeType,
                'storage_path' => $storagePath,
            ]);
        } catch (QueryException $e) {
            // Race condition: another process inserted the same hash between
            // our lookup and our insert. Re-select instead of failing — the
            // content is identical by definition (same hash), so the row
            // that "won" the race is just as correct as the one we tried to
            // create.
            $winner = FileBlob::find($hash);

            if ($winner) {
                return $winner;
            }

            throw $e;
        }
    }

    protected function shardedPath(string $hash): string
    {
        $shard1 = substr($hash, 0, 2);
        $shard2 = substr($hash, 2, 4);

        return "blobs/{$shard1}/{$shard2}/{$hash}";
    }

    protected function detectMimeType(string $localPath): ?string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);

        if ($finfo === false) {
            return null;
        }

        $mime = finfo_file($finfo, $localPath);
        finfo_close($finfo);

        return $mime !== false ? $mime : null;
    }
}
