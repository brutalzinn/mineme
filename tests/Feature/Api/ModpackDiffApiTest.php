<?php

use App\Models\Commit;
use App\Models\CommitFile;
use App\Models\FileBlob;
use App\Models\Modpack;
use App\Models\User;

function makeModpackWithOneCommit(): array
{
    $user = User::factory()->create();

    $modpack = Modpack::create([
        'user_id' => $user->id,
        'name' => 'Test Pack',
        'slug' => 'test-pack',
        'loader_type' => 'forge',
        'mc_version' => '1.20.1',
    ]);

    $blob = FileBlob::create([
        'hash' => sha1('hello world'),
        'size_bytes' => 11,
        'mime_type' => 'text/plain',
        'storage_path' => 'blobs/aa/aa00/'.sha1('hello world'),
    ]);

    $commit = Commit::create([
        'id' => substr(sha1('commit-1'), 0, 12),
        'modpack_id' => $modpack->id,
        'parent_id' => null,
        'message' => 'initial commit',
    ]);

    CommitFile::create([
        'commit_id' => $commit->id,
        'file_path' => 'mods/hello-mod.txt',
        'file_hash' => $blob->hash,
        'change_type' => 'added',
    ]);

    $modpack->update(['head_commit_id' => $commit->id]);

    return [$modpack, $commit, $blob];
}

it('returns the full add list on a fresh install (no current_commit)', function () {
    [$modpack, $commit] = makeModpackWithOneCommit();

    $response = $this->getJson("/api/modpacks/{$modpack->slug}/diff");

    $response->assertOk();
    $response->assertJsonPath('to_commit', $commit->id);
    $response->assertJsonPath('from_commit', null);
    $response->assertJsonCount(1, 'add');
    $response->assertJsonPath('add.0.path', 'mods/hello-mod.txt');
    $response->assertJsonCount(0, 'modify');
    $response->assertJsonCount(0, 'delete');
});

it('returns empty lists when the client is already at head', function () {
    [$modpack, $commit] = makeModpackWithOneCommit();

    $response = $this->getJson("/api/modpacks/{$modpack->slug}/diff?current_commit={$commit->id}");

    $response->assertOk();
    $response->assertJsonPath('from_commit', $commit->id);
    $response->assertJsonPath('to_commit', $commit->id);
    $response->assertJsonCount(0, 'add');
    $response->assertJsonCount(0, 'modify');
    $response->assertJsonCount(0, 'delete');
});

it('returns 409 unknown_commit for a commit hash that does not exist', function () {
    [$modpack] = makeModpackWithOneCommit();

    $response = $this->getJson('/api/modpacks/'.$modpack->slug.'/diff?current_commit=deadbeefdead');

    $response->assertStatus(409);
    $response->assertJson([
        'error' => 'unknown_commit',
        'action' => 'reset',
    ]);
});

it('returns 404 for an unknown modpack slug', function () {
    $response = $this->getJson('/api/modpacks/does-not-exist/diff');

    $response->assertStatus(404);
});

it('returns an empty manifest for a modpack without commits', function () {
    $modpack = Modpack::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'Empty Pack',
        'slug' => 'empty-pack',
        'loader_type' => 'forge',
        'mc_version' => '1.20.1',
    ]);

    $this->getJson("/api/modpacks/{$modpack->slug}/diff")
        ->assertOk()
        ->assertJsonPath('to_commit', null)
        ->assertJsonCount(0, 'add')
        ->assertJsonCount(0, 'modify')
        ->assertJsonCount(0, 'delete');
});
