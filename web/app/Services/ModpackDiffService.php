<?php

namespace App\Services;

use App\Exceptions\UnknownCommitException;
use App\Models\Commit;
use App\Models\CommitFile;
use App\Models\FileBlob;
use App\Models\Modpack;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Resolves the "what has to change on disk" manifest for a client asking
 * "I'm currently at commit X, what do I need to get to HEAD?".
 *
 * This is a thin wrapper around SnapshotDiffer: it's responsible for turning
 * commit hashes into full-tree snapshots (one query per commit — no
 * parent-chain walking needed, since commit_files stores a full snapshot per
 * commit) and then handing those plain arrays to the pure diff algorithm.
 */
class ModpackDiffService
{
    public function __construct(
        protected SnapshotDiffer $differ = new SnapshotDiffer,
    ) {}

    /**
     * @return array{
     *     from_commit: string|null,
     *     to_commit: string|null,
     *     add: array<int, array{path: string, hash: string, size: int, url: string}>,
     *     modify: array<int, array{path: string, hash: string, size: int, url: string}>,
     *     delete: array<int, array{path: string}>,
     * }
     *
     * @throws UnknownCommitException
     */
    public function resolve(Modpack $modpack, ?string $currentCommitHash): array
    {
        $headCommitId = $modpack->head_commit_id;

        if (! $headCommitId) {
            // No commits at all yet for this modpack.
            return $this->emptyManifest(null, null);
        }

        if (! $currentCommitHash) {
            // Fresh install: client has nothing yet.
            $oldSnapshot = [];
            $fromCommit = null;
        } else {
            $currentCommit = Commit::where('id', $currentCommitHash)
                ->where('modpack_id', $modpack->id)
                ->first();

            if (! $currentCommit) {
                throw new UnknownCommitException($currentCommitHash);
            }

            if ($currentCommit->id === $headCommitId) {
                // Already up to date.
                return $this->emptyManifest($currentCommit->id, $headCommitId);
            }

            $oldSnapshot = $this->snapshotFor($currentCommit->id);
            $fromCommit = $currentCommit->id;
        }

        $newSnapshot = $this->snapshotFor($headCommitId);

        $diff = $this->differ->diff($oldSnapshot, $newSnapshot);

        $blobsByHash = FileBlob::whereIn('hash', array_values($diff['add'] + $diff['modify']))
            ->get()
            ->keyBy('hash');

        return [
            'from_commit' => $fromCommit,
            'to_commit' => $headCommitId,
            'add' => $this->formatEntries($diff['add'], $blobsByHash),
            'modify' => $this->formatEntries($diff['modify'], $blobsByHash),
            'delete' => array_map(
                fn (string $path) => ['path' => $path],
                array_keys($diff['delete'])
            ),
        ];
    }

    /**
     * Full file-tree snapshot for a commit: path => hash.
     *
     * @return array<string, string>
     */
    protected function snapshotFor(string $commitId): array
    {
        return CommitFile::where('commit_id', $commitId)
            ->pluck('file_hash', 'file_path')
            ->all();
    }

    /**
     * @param  array<string, string>  $entries  path => hash
     * @param  Collection<string, FileBlob>  $blobsByHash
     * @return array<int, array{path: string, hash: string, size: int, url: string}>
     */
    protected function formatEntries(array $entries, $blobsByHash): array
    {
        $out = [];

        foreach ($entries as $path => $hash) {
            /** @var FileBlob|null $blob */
            $blob = $blobsByHash->get($hash);

            $out[] = [
                'path' => $path,
                'hash' => $hash,
                'size' => $blob?->size_bytes ?? 0,
                'url' => $blob
                    ? Storage::disk('public')->url($blob->storage_path)
                    : null,
            ];
        }

        return $out;
    }

    protected function emptyManifest(?string $fromCommit, ?string $toCommit): array
    {
        return [
            'from_commit' => $fromCommit,
            'to_commit' => $toCommit,
            'add' => [],
            'modify' => [],
            'delete' => [],
        ];
    }
}
