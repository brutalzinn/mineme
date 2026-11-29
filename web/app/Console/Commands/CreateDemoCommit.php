<?php

namespace App\Console\Commands;

use App\Exceptions\NoChangesToCommitException;
use App\Models\CommitFile;
use App\Models\Modpack;
use App\Services\CommitService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

#[Signature('app:create-demo-commit {action}')]
#[Description('Advance the demo modpack to its next commit, to test incremental sync (not just fresh install).')]
class CreateDemoCommit extends Command
{
    /**
     * Execute the console command.
     *
     * This is a thin CLI wrapper — all the actual commit-creation logic
     * (snapshot resolution, blob ingestion, diffing, transaction) lives in
     * CommitService.
     */
    public function handle(CommitService $commitService): int
    {
        $modpack = Modpack::where('slug', 'demo-pack')->first();

        if (! $modpack || ! $modpack->head_commit_id) {
            $this->error('demo-pack has no head commit yet. Run app:seed-demo-modpack first.');

            return self::FAILURE;
        }

        $oldHeadId = $modpack->head_commit_id;

        $stagingDir = storage_path('app/mineme-staging');
        File::ensureDirectoryExists($stagingDir);

        [$filesToPut, $pathsToDelete] = match ($this->argument('action')) {
            'update' => $this->updateChanges($stagingDir),
            'remove' => $this->removalChanges(),
            default => throw new \InvalidArgumentException('action must be "update" or "remove"'),
        };

        try {
            $commit = $commitService->createCommit(
                $modpack,
                filesToPut: $filesToPut,
                pathsToDelete: $pathsToDelete,
                message: 'Demo commit: '.$this->argument('action'),
            );
        } catch (NoChangesToCommitException) {
            $this->warn('Nothing changed - not creating an empty commit.');

            return self::FAILURE;
        }

        $byType = CommitFile::where('commit_id', $commit->id)->get()->groupBy('change_type');

        $oldPaths = CommitFile::where('commit_id', $oldHeadId)->pluck('file_path');
        $newPaths = CommitFile::where('commit_id', $commit->id)->pluck('file_path');
        $deleted = $oldPaths->diff($newPaths);

        $this->info("Created commit {$commit->id} (parent {$oldHeadId}).");
        $this->line('  added:    '.($byType->get('added')?->pluck('file_path')->implode(', ') ?: '(none)'));
        $this->line('  modified: '.($byType->get('modified')?->pluck('file_path')->implode(', ') ?: '(none)'));
        $this->line('  deleted:  '.($deleted->isNotEmpty() ? $deleted->implode(', ') : '(none)'));
        $this->line("  Try: curl \"http://localhost:8000/api/modpacks/{$modpack->slug}/diff?current_commit={$oldHeadId}\"");

        return self::SUCCESS;
    }

    /**
     * Modify the existing file's content (new hash) and add two new files -
     * one that stays, one we'll delete in a follow-up "remove" commit.
     *
     * @return array{0: array<string,string>, 1: array<int,string>}
     */
    protected function updateChanges(string $stagingDir): array
    {
        $helloPath = $stagingDir.'/hello-mod-v2.txt';
        File::put($helloPath, "this is a test file synced by the mineme pipeline (updated content, v2)\n");

        $secondPath = $stagingDir.'/second-mod.txt';
        File::put($secondPath, "a second placeholder file, added in commit 2\n");

        $tempPath = $stagingDir.'/to-be-deleted.txt';
        File::put($tempPath, "this file exists only to be deleted in commit 3\n");

        return [
            [
                'mods/hello-mod.txt' => $helloPath,
                'mods/second-mod.txt' => $secondPath,
                'mods/to-be-deleted.txt' => $tempPath,
            ],
            [],
        ];
    }

    /**
     * Remove the file that the "update" action added specifically to be
     * deleted here.
     *
     * @return array{0: array<string,string>, 1: array<int,string>}
     */
    protected function removalChanges(): array
    {
        return [[], ['mods/to-be-deleted.txt']];
    }
}
