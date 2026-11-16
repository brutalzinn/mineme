<?php

namespace App\Console\Commands;

use App\Models\Commit;
use App\Models\CommitFile;
use App\Models\Modpack;
use App\Services\BlobStore;
use App\Services\SnapshotDiffer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

#[Signature('app:create-demo-commit {action}')]
#[Description('Advance the demo modpack to its next commit, to test incremental sync (not just fresh install).')]
class CreateDemoCommit extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(BlobStore $blobStore, SnapshotDiffer $differ): int
    {
        $modpack = Modpack::where('slug', 'demo-pack')->first();

        if (! $modpack || ! $modpack->head_commit_id) {
            $this->error('demo-pack has no head commit yet. Run app:seed-demo-modpack first.');

            return self::FAILURE;
        }

        $oldHead = $modpack->headCommit;
        $oldSnapshot = CommitFile::where('commit_id', $oldHead->id)->pluck('file_hash', 'file_path')->all();

        $stagingDir = storage_path('app/mineme-staging');
        File::ensureDirectoryExists($stagingDir);

        $newSnapshot = $oldSnapshot;

        match ($this->argument('action')) {
            'update' => $this->applyUpdate($blobStore, $stagingDir, $newSnapshot),
            'remove' => $this->applyRemoval($newSnapshot),
            default => throw new \InvalidArgumentException('action must be "update" or "remove"'),
        };

        $diff = $differ->diff($oldSnapshot, $newSnapshot);

        if (! $diff['add'] && ! $diff['modify'] && ! $diff['delete']) {
            $this->warn('Nothing changed - not creating an empty commit.');

            return self::FAILURE;
        }

        $commitId = $this->generateUniqueCommitId();

        $commit = Commit::create([
            'id' => $commitId,
            'modpack_id' => $modpack->id,
            'parent_id' => $oldHead->id,
            'message' => 'Demo commit: '.$this->argument('action'),
        ]);

        foreach ($newSnapshot as $path => $hash) {
            $changeType = match (true) {
                isset($diff['add'][$path]) => 'added',
                isset($diff['modify'][$path]) => 'modified',
                default => 'unchanged',
            };

            CommitFile::create([
                'commit_id' => $commit->id,
                'file_path' => $path,
                'file_hash' => $hash,
                'change_type' => $changeType,
            ]);
        }

        $modpack->update(['head_commit_id' => $commit->id]);

        $this->info("Created commit {$commit->id} (parent {$oldHead->id}).");
        $this->line('  add:    '.implode(', ', array_keys($diff['add'])) ?: '  add:    (none)');
        $this->line('  modify: '.implode(', ', array_keys($diff['modify'])) ?: '  modify: (none)');
        $this->line('  delete: '.implode(', ', array_keys($diff['delete'])) ?: '  delete: (none)');
        $this->line("  Try: curl \"http://localhost:8000/api/modpacks/{$modpack->slug}/diff?current_commit={$oldHead->id}\"");

        return self::SUCCESS;
    }

    /**
     * Modify the existing file's content (new hash) and add two new files -
     * one that stays, one we'll delete in a follow-up "remove" commit.
     */
    protected function applyUpdate(BlobStore $blobStore, string $stagingDir, array &$snapshot): void
    {
        $helloPath = $stagingDir.'/hello-mod-v2.txt';
        File::put($helloPath, "this is a test file synced by the mineme pipeline (updated content, v2)\n");
        $snapshot['mods/hello-mod.txt'] = $blobStore->store($helloPath)->hash;

        $secondPath = $stagingDir.'/second-mod.txt';
        File::put($secondPath, "a second placeholder file, added in commit 2\n");
        $snapshot['mods/second-mod.txt'] = $blobStore->store($secondPath)->hash;

        $tempPath = $stagingDir.'/to-be-deleted.txt';
        File::put($tempPath, "this file exists only to be deleted in commit 3\n");
        $snapshot['mods/to-be-deleted.txt'] = $blobStore->store($tempPath)->hash;
    }

    /**
     * Remove the file that commit 2 added specifically to be deleted here.
     */
    protected function applyRemoval(array &$snapshot): void
    {
        unset($snapshot['mods/to-be-deleted.txt']);
    }

    protected function generateUniqueCommitId(): string
    {
        do {
            $candidate = substr(sha1(Str::uuid().microtime(true)), 0, 12);
        } while (Commit::where('id', $candidate)->exists());

        return $candidate;
    }
}
