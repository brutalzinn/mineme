<?php

use App\Support\ModpackPath;

it('normalizes redundant separators and dot segments', function (string $input, string $expected) {
    expect(ModpackPath::normalize($input))->toBe($expected);
})->with([
    ['mods/a.jar', 'mods/a.jar'],
    ['./config//sub/./x.toml/', 'config/sub/x.toml'],
    ['  resourcepacks/p.zip ', 'resourcepacks/p.zip'],
]);

it('rejects paths that could escape the pack root', function (string $input) {
    ModpackPath::normalize($input);
})->throws(InvalidArgumentException::class)->with([
    '',
    '/etc/passwd',
    '../escape.txt',
    'mods/../../escape.txt',
    'C:/Windows/x.dll',
    'mods\\..\\x.jar',
    "mods/a\0.jar",
    './',
]);

it('rejects names containing a slash', function () {
    ModpackPath::name('a/b');
})->throws(InvalidArgumentException::class);

it('joins and splits paths', function () {
    expect(ModpackPath::join('', 'a.txt'))->toBe('a.txt')
        ->and(ModpackPath::join('config', 'sub/a.txt'))->toBe('config/sub/a.txt')
        ->and(ModpackPath::parent('config/sub/a.txt'))->toBe('config/sub')
        ->and(ModpackPath::parent('a.txt'))->toBe('')
        ->and(ModpackPath::basename('config/sub/a.txt'))->toBe('a.txt');
});
