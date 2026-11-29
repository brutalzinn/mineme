<?php

namespace App\Services;

use App\Exceptions\NoChangesToCommitException;
use App\Models\Commit;
use App\Models\CommitFile;
use App\Models\Modpack;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The single place responsible for creating a new commit on a modpack.
 *
 * A commit is built by taking the modpack's current head snapshot (empty if
 * this is the first commit), applying the requested add/modify/delete
 * changes on top of it to produce a new full snapshot, and persisting that
 * snapshot as a new immutable commit. File paths are completely arbitrary —
 * there is no assumption about a `mods/` folder or any other structure.
 */
class CommitService
{
    public function __construct(
        protected BlobStore $blobStore = new BlobStore,
        protected SnapshotDiffer $differ = new SnapshotDiffer,
    ) {}

    /**
     * @param  array<string, string>  $filesToPut  path => local filesystem path to ingest (covers both adds and modifies)
     * @param  array<int, string>  $pathsToDelete  paths to remove from the tree
     *
     * @throws NoChangesToCommitException if the resulting snapshot is identical to the parent's
     */
    public function createCommit(Modpack $modpack, array $filesToPut, array $pathsToDelete, string $message): Commit
    {
        $oldSnapshot = $this->headSnapshot($modpack);
        $newSnapshot = $oldSnapshot;

        foreach ($filesToPut as $path => $localPath) {
            $blob = $this->blobStore->store($localPath);
            $newSnapshot[$path] = $blob->hash;
        }

        foreach ($pathsToDelete as $path) {
            unset($newSnapshot[$path]);
        }

        return $this->commitSnapshot($modpack, $oldSnapshot, $newSnapshot, $message);
    }

    /**
     * Roll the modpack back to an earlier commit's file tree. This never
     * rewrites history: it creates a NEW head commit (parented on the current
     * head) whose snapshot equals the target's, so clients on any commit
     * simply sync forward to the restored tree. Blobs already exist, so
     * nothing is re-uploaded.
     *
     * @throws NoChangesToCommitException if the target tree equals the current head's
     * @throws ModelNotFoundException if the commit is not part of this modpack
     */
    public function rollbackTo(Modpack $modpack, string $targetCommitId): Commit
    {
        $target = Commit::where('modpack_id', $modpack->id)->findOrFail($targetCommitId);

        $targetSnapshot = CommitFile::where('commit_id', $target->id)
            ->pluck('file_hash', 'file_path')
            ->all();

        return $this->commitSnapshot(
            $modpack,
            $this->headSnapshot($modpack),
            $targetSnapshot,
            'Rollback to '.$target->id.($target->message ? ' ('.$target->message.')' : ''),
        );
    }

    /**
     * @param  array<string, string>  $oldSnapshot
     * @param  array<string, string>  $newSnapshot
     *
     * @throws NoChangesToCommitException
     */
    protected function commitSnapshot(Modpack $modpack, array $oldSnapshot, array $newSnapshot, string $message): Commit
    {
        $diff = $this->differ->diff($oldSnapshot, $newSnapshot);

        if (! $diff['add'] && ! $diff['modify'] && ! $diff['delete']) {
            throw new NoChangesToCommitException;
        }

        $parentId = $modpack->head_commit_id;
        $commitId = $this->generateUniqueCommitId();

        return DB::transaction(function () use ($modpack, $newSnapshot, $diff, $parentId, $commitId, $message) {
            $commit = Commit::create([
                'id' => $commitId,
                'modpack_id' => $modpack->id,
                'parent_id' => $parentId,
                'message' => $message,
            ]);

            $this->insertCommitFiles($commit, $newSnapshot, $diff);

            $modpack->update(['head_commit_id' => $commit->id]);

            return $commit;
        });
    }

    /**
     * Full file-tree snapshot (path => hash) at the modpack's current head,
     * or an empty snapshot if it has no commits yet.
     *
     * @return array<string, string>
     */
    protected function headSnapshot(Modpack $modpack): array
    {
        if (! $modpack->head_commit_id) {
            return [];
        }

        return CommitFile::where('commit_id', $modpack->head_commit_id)
            ->pluck('file_hash', 'file_path')
            ->all();
    }

    /**
     * Bulk-insert one commit_files row per path in the new snapshot, with
     * change_type classified against the diff (added/modified/unchanged).
     *
     * @param  array<string, string>  $newSnapshot
     * @param  array{add: array<string,string>, modify: array<string,string>, delete: array<string,string>}  $diff
     */
    protected function insertCommitFiles(Commit $commit, array $newSnapshot, array $diff): void
    {
        $now = now();

        $rows = [];

        foreach ($newSnapshot as $path => $hash) {
            $changeType = match (true) {
                isset($diff['add'][$path]) => 'added',
                isset($diff['modify'][$path]) => 'modified',
                default => 'unchanged',
            };

            $rows[] = [
                'commit_id' => $commit->id,
                'file_path' => $path,
                'file_hash' => $hash,
                'change_type' => $changeType,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        CommitFile::insert($rows);
    }

    protected function generateUniqueCommitId(): string
    {
        do {
            $candidate = substr(sha1(Str::uuid().microtime(true)), 0, 12);
        } while (Commit::where('id', $candidate)->exists());

        return $candidate;
    }
}
