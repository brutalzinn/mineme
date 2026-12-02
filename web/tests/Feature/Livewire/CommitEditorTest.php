<?php

use App\Jobs\ProcessModpackCommit;
use App\Livewire\CommitEditor;
use App\Models\Commit;
use App\Models\CommitFile;
use App\Models\CommitJob;
use App\Models\FileBlob;
use App\Models\Modpack;
use App\Models\User;
use App\Services\CommitService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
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

/**
 * @param  array<string, string>  $files  path => content
 */
function makeModpackWithRealBlobs(User $owner, array $files): array
{
    $modpack = Modpack::create([
        'user_id' => $owner->id,
        'name' => 'Real Pack',
        'slug' => 'real-pack',
        'loader_type' => 'forge',
        'mc_version' => '1.20.1',
    ]);

    $localFiles = [];

    foreach ($files as $path => $content) {
        $local = tempnam(sys_get_temp_dir(), 'blob');
        file_put_contents($local, $content);
        $localFiles[$path] = $local;
    }

    $commit = app(CommitService::class)->createCommit($modpack, $localFiles, [], 'initial');

    return [$modpack->fresh(), $commit];
}

beforeEach(function () {
    $this->owner = User::factory()->create();
});

it('shows the current head commit files and only the owner can access it', function () {
    [$modpack] = makeModpackWithHeadCommit($this->owner);

    $other = User::factory()->create();

    Livewire::actingAs($this->owner)
        ->test(CommitEditor::class, ['slug' => $modpack->slug])
        ->assertSeeHtml('data-path="mods"')
        ->assertSeeHtml('data-path="config"')
        ->call('openFolder', 'config')
        ->assertSeeHtml('data-path="config/b.cfg"')
        ->assertDontSeeHtml('data-path="mods/a.jar"');

    $this->actingAs($other)
        ->get(route('modpacks.edit', $modpack->slug))
        ->assertForbidden();
});

it('deleting a file stages a delete and resetChanges restores it', function () {
    [$modpack] = makeModpackWithHeadCommit($this->owner);

    $component = Livewire::actingAs($this->owner)
        ->test(CommitEditor::class, ['slug' => $modpack->slug])
        ->call('deleteEntry', 'mods/a.jar');

    expect($component->instance()->pendingChanges()['delete'])->toBe(['mods/a.jar']);

    $component->call('resetChanges');

    expect($component->instance()->pendingChanges())->toBe(['add' => [], 'modify' => [], 'delete' => []]);
});

it('dispatches ProcessModpackCommit with the deletion and the file uploaded into the open folder, without running it', function () {
    Queue::fake();

    [$modpack, $headCommit] = makeModpackWithHeadCommit($this->owner);

    $component = Livewire::actingAs($this->owner)
        ->test(CommitEditor::class, ['slug' => $modpack->slug])
        ->call('deleteEntry', 'config/b.cfg')
        ->call('attachUploads', [completedUploadToken($this->owner, 'c.jar', 'c bytes')], 'mods')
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
            && is_file($job->filesToPut['mods/c.jar'])
            && $job->message === 'add c, remove b';
    });

    $component->assertSet('commitJobId', $commitJob->id);
});

it('renaming and moving produce a delete plus an add of the same content', function () {
    Storage::fake('public');
    [$modpack, $headCommit] = makeModpackWithRealBlobs($this->owner, [
        'mods/a.jar' => 'jar bytes',
        'config/b.cfg' => 'b=1',
    ]);

    Livewire::actingAs($this->owner)
        ->test(CommitEditor::class, ['slug' => $modpack->slug])
        ->call('renameEntry', 'mods/a.jar', 'renamed.jar')
        ->call('moveEntry', 'config', 'settings')
        ->set('message', 'reorganize')
        ->call('publish')
        ->assertHasNoErrors();

    $commit = $modpack->fresh()->headCommit;
    expect($commit->id)->not->toBe($headCommit->id);

    $files = CommitFile::where('commit_id', $commit->id)->pluck('file_hash', 'file_path')->all();
    expect($files)->toBe([
        'mods/renamed.jar' => sha1('jar bytes'),
        'settings/config/b.cfg' => sha1('b=1'),
    ]);
});

it('rejects renames that escape the pack or collide with an existing path', function () {
    [$modpack] = makeModpackWithHeadCommit($this->owner);

    $component = Livewire::actingAs($this->owner)
        ->test(CommitEditor::class, ['slug' => $modpack->slug])
        ->call('renameEntry', 'mods/a.jar', '../../evil.jar')
        ->assertHasErrors('fileManager')
        ->call('moveEntry', 'mods/a.jar', '../outside')
        ->assertHasErrors('fileManager')
        ->call('moveEntry', 'config/b.cfg', 'mods')
        ->call('moveEntry', 'mods/b.cfg', 'config');

    expect(array_keys($component->get('tree')))->toBe(['config/b.cfg', 'mods/a.jar']);
});

