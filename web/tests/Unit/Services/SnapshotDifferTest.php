<?php

use App\Services\SnapshotDiffer;

beforeEach(function () {
    $this->differ = new SnapshotDiffer;
});

it('treats an empty old snapshot as a fresh install where everything is added', function () {
    $old = [];
    $new = [
        'mods/foo.jar' => 'hash-foo',
        'mods/bar.jar' => 'hash-bar',
    ];

    $result = $this->differ->diff($old, $new);

    expect($result['add'])->toBe($new);
    expect($result['modify'])->toBe([]);
    expect($result['delete'])->toBe([]);
});

it('returns everything empty when old and new snapshots are identical', function () {
    $snapshot = [
        'mods/foo.jar' => 'hash-foo',
        'config/bar.cfg' => 'hash-bar',
    ];

    $result = $this->differ->diff($snapshot, $snapshot);

    expect($result['add'])->toBe([]);
    expect($result['modify'])->toBe([]);
    expect($result['delete'])->toBe([]);
});

it('detects a simple add, modify, and delete all at once', function () {
    $old = [
        'mods/stays-same.jar' => 'hash-unchanged',
        'mods/gets-modified.jar' => 'hash-old',
        'mods/gets-deleted.jar' => 'hash-deleted',
    ];

    $new = [
        'mods/stays-same.jar' => 'hash-unchanged',
        'mods/gets-modified.jar' => 'hash-new',
        'mods/gets-added.jar' => 'hash-added',
    ];

    $result = $this->differ->diff($old, $new);

    expect($result['add'])->toBe(['mods/gets-added.jar' => 'hash-added']);
    expect($result['modify'])->toBe(['mods/gets-modified.jar' => 'hash-new']);
    expect($result['delete'])->toBe(['mods/gets-deleted.jar' => 'hash-deleted']);
});

it('omits a path present in both old and new with the same hash from every list', function () {
    $old = ['mods/same.jar' => 'identical-hash'];
    $new = ['mods/same.jar' => 'identical-hash'];

    $result = $this->differ->diff($old, $new);

    expect($result['add'])->not->toHaveKey('mods/same.jar');
    expect($result['modify'])->not->toHaveKey('mods/same.jar');
    expect($result['delete'])->not->toHaveKey('mods/same.jar');

    expect($result['add'])->toBe([]);
    expect($result['modify'])->toBe([]);
    expect($result['delete'])->toBe([]);
});
