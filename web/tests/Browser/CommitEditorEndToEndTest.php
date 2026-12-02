<?php

use App\Models\Modpack;
use App\Models\User;
use App\Services\CommitService;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;

/**
 * Real-browser run of task 1377: starting from a pack built from the
 * demo-pack fixture, the owner deletes one file and uploads a folder that
 * replaces one file and adds another in the CommitEditor, publishes, and the
 * sync API returns exactly those three changes to a client on the old commit.
 */
test('an owner can add, replace, and delete files in the editor and the sync API serves the diff', function () {
    $baseFixtureDir = __DIR__.'/fixtures/demo-pack';
    $editFixtureDir = __DIR__.'/fixtures/edit-pack';

    $user = User::factory()->create();
    $modpack = Modpack::create([
        'user_id' => $user->id,
        'name' => 'Dusk Edit Pack',
        'slug' => 'dusk-edit-pack',
        'loader_type' => 'forge',
        'mc_version' => '1.20.1',
    ]);

    $baseFiles = collect(['config/example.toml', 'config/sub/nested.json', 'mods/example-mod.jar'])
        ->mapWithKeys(fn (string $path) => [$path => $baseFixtureDir.'/'.$path])
        ->all();
    $baseCommit = app(CommitService::class)->createCommit($modpack, $baseFiles, [], 'Initial');

    $this->browse(function (Browser $browser) use ($user, $editFixtureDir) {
        $browser->loginAs($user)
            ->visit('/modpacks/dusk-edit-pack/edit')
            ->waitFor('[data-testid=current-files-list]')
            ->click('[data-testid=tree-folder][data-path="config"]')
            ->waitFor('[data-testid=current-file-row][data-path="config/example.toml"]')
            ->click('[data-testid=current-file-row][data-path="config/example.toml"] [data-testid=toggle-delete-button]')
            ->acceptDialog()
            ->waitForTextIn('[data-testid=pending-changes-summary]', '1 deleted')
            ->click('[data-testid=tree-folder][data-path=""]')
            ->waitFor('[data-testid=folder-row][data-path="mods"]')
            ->attach('input[webkitdirectory]', $editFixtureDir)
            ->waitForTextIn('[data-testid=pending-changes-summary]', '1 added', 20)
            ->type('#message', 'Replace example mod, add new mod, drop example config')
            ->type('[data-testid=commit-message]', 'Replace and add files')
            ->click('[data-testid=publish-button]')
            ->waitForLocation('/modpacks/dusk-edit-pack', 20);
    });

    $modpack->refresh();
    expect($modpack->head_commit_id)->not->toBe($baseCommit->id);

    $response = $this->getJson('/api/modpacks/dusk-edit-pack/diff?current_commit='.$baseCommit->id)->assertOk();

    expect(collect($response->json('add'))->pluck('path')->all())->toBe(['mods/new-mod.jar'])
        ->and(collect($response->json('modify'))->pluck('path')->all())->toBe(['mods/example-mod.jar'])
        ->and(collect($response->json('delete'))->pluck('path')->all())->toBe(['config/example.toml']);

    foreach ([...$response->json('add'), ...$response->json('modify')] as $entry) {
        $fixtureHash = sha1_file($editFixtureDir.'/'.$entry['path']);
        expect($entry['hash'])->toBe($fixtureHash);

        $blobPath = 'blobs/'.substr($fixtureHash, 0, 2).'/'.substr($fixtureHash, 2, 4).'/'.$fixtureHash;
        expect(sha1(Storage::disk('public')->get($blobPath)))->toBe($fixtureHash);
    }
});
