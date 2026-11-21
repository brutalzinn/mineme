<?php

use App\Models\Commit;
use App\Models\Modpack;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
});

it('seeds demo-pack with one commit and is idempotent', function () {
    $this->artisan('app:seed-demo-modpack')->assertSuccessful();

    $modpack = Modpack::where('slug', 'demo-pack')->firstOrFail();
    $headId = $modpack->head_commit_id;
    expect($headId)->not->toBeNull()
        ->and(Commit::count())->toBe(1);

    $this->artisan('app:seed-demo-modpack')->assertSuccessful();

    expect($modpack->fresh()->head_commit_id)->toBe($headId)
        ->and(Commit::count())->toBe(1);
});

it('advances demo-pack so clients get an incremental diff', function () {
    $this->artisan('app:seed-demo-modpack')->assertSuccessful();
    $seedId = Modpack::where('slug', 'demo-pack')->value('head_commit_id');

    $this->artisan('app:create-demo-commit', ['action' => 'update'])->assertSuccessful();
    $updateId = Modpack::where('slug', 'demo-pack')->value('head_commit_id');

    expect(Commit::find($updateId)->parent_id)->toBe($seedId);
    $this->getJson("/api/modpacks/demo-pack/diff?current_commit={$seedId}")
        ->assertOk()
        ->assertJsonPath('from_commit', $seedId)
        ->assertJsonPath('to_commit', $updateId)
        ->assertJsonPath('modify.0.path', 'mods/hello-mod.txt')
        ->assertJsonCount(2, 'add')
        ->assertJsonCount(0, 'delete');

    $this->artisan('app:create-demo-commit', ['action' => 'remove'])->assertSuccessful();
    $removeId = Modpack::where('slug', 'demo-pack')->value('head_commit_id');

    expect(Commit::find($removeId)->parent_id)->toBe($updateId);
    $this->getJson("/api/modpacks/demo-pack/diff?current_commit={$updateId}")
        ->assertOk()
        ->assertJsonCount(0, 'add')
        ->assertJsonCount(0, 'modify')
        ->assertJsonPath('delete', [['path' => 'mods/to-be-deleted.txt']]);
});

it('refuses to create a demo commit before demo-pack is seeded', function () {
    $this->artisan('app:create-demo-commit', ['action' => 'update'])->assertFailed();

    expect(Commit::count())->toBe(0);
});

it('does not create an empty commit when nothing changed', function () {
    $this->artisan('app:seed-demo-modpack')->assertSuccessful();
    $this->artisan('app:create-demo-commit', ['action' => 'update'])->assertSuccessful();

    $this->artisan('app:create-demo-commit', ['action' => 'update'])->assertFailed();

    expect(Commit::count())->toBe(2);
});
