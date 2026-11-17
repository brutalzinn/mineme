<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\GenerateSignedUploadUrl;

/**
 * Real mod jars are often larger than Livewire's default 12 MB temporary
 * upload limit, which made the modpack pickers silently fail.
 */
it('accepts a modpack file larger than 12 MB through the Livewire upload endpoint', function () {
    Storage::fake('tmp-for-tests');

    $response = $this->actingAs(User::factory()->create())
        ->post(app(GenerateSignedUploadUrl::class)->forLocal(), [
            'files' => [UploadedFile::fake()->create('mods/big-mod.jar', 50 * 1024)],
        ], ['Accept' => 'application/json']);

    $response->assertOk()->assertJsonCount(1, 'paths');
});

it('still rejects files above the 300 MB cap', function () {
    Storage::fake('tmp-for-tests');

    $this->actingAs(User::factory()->create())
        ->post(app(GenerateSignedUploadUrl::class)->forLocal(), [
            'files' => [UploadedFile::fake()->create('huge.jar', 301 * 1024)],
        ], ['Accept' => 'application/json'])
        ->assertStatus(422);
});
