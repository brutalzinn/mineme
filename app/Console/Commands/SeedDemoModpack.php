<?php

namespace App\Console\Commands;

use App\Models\Commit;
use App\Models\CommitFile;
use App\Models\Modpack;
use App\Models\User;
use App\Services\BlobStore;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

#[Signature('app:seed-demo-modpack')]
#[Description('Seed one demo user + modpack + commit + real file, for manual API testing today.')]
class SeedDemoModpack extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(BlobStore $blobStore): int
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

        // 1. Write a harmless placeholder file to a staging location.
        $stagingDir = storage_path('app/mineme-staging');
        File::ensureDirectoryExists($stagingDir);

        $stagingPath = $stagingDir.'/hello-mod.txt';
        File::put($stagingPath, "this is a test file synced by the mineme pipeline\n");

        // 2. Ingest it into content-addressable storage.
        $blob = $blobStore->store($stagingPath);

        // 3. Create an immutable commit with a short hash id (retry on collision).
        $commitId = $this->generateUniqueCommitId();

        $commit = Commit::create([
            'id' => $commitId,
            'modpack_id' => $modpack->id,
            'parent_id' => null,
            'message' => 'Initial seed: hello-mod.txt',
        ]);

        // 4. One commit_files row for the full snapshot at this commit.
        CommitFile::create([
            'commit_id' => $commit->id,
            'file_path' => 'mods/hello-mod.txt',
            'file_hash' => $blob->hash,
            'change_type' => 'added',
        ]);

        // 5. Point the modpack's head at the new commit.
        $modpack->update(['head_commit_id' => $commit->id]);

        $this->info('Seeded demo modpack.');
        $this->line("  slug:      {$modpack->slug}");
        $this->line("  commit_id: {$commit->id}");
        $this->line("  blob hash: {$blob->hash}");
        $this->line("  Try: curl \"http://localhost:8000/api/modpacks/{$modpack->slug}/diff\"");

        return self::SUCCESS;
    }

    protected function generateUniqueCommitId(): string
    {
        do {
            $candidate = substr(sha1(Str::uuid().microtime(true)), 0, 12);
        } while (Commit::where('id', $candidate)->exists());

        return $candidate;
    }
}
