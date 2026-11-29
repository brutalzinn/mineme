<?php

use App\Jobs\ProcessModpackCommit;
use App\Models\Commit;
use App\Models\CommitJob;
use App\Models\Modpack;
use App\Models\User;
use App\Services\CommitService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');

    $this->modpack = Modpack::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'Job Test Pack',
        'slug' => 'job-test-pack',
        'loader_type' => 'forge',
        'mc_version' => '1.20.1',
    ]);

    $this->tmpDir = sys_get_temp_dir().'/mineme-job-test-'.uniqid();
    File::ensureDirectoryExists($this->tmpDir);
});

afterEach(function () {
    File::deleteDirectory($this->tmpDir);
});

it('runs the commit for real end-to-end and marks the job done with the resulting commit', function () {
    $stagedPath = $this->tmpDir.'/mod.jar';
    File::put($stagedPath, 'some mod bytes');

    $commitJob = CommitJob::create([
        'modpack_id' => $this->modpack->id,
        'status' => 'pending',
    ]);

    $job = new ProcessModpackCommit(
        modpackId: $this->modpack->id,
        filesToPut: ['mods/cool-mod.jar' => $stagedPath],
        pathsToDelete: [],
        message: 'wizard: initial publish',
        commitJobId: $commitJob->id,
    );

    $job->handle(app(CommitService::class));

    $commitJob->refresh();

    expect($commitJob->status)->toBe('done');
    expect($commitJob->error_message)->toBeNull();
    expect($commitJob->resulting_commit_id)->not->toBeNull();

    $commit = Commit::find($commitJob->resulting_commit_id);
    expect($commit)->not->toBeNull();
    expect($commit->modpack_id)->toBe($this->modpack->id);
    expect($commit->message)->toBe('wizard: initial publish');

    $this->modpack->refresh();
    expect($this->modpack->head_commit_id)->toBe($commit->id);

    $file = $commit->files()->where('file_path', 'mods/cool-mod.jar')->first();
    expect($file)->not->toBeNull();
    expect($file->change_type)->toBe('added');
});

it('marks the job failed and stores the error message when the commit fails', function () {
    $commitJob = CommitJob::create([
        'modpack_id' => $this->modpack->id,
        'status' => 'pending',
    ]);

    $job = new ProcessModpackCommit(
        modpackId: $this->modpack->id,
        filesToPut: ['mods/cool-mod.jar' => $this->tmpDir.'/does-not-exist.jar'],
        pathsToDelete: [],
        message: 'wizard: this should fail',
        commitJobId: $commitJob->id,
    );

    $job->handle(app(CommitService::class));

    $commitJob->refresh();

    expect($commitJob->status)->toBe('failed');
    expect($commitJob->error_message)->not->toBeNull();
    expect($commitJob->resulting_commit_id)->toBeNull();

    // No partial commit was left behind for this modpack.
    expect(Commit::where('modpack_id', $this->modpack->id)->count())->toBe(0);
    $this->modpack->refresh();
    expect($this->modpack->head_commit_id)->toBeNull();
});

it('marks the job failed (without throwing) when there are zero net changes', function () {
    $stagedPath = $this->tmpDir.'/mod.jar';
    File::put($stagedPath, 'identical bytes');

    // First, a real successful commit.
    $firstJob = CommitJob::create(['modpack_id' => $this->modpack->id, 'status' => 'pending']);
    (new ProcessModpackCommit($this->modpack->id, ['mods/a.jar' => $stagedPath], [], 'first', $firstJob->id))
        ->handle(app(CommitService::class));

    $this->modpack->refresh();
    expect($firstJob->refresh()->status)->toBe('done');

    // Second job re-stages the exact same content at the exact same path -> no-op.
    $stagedPathAgain = $this->tmpDir.'/mod-again.jar';
    File::put($stagedPathAgain, 'identical bytes');

    $secondJob = CommitJob::create(['modpack_id' => $this->modpack->id, 'status' => 'pending']);
    (new ProcessModpackCommit($this->modpack->id, ['mods/a.jar' => $stagedPathAgain], [], 'second', $secondJob->id))
        ->handle(app(CommitService::class));

    $secondJob->refresh();
    expect($secondJob->status)->toBe('failed');
    expect($secondJob->error_message)->not->toBeNull();
});

it('deletes SFTP staging copies after a successful commit but keeps normal staging files', function () {
    $stagingDir = storage_path('app/mineme-ftp-staging/'.uniqid());
    File::ensureDirectoryExists($stagingDir.'/mods');
    $ftpFile = $stagingDir.'/mods/from-sftp.jar';
    File::put($ftpFile, 'sftp bytes');

    $normalFile = $this->tmpDir.'/from-browser.jar';
    File::put($normalFile, 'browser bytes');

    $commitJob = CommitJob::create(['modpack_id' => $this->modpack->id, 'status' => 'pending']);

    (new ProcessModpackCommit(
        $this->modpack->id,
        ['mods/from-sftp.jar' => $ftpFile, 'mods/from-browser.jar' => $normalFile],
        [],
        'uploaded via SFTP',
        $commitJob->id,
    ))->handle(app(CommitService::class));

    expect($commitJob->refresh()->status)->toBe('done')
        ->and(File::exists($ftpFile))->toBeFalse()
        ->and(File::exists($normalFile))->toBeTrue();

    File::deleteDirectory($stagingDir);
});
