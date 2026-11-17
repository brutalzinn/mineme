<?php

use App\Jobs\ProcessModpackCommit;
use App\Livewire\ModpackWizard;
use App\Models\CommitJob;
use App\Models\Modpack;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
});

it('renders the full wizard page over HTTP for an authenticated user (full-page layout resolves)', function () {
    $this->actingAs($this->user)
        ->get(route('modpacks.create'))
        ->assertOk()
        ->assertSeeLivewire(ModpackWizard::class);
});

it('does not advance past the name step without a name', function () {
    Livewire::actingAs($this->user)
        ->test(ModpackWizard::class)
        ->call('nextStep')
        ->assertHasErrors(['name'])
        ->assertSet('step', 1);
});

it('advances to the cover image step once a name is set', function () {
    Livewire::actingAs($this->user)
        ->test(ModpackWizard::class)
        ->set('name', 'My Cool Pack')
        ->call('nextStep')
        ->assertHasNoErrors()
        ->assertSet('step', 2);
});

it('does not require a cover image to advance (it is optional)', function () {
    Livewire::actingAs($this->user)
        ->test(ModpackWizard::class)
        ->set('name', 'My Cool Pack')
        ->call('nextStep') // -> step 2
        ->call('nextStep') // -> step 3 (no cover image set)
        ->assertHasNoErrors()
        ->assertSet('step', 3);
});

it('does not advance past the mc_version step without a value', function () {
    Livewire::actingAs($this->user)
        ->test(ModpackWizard::class)
        ->set('name', 'My Cool Pack')
        ->call('nextStep') // -> 2
        ->call('nextStep') // -> 3
        ->set('mcVersion', '')
        ->call('nextStep')
        ->assertHasErrors(['mcVersion'])
        ->assertSet('step', 3);
});

it('does not advance past the loader_type step with an invalid value', function () {
    Livewire::actingAs($this->user)
        ->test(ModpackWizard::class)
        ->set('name', 'My Cool Pack')
        ->call('nextStep') // -> 2
        ->call('nextStep') // -> 3
        ->set('mcVersion', '1.20.1')
        ->call('nextStep') // -> 4
        ->set('loaderType', 'bogus-loader')
        ->call('nextStep')
        ->assertHasErrors(['loaderType'])
        ->assertSet('step', 4);
});

it('allows publishing a modpack with no files, creating it without a commit', function () {
    Queue::fake();

    Livewire::actingAs($this->user)
        ->test(ModpackWizard::class)
        ->set('name', 'Empty Pack')
        ->call('nextStep') // -> 2
        ->call('nextStep') // -> 3
        ->set('mcVersion', '1.20.1')
        ->call('nextStep') // -> 4
        ->set('loaderType', 'forge')
        ->call('nextStep') // -> 5
        ->call('nextStep') // -> 6, no files needed
        ->assertHasNoErrors()
        ->assertSet('step', 6)
        ->call('publish')
        ->assertRedirect(route('modpacks.show', 'empty-pack'));

    $modpack = Modpack::where('slug', 'empty-pack')->firstOrFail();
    expect($modpack->head_commit_id)->toBeNull();
    expect(CommitJob::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('blocks the files step when the uploaded file count does not match the staged path count', function () {
    Livewire::actingAs($this->user)
        ->test(ModpackWizard::class)
        ->set('name', 'My Cool Pack')
        ->call('nextStep')
        ->call('nextStep')
        ->set('mcVersion', '1.20.1')
        ->call('nextStep')
        ->set('loaderType', 'forge')
        ->call('nextStep') // -> 5
        ->set('stagedFiles', [UploadedFile::fake()->create('foo.jar', 10)])
        ->call('setStagedPaths', ['mods/foo.jar', 'config/extra.cfg']) // mismatched count
        ->call('nextStep')
        ->assertHasErrors(['stagedFiles'])
        ->assertSet('step', 5);
});

it('walks the full happy path and dispatches ProcessModpackCommit with matching paths, without actually running it', function () {
    Queue::fake();

    $component = Livewire::actingAs($this->user)
        ->test(ModpackWizard::class)
        ->set('name', 'My Cool Pack')
        ->call('nextStep') // -> 2 (cover image, skip)
        ->call('nextStep') // -> 3
        ->set('mcVersion', '1.20.1')
        ->call('nextStep') // -> 4
        ->set('loaderType', 'forge')
        ->call('nextStep') // -> 5
        ->set('stagedFiles', [
            UploadedFile::fake()->create('a.jar', 10),
            UploadedFile::fake()->create('b.cfg', 5),
        ])
        ->call('setStagedPaths', ['mods/a.jar', 'config/b.cfg'])
        ->call('nextStep') // -> 6 (review)
        ->assertSet('step', 6)
        ->call('publish');

    $modpack = Modpack::where('name', 'My Cool Pack')->first();
    expect($modpack)->not->toBeNull();
    expect($modpack->slug)->toBe('my-cool-pack');
    expect($modpack->mc_version)->toBe('1.20.1');
    expect($modpack->loader_type)->toBe('forge');
    expect($modpack->user_id)->toBe($this->user->id);

    // Job not actually run (Queue::fake()), so no head commit yet.
    expect($modpack->head_commit_id)->toBeNull();

    $commitJob = CommitJob::where('modpack_id', $modpack->id)->first();
    expect($commitJob)->not->toBeNull();
    expect($commitJob->status)->toBe('pending');

    Queue::assertPushed(ProcessModpackCommit::class, function (ProcessModpackCommit $job) use ($modpack, $commitJob) {
        return $job->modpackId === $modpack->id
            && $job->commitJobId === $commitJob->id
            && $job->pathsToDelete === []
            && array_keys($job->filesToPut) === ['mods/a.jar', 'config/b.cfg']
            && is_string($job->filesToPut['mods/a.jar'])
            && is_string($job->filesToPut['config/b.cfg']);
    });

    $component->assertSet('commitJobId', $commitJob->id);
});