it('creates empty folders and deletes a folder with everything inside it', function () {
    [$modpack] = makeModpackWithHeadCommit($this->owner);

    $component = Livewire::actingAs($this->owner)
        ->test(CommitEditor::class, ['slug' => $modpack->slug])
        ->call('createFolder', 'resourcepacks')
        ->assertSet('extraFolders', ['resourcepacks'])
        ->call('deleteEntry', 'mods');

    expect(array_keys($component->get('tree')))->toBe(['config/b.cfg']);
    expect($component->instance()->allFolders())->toBe(['config', 'resourcepacks']);
});

it('extracts an uploaded zip in place and skips zip-slip entries', function () {
    Queue::fake();
    [$modpack] = makeModpackWithHeadCommit($this->owner);

    $zipPath = tempnam(sys_get_temp_dir(), 'zip');
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::OVERWRITE);
    $zip->addFromString('pack/pack.mcmeta', '{"pack":{}}');
    $zip->addFromString('../../escape.txt', 'nope');
    $zip->addFromString('/abs.txt', 'nope');
    $zip->close();

    $component = Livewire::actingAs($this->owner)
        ->test(CommitEditor::class, ['slug' => $modpack->slug])
        ->call('attachUploads', [completedUploadToken($this->owner, 'bundle.zip', file_get_contents($zipPath))], 'config')
        ->call('extractZip', 'config/bundle.zip');

    expect(array_keys($component->get('tree')))->toBe(['config/b.cfg', 'config/pack/pack.mcmeta', 'mods/a.jar']);
    expect($component->get('notice'))->toContain('Skipped unsafe entries');
});

it('rejects an upload whose base folder escapes the pack', function () {
    [$modpack] = makeModpackWithHeadCommit($this->owner);

    $component = Livewire::actingAs($this->owner)
        ->test(CommitEditor::class, ['slug' => $modpack->slug])
        ->call('attachUploads', [completedUploadToken($this->owner, 'x.jar', 'x')], '../..')
        ->assertHasErrors(['stagedFiles']);

    expect(array_keys($component->get('tree')))->toBe(['config/b.cfg', 'mods/a.jar']);
});

it('ignores upload tokens that belong to another user', function () {
    [$modpack] = makeModpackWithHeadCommit($this->owner);
    $token = completedUploadToken(User::factory()->create(), 'mods/evil.jar', 'x');

    $component = Livewire::actingAs($this->owner)
        ->test(CommitEditor::class, ['slug' => $modpack->slug])
        ->call('attachUploads', [$token])
        ->assertHasErrors(['stagedFiles']);

    expect($component->get('tree'))->not->toHaveKey('mods/evil.jar');
});

it('saving the text editor stages a modify with the new content', function () {
    Storage::fake('public');
    Queue::fake();
    [$modpack] = makeModpackWithRealBlobs($this->owner, ['config/b.cfg' => 'b=1']);

    $component = Livewire::actingAs($this->owner)
        ->test(CommitEditor::class, ['slug' => $modpack->slug])
        ->call('openEditor', 'config/b.cfg')
        ->assertSet('editorContent', 'b=1')
        ->set('editorContent', 'b=2')
        ->call('saveEditor')
        ->set('message', 'edit b')
        ->assertSet('editingPath', null)
        ->call('publish');

    Queue::assertPushed(ProcessModpackCommit::class, fn (ProcessModpackCommit $job) => $job->pathsToDelete === []
        && array_keys($job->filesToPut) === ['config/b.cfg']
        && file_get_contents($job->filesToPut['config/b.cfg']) === 'b=2');
});

it('refuses to open binary-extension files in the editor', function () {
    [$modpack] = makeModpackWithHeadCommit($this->owner);

    Livewire::actingAs($this->owner)
        ->test(CommitEditor::class, ['slug' => $modpack->slug])
        ->call('openEditor', 'mods/a.jar')
        ->assertHasErrors('fileManager')
        ->assertSet('editingPath', null);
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

it('requires a commit message before publishing', function () {
    Storage::fake('public');
    Queue::fake();
    [$modpack] = makeModpackWithRealBlobs($this->owner, ['config/b.cfg' => 'b=1']);

    Livewire::actingAs($this->owner)
        ->test(CommitEditor::class, ['slug' => $modpack->slug])
        ->call('deleteEntry', 'config/b.cfg')
        ->set('message', '   ')
        ->call('publish')
        ->assertHasErrors('message');

    expect(CommitJob::count())->toBe(0);
});
