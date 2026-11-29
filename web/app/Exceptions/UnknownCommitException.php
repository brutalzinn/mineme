<?php

namespace App\Exceptions;

use Exception;

/**
 * Thrown when a client reports a `current_commit` hash that does not exist
 * for the modpack it's asking about. Typically means the client's local
 * state is stale/corrupt relative to the server (e.g. it was reset, or the
 * commit was pruned) and it should discard its local state and do a fresh
 * install.
 */
class UnknownCommitException extends Exception
{
    public function __construct(public readonly string $commitHash)
    {
        parent::__construct("Unknown commit [{$commitHash}].");
    }
}
