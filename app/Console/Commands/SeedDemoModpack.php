<?php

namespace App\Console\Commands;

use App\Exceptions\NoChangesToCommitException;
use App\Models\Modpack;
use App\Models\User;
use App\Services\CommitService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

#[Signature('app:seed-demo-modpack')]
#[Description('Seed one demo user + modpack + commit + real file, for manual API testing today.')]
class SeedDemoModpack extends Command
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
        $user = User::first() ?? User::factory()->create([
            'name' => 'Demo Builder',
            'email' => 'demo@mineme.test',
        ]);

        $modpack = Modpack::firstOrCreate(
            ['slug' => 'demo-pack'],
            [
                'user_id' => $user->id,
                'name' => 'Demo Pack',
                'description' => 'Seeded demo modpack for manual pipeline testing.',
                'loader_type' => 'forge',
                'mc_version' => '1.20.1',
            ]
        );

        // Write a harmless placeholder file to a staging location.
        $stagingDir = storage_path('app/mineme-staging');
        File::ensureDirectoryExists($stagingDir);

        $stagingPath = $stagingDir.'/hello-mod.txt';
        File::put($stagingPath, "this is a test file synced by the mineme pipeline\n");

        try {
            $commit = $commitService->createCommit(
                $modpack,
                filesToPut: ['mods/hello-mod.txt' => $stagingPath],
                pathsToDelete: [],
                message: 'Initial seed: hello-mod.txt',
            );
        } catch (NoChangesToCommitException) {
            $modpack->refresh();
            $this->info('demo-pack already seeded with this exact content - nothing to do.');
            $this->line("  slug:      {$modpack->slug}");
            $this->line("  commit_id: {$modpack->head_commit_id}");
            $this->line("  Try: curl \"http://localhost:8000/api/modpacks/{$modpack->slug}/diff\"");

            return self::SUCCESS;
        }

        $this->info('Seeded demo modpack.');
        $this->line("  slug:      {$modpack->slug}");
        $this->line("  commit_id: {$commit->id}");
        $this->line("  Try: curl \"http://localhost:8000/api/modpacks/{$modpack->slug}/diff\"");

        return self::SUCCESS;
    }
}
