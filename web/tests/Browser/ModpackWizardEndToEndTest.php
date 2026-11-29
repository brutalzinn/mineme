<?php

use App\Models\Modpack;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;

/**
 * Real-browser run of task 1376: register, create a pack in the wizard by
 * uploading a folder with files under mods/ and config/, then check the sync
 * API (what the Forge mod calls on startup) serves that tree.
 */
test('a creator can register, publish a pack from a folder, and the sync API serves it', function () {
    $fixtureDir = __DIR__.'/fixtures/demo-pack';
    $expectedPaths = ['config/example.toml', 'config/sub/nested.json', 'mods/example-mod.jar'];

    $this->browse(function (Browser $browser) use ($fixtureDir) {
        $browser->visit('/register')
            ->type('#name', 'Dusk Creator')
            ->type('#email', 'dusk@example.com')
            ->type('#password', 'password123')
            ->type('#password_confirmation', 'password123')
            ->click('button[type=submit]')
            ->waitForText('Dusk Creator')
            ->visit('/modpacks/create')
            ->waitFor('#name')
            ->type('#name', 'Dusk E2E Pack')
            ->click('[data-testid=next-step-button]')
            ->waitFor('#coverImage')
            ->click('[data-testid=next-step-button]')
            ->waitFor('#mcVersion')
            ->click('[data-testid=next-step-button]')
            ->waitFor('input[value=forge]')
            ->click('[data-testid=next-step-button]')
            ->waitFor('[data-testid=files-step]')
            ->attach('input[webkitdirectory]', $fixtureDir)
            ->waitForTextIn('[data-testid=staged-count]', 'Staged files on server: 3', 20)
            ->click('[data-testid=next-step-button]')
            ->waitFor('[data-testid=publish-button]')
            ->click('[data-testid=publish-button]')
            ->waitForLocation('/modpacks/dusk-e2e-pack', 20);
    });

    $modpack = Modpack::where('slug', 'dusk-e2e-pack')->firstOrFail();
    expect($modpack->head_commit_id)->not->toBeNull();

    $response = $this->getJson('/api/modpacks/dusk-e2e-pack/diff')->assertOk();

    $added = collect($response->json('add'))->sortBy('path')->values();
    expect($added->pluck('path')->all())->toBe($expectedPaths);

    foreach ($added as $entry) {
        $fixtureHash = sha1_file($fixtureDir.'/'.$entry['path']);
        expect($entry['hash'])->toBe($fixtureHash);

        $blobPath = 'blobs/'.substr($fixtureHash, 0, 2).'/'.substr($fixtureHash, 2, 4).'/'.$fixtureHash;
        expect(sha1(Storage::disk('public')->get($blobPath)))->toBe($fixtureHash);
    }
});
