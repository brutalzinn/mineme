<?php

namespace App\Services;

/**
 * Pure, dependency-free diff algorithm between two file-tree snapshots.
 *
 * A snapshot is a flat map of `path => sha1 hash`. No Eloquent, no DB, no
 * filesystem access here — just array comparison. This is deliberately kept
 * free of any framework dependency so it can be reasoned about (and tested)
 * in complete isolation.
 */
class SnapshotDiffer
{
    /**
     * @param  array<string, string>  $old  path => hash, the "current" snapshot the client already has
     * @param  array<string, string>  $new  path => hash, the "target" snapshot the client should end up with
     * @return array{add: array<string, string>, modify: array<string, string>, delete: array<string, string>}
     */
    public function diff(array $old, array $new): array
    {
        $add = [];
        $modify = [];
        $delete = [];

        foreach ($new as $path => $hash) {
            if (! array_key_exists($path, $old)) {
                // Present in new, absent in old -> added.
                $add[$path] = $hash;
            } elseif ($old[$path] !== $hash) {
                // Present in both, hash differs -> modified.
                $modify[$path] = $hash;
            }
            // Present in both with the same hash -> unchanged, omitted entirely.
        }

        foreach ($old as $path => $hash) {
            if (! array_key_exists($path, $new)) {
                // Present in old, absent in new -> deleted.
                $delete[$path] = $hash;
            }
        }

        return [
            'add' => $add,
            'modify' => $modify,
            'delete' => $delete,
        ];
    }
}
