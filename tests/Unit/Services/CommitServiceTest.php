<?php

use App\Exceptions\NoChangesToCommitException;
use App\Models\Commit;
use App\Models\CommitFile;
use App\Models\Modpack;
use App\Models\User;
use App\Services\BlobStore;
use App\Services\CommitService;
use App\Services\SnapshotDiffer;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;

beforeEach(function () {
    Storage::fake('public');

    $this->service = new CommitService(new BlobStore, new SnapshotDiffer);

    $this->modpack = Modpack::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'Test Pack',
        'slug' => 'test-pack',
        'loader_type' => 'forge',
        'mc_version' => '1.20.1',
    ]);

    $this->tmpDir = sys_get_temp_dir().'/mineme-commit-service-test-'.uniqid();
    File::ensureDirectoryExists($this->tmpDir);
});

afterEach(function () {
    File::deleteDirectory($this->tmpDir);
});

/**
 * Write a throwaway local file with the given content and return its path.
 * This is a "staged" source file, distinct from the (faked) public disk
 * that BlobStore writes ingested content into.
 */
function stageFile(string $tmpDir, string $name, string $content): string
{
    $path = $tmpDir.'/'.$name;
    File::put($path, $content);

    return $path;
}

it('creates a first commit with no parent whose snapshot equals the adds', function () {
    $fileA = stageFile($this->tmpDir, 'a.txt', 'content A');
    $fileB = stageFile($this->tmpDir, 'b.txt', 'content B');

    $commit = $this->service->createCommit(
        $this->modpack,
        filesToPut: [
            'mods/a.jar' => $fileA,
            'config/b.cfg' => $fileB,
        ],
        pathsToDelete: [],
        message: 'first commit',
    );

    expect($commit->parent_id)->toBeNull();

    $this->modpack->refresh();
    expect($this->modpack->head_commit_id)->toBe($commit->id);

    $files = CommitFile::where('commit_id', $commit->id)->get()->keyBy('file_path');

    expect($files)->toHaveCount(2);
    expect($files['mods/a.jar']->change_type)->toBe('added');
    expect($files['config/b.cfg']->change_type)->toBe('added');
    expect($files['mods/a.jar']->file_hash)->toBe(sha1('content A'));
    expect($files['config/b.cfg']->file_hash)->toBe(sha1('content B'));
});

it('creates a later commit whose snapshot is the parent merged with changes and deletes, at arbitrary paths', function () {
    $fileA = stageFile($this->tmpDir, 'a.txt', 'content A');
    $fileB = stageFile($this->tmpDir, 'b.txt', 'content B');

    $first = $this->service->createCommit(
        $this->modpack,
        filesToPut: [
            'mods/a.jar' => $fileA,
            'some/deep/nested/path/b.cfg' => $fileB,
        ],
        pathsToDelete: [],
        message: 'first commit',
    );

    $fileAv2 = stageFile($this->tmpDir, 'a-v2.txt', 'content A v2');
    $fileC = stageFile($this->tmpDir, 'c.txt', 'content C');

    $second = $this->service->createCommit(
        $this->modpack->refresh(),
        filesToPut: [
            'mods/a.jar' => $fileAv2, // modify
            'root-level-file.json' => $fileC, // add, arbitrary non-mods path
        ],
        pathsToDelete: [
            'some/deep/nested/path/b.cfg', // delete
        ],
        message: 'second commit',
    );

    expect($second->parent_id)->toBe($first->id);

    $this->modpack->refresh();
    expect($this->modpack->head_commit_id)->toBe($second->id);

    $files = CommitFile::where('commit_id', $second->id)->get()->keyBy('file_path');

    // snapshot == parent merged with changes/deletes: a.jar + root-level-file.json present,
    // nested b.cfg gone.
    expect($files)->toHaveCount(2);
    expect($files->has('some/deep/nested/path/b.cfg'))->toBeFalse();

    expect($files['mods/a.jar']->change_type)->toBe('modified');
    expect($files['mods/a.jar']->file_hash)->toBe(sha1('content A v2'));

    expect($files['root-level-file.json']->change_type)->toBe('added');
    expect($files['root-level-file.json']->file_hash)->toBe(sha1('content C'));
});

it('refuses to create a commit with zero net changes', function () {
    $fileA = stageFile($this->tmpDir, 'a.txt', 'content A');

    $first = $this->service->createCommit(
        $this->modpack,
        filesToPut: ['mods/a.jar' => $fileA],
        pathsToDelete: [],
        message: 'first commit',
    );

    $commitCountBefore = Commit::count();

    // Re-put the exact same content at the exact same path -> net diff is empty.
    $fileASame = stageFile($this->tmpDir, 'a-again.txt', 'content A');

    expect(fn () => $this->service->createCommit(
        $this->modpack->refresh(),
        filesToPut: ['mods/a.jar' => $fileASame],
        pathsToDelete: [],
        message: 'no-op commit',
    ))->toThrow(NoChangesToCommitException::class);

    expect(Commit::count())->toBe($commitCountBefore);
    $this->modpack->refresh();
    expect($this->modpack->head_commit_id)->toBe($first->id);
});

it('rolls back completely if the transaction fails partway through', function () {
    $fileA = stageFile($this->tmpDir, 'a.txt', 'content A');

    $commitCountBefore = Commit::count();
    $commitFileCountBefore = CommitFile::count();
    $headBefore = $this->modpack->head_commit_id;

    /** @var CommitService&MockInterface $service */
    $service = Mockery::mock(CommitService::class, [new BlobStore, new SnapshotDiffer])
        ->makePartial()
        ->shouldAllowMockingProtectedMethods();

    $service->shouldReceive('insertCommitFiles')
        ->once()
        ->andThrow(new RuntimeException('simulated mid-transaction failure'));

    expect(fn () => $service->createCommit(
        $this->modpack,
        filesToPut: ['mods/a.jar' => $fileA],
        pathsToDelete: [],
        message: 'will fail',
    ))->toThrow(RuntimeException::class, 'simulated mid-transaction failure');

    // Nothing partial was persisted: no commit row, no commit_files rows,
    // and the modpack's head pointer is untouched.
    expect(Commit::count())->toBe($commitCountBefore);
    expect(CommitFile::count())->toBe($commitFileCountBefore);

    $this->modpack->refresh();
    expect($this->modpack->head_commit_id)->toBe($headBefore);
});
