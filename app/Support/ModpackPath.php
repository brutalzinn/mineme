<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Validation and normalization for modpack-relative file paths coming from
 * user input (uploads, renames, moves, new folder names, zip entries).
 *
 * Paths are arbitrary ("config/x.toml", "resourcepacks/a.zip", ...) but must
 * always stay inside the pack: no absolute paths, drive letters, backslashes,
 * NUL bytes or ".." segments. Pure PHP, no framework dependencies.
 */
class ModpackPath
{
    /**
     * Normalize a relative path ("./a//b/" => "a/b").
     *
     * @throws InvalidArgumentException when the path is empty or escapes the pack root
     */
    public static function normalize(string $path): string
    {
        $path = trim($path);

        if ($path === '') {
            throw new InvalidArgumentException('Path cannot be empty.');
        }

        if (str_contains($path, "\0") || str_contains($path, '\\')) {
            throw new InvalidArgumentException("Invalid characters in path [{$path}].");
        }

        if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path) === 1) {
            throw new InvalidArgumentException("Path must be relative [{$path}].");
        }

        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                throw new InvalidArgumentException("Path cannot contain '..' [{$path}].");
            }

            $segments[] = $segment;
        }

        if ($segments === []) {
            throw new InvalidArgumentException('Path cannot be empty.');
        }

        return implode('/', $segments);
    }

    /**
     * Validate a single file or folder name (no slashes).
     *
     * @throws InvalidArgumentException
     */
    public static function name(string $name): string
    {
        $name = trim($name);

        if (str_contains($name, '/')) {
            throw new InvalidArgumentException('A name cannot contain "/".');
        }

        return self::normalize($name);
    }

    /**
     * Join a folder ('' for the root) and a relative path, normalizing the result.
     */
    public static function join(string $folder, string $relative): string
    {
        return self::normalize($folder === '' ? $relative : $folder.'/'.$relative);
    }

    public static function parent(string $path): string
    {
        $position = strrpos($path, '/');

        return $position === false ? '' : substr($path, 0, $position);
    }

    public static function basename(string $path): string
    {
        $position = strrpos($path, '/');

        return $position === false ? $path : substr($path, $position + 1);
    }
}
