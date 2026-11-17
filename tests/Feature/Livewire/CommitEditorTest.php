<?php

use App\Jobs\ProcessModpackCommit;
use App\Livewire\CommitEditor;
use App\Models\Commit;
use App\Models\CommitFile;
use App\Models\CommitJob;
use App\Models\FileBlob;
use App\Models\Modpack;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

function makeModpackWithHeadCommit(User $owner): array
{
    $modpack = Modpack::create([
        'user_id' => $owner->id,
        'name' => 'Editable Pack',
        'slug' => 'editable-pack',
        'loader_type' => 'forge',
        'mc_version' => '1.20.1',
    ]);

    $blobA = FileBlob::create([
        'hash' => sha1('mod a content'),
        'size_bytes' => 13,
        'mime_type' => 'application/octet-stream',
        'storage_path' => 'blobs/aa/aaaa/'.sha1('mod a content'),
    ]);

    $blobB = FileBlob::create([
        'hash' => sha1('config b content'),
        'size_bytes' => 16,
        'mime_type' => 'text/plain',
        'storage_path' => 'blobs/bb/bbbb/'.sha1('config b content'),
    ]);

    $commit = Commit::create([
        'id' => substr(sha1('editable-pack-commit-1'), 0, 12),
        'modpack_id' => $modpack->id,
        'parent_id' => null,
        'message' => 'initial',
    ]);

    CommitFile::create([
        'commit_id' => $commit->id,
        'file_path' => 'mods/a.jar',
        'file_hash' => $blobA->hash,
        'change_type' => 'added',
    ]);

    CommitFile::create([
        'commit_id' => $commit->id,
        'file_path' => 'config/b.cfg',
        'file_hash' => $blobB->hash,
        'change_type' => 'added',
    ]);

    $modpack->update(['head_commit_id' => $commit->id]);

    return [$modpack, $commit];
}

beforeEach(function () {
    $this->owner = User::factory()->create();
});

it('shows the current head commit files and only the owner can access it', function () {
    [$modpack] = makeModpackWithHeadCommit($this->owner);

    $other = User::factory()->create();

    Livewire::actingAs($this->owner)
        ->test(CommitEditor::class, ['slug' => $modpack->slug])
        ->assertSee('mods/a.jar')
        ->assertSee('config/b.cfg');

    $this->actingAs($other)
        ->get(route('modpacks.edit', $modpack->slug))
        ->assertForbidden();
});

it('toggling delete on a path marks it and toggling again undoes it', function () {
    [$modpack] = makeModpackWithHeadCommit($this->owner);

    $component = Livewire::actingAs($this->owner)
        ->test(CommitEditor::class, ['slug' => $modpack->slug]);

    $component->assertSet('pathsMarkedForDeletion', []);

    $component->call('toggleDelete', 'mods/a.jar')
        ->assertSet('pathsMarkedForDeletion', ['mods/a.jar']);

    $component->call('toggleDelete', 'mods/a.jar')
        ->assertSet('pathsMarkedForDeletion', []);
});

it('dispatches ProcessModpackCommit with the marked deletion and the added file, without running it', function () {
    Queue::fake();

    [$modpack, $headCommit] = makeModpackWithHeadCommit($this->owner);

    $component = Livewire::actingAs($this->owner)
        ->test(CommitEditor::class, ['slug' => $modpack->slug])
        ->call('toggleDelete', 'config/b.cfg')
        ->set('stagedFiles', [UploadedFile::fake()->create('c.jar', 10)])
        ->call('setStagedPaths', ['mods/c.jar'])
        ->set('message', 'add c, remove b')
        ->call('publish');

    $commitJob = CommitJob::where('modpack_id', $modpack->id)->first();
    expect($commitJob)->not->toBeNull();
    expect($commitJob->status)->toBe('pending');

    // head commit untouched - job not actually run (Queue::fake()).
    $modpack->refresh();
    expect($modpack->head_commit_id)->toBe($headCommit->id);

    Queue::assertPushed(ProcessModpackCommit::class, function (ProcessModpackCommit $job) use ($modpack, $commitJob) {
        return $job->modpackId === $modpack->id
            && $job->commitJobId === $commitJob->id
            && $job->pathsToDelete === ['config/b.cfg']
            && array_keys($job->filesToPut) === ['mods/c.jar']
            && is_string($job->filesToPut['mods/c.jar'])
            && $job->message === 'add c, remove b';
    });

    $component->assertSet('commitJobId', $commitJob->id);
});

it('refuses to publish when nothing was changed (no staged files, no deletions)', function () {
    Queue::fake();

    [$modpack] = makeModpackWithHeadCommit($this->owner);

    Livewire::actingAs($this->owner)
        ->test(CommitEditor::class, ['slug' => $modpack->slug])
        ->call('publish')
        ->assertHasErrors();

    Queue::assertNotPushed(ProcessModpackCommit::class);
    expect(CommitJob::where('modpack_id', $modpack->id)->count())->toBe(0);
});

it('surfaces the NoChangesToCommitException message as a friendly error when the job itself finds nothing changed', function () {
    [$modpack, $headCommit] = makeModpackWithHeadCommit($this->owner);

    $component = Livewire::actingAs($this->owner)
        ->test(CommitEditor::class, ['slug' => $modpack->slug]);

    $commitJob = CommitJob::create([
        'modpack_id' => $modpack->id,
        'status' => 'failed',
        'error_message' => 'Nothing changed - refusing to create an empty commit.',
    ]);

    $component->set('commitJobId', $commitJob->id)
        ->call('checkCommitJobStatus')
        ->assertSet('publishError', 'Nothing changed - refusing to create an empty commit.');
});
