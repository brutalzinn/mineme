<?php

use App\Exceptions\NoChangesToCommitException;
use App\Models\Commit;
use App\Models\CommitFile;
use App\Models\Modpack;
use App\Models\User;
use App\Services\CommitService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');

    $this->owner = User::factory()->create();
    $this->modpack = Modpack::create([
        'user_id' => $this->owner->id,
        'name' => 'Rollback Pack',
        'slug' => 'rollback-pack',
        'loader_type' => 'forge',
        'mc_version' => '1.20.1',
    ]);

    $this->tmpDir = sys_get_temp_dir().'/mineme-rollback-'.uniqid();
    File::ensureDirectoryExists($this->tmpDir);

    $this->file = function (string $name, string $content): string {
        $path = $this->tmpDir.'/'.$name;
        File::put($path, $content);

        return $path;
    };

    $service = app(CommitService::class);
    $this->good = $service->createCommit($this->modpack, [
        'mods/a.jar' => ($this->file)('a1', 'a-v1'),
        'config/x.toml' => ($this->file)('x1', 'x=1'),
    ], [], 'Good version');
    $this->bad = $service->createCommit($this->modpack->fresh(), [
        'mods/a.jar' => ($this->file)('a2', 'a-v2-broken'),
        'mods/b.jar' => ($this->file)('b1', 'b'),
    ], ['config/x.toml'], 'Broken update');
});

afterEach(function () {
    File::deleteDirectory($this->tmpDir);
});

function treeOf(string $commitId): array
{
    return CommitFile::where('commit_id', $commitId)->orderBy('file_path')->pluck('file_hash', 'file_path')->all();
}

it('rolls back by creating a new head commit whose tree equals the target commit', function () {
    $rollback = app(CommitService::class)->rollbackTo($this->modpack->fresh(), $this->good->id);

    expect($rollback->parent_id)->toBe($this->bad->id)
        ->and($rollback->message)->toContain($this->good->id)
        ->and($this->modpack->fresh()->head_commit_id)->toBe($rollback->id)
        ->and(treeOf($rollback->id))->toBe(treeOf($this->good->id))
        ->and(Commit::find($this->bad->id))->not->toBeNull(); // history is kept
});

it('makes the diff API move clients from the broken commit back to the good tree', function () {
    app(CommitService::class)->rollbackTo($this->modpack->fresh(), $this->good->id);

    $manifest = $this->getJson('/api/modpacks/rollback-pack/diff?current_commit='.$this->bad->id)->assertOk()->json();

    expect(collect($manifest['delete'])->pluck('path')->all())->toContain('mods/b.jar')
        ->and(collect($manifest['modify'])->pluck('path')->all())->toContain('mods/a.jar')
        ->and(collect($manifest['add'])->pluck('path')->all())->toContain('config/x.toml');
});

it('refuses to roll back to the commit that is already head', function () {
    app(CommitService::class)->rollbackTo($this->modpack->fresh(), $this->bad->id);
})->throws(NoChangesToCommitException::class);

it('refuses a commit that belongs to another modpack', function () {
    $other = Modpack::create(['user_id' => $this->owner->id, 'name' => 'Other', 'slug' => 'other', 'loader_type' => 'forge', 'mc_version' => '1.20.1']);
    $foreign = app(CommitService::class)->createCommit($other, ['z' => ($this->file)('z', 'z')], [], 'x');

    app(CommitService::class)->rollbackTo($this->modpack->fresh(), $foreign->id);
})->throws(ModelNotFoundException::class);

it('lets the owner roll back from the modpack page', function () {
    $this->actingAs($this->owner)
        ->post(route('modpacks.rollback', ['slug' => 'rollback-pack', 'commit' => $this->good->id]))
        ->assertRedirect(route('modpacks.show', 'rollback-pack'));

    expect(treeOf($this->modpack->fresh()->head_commit_id))->toBe(treeOf($this->good->id));
});

it('forbids other users from rolling back', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('modpacks.rollback', ['slug' => 'rollback-pack', 'commit' => $this->good->id]))
        ->assertForbidden();

    expect($this->modpack->fresh()->head_commit_id)->toBe($this->bad->id);
});

it('shows a rollback button on older versions only', function () {
    $this->actingAs($this->owner)
        ->get(route('modpacks.show', 'rollback-pack'))
        ->assertOk()
        ->assertSee('data-testid="rollback-'.$this->good->id.'"', false)
        ->assertDontSee('data-testid="rollback-'.$this->bad->id.'"', false);
});

it('lists history by parent chain even when commits share a timestamp', function () {
    $rolledBack = app(CommitService::class)->rollbackTo($this->modpack->fresh(), $this->good->id);
    Commit::query()->update(['created_at' => now()]);

    $this->actingAs($this->owner)
        ->get(route('modpacks.show', 'rollback-pack'))
        ->assertOk()
        ->assertSeeInOrder([$rolledBack->id, $this->bad->id, $this->good->id]);
});

it('never shows a commit time in the future', function () {
    Commit::query()->update(['created_at' => now()->addMinutes(5)]);

    $this->actingAs($this->owner)
        ->get(route('modpacks.show', 'rollback-pack'))
        ->assertOk()
        ->assertDontSee('from now');
});
