<?php

namespace App\Exceptions;

use Exception;

/**
 * Thrown when a requested commit would produce a file tree identical to its
 * parent (net diff is completely empty). We refuse to create a no-op commit
 * rather than silently creating an empty history entry.
 */
class NoChangesToCommitException extends Exception
{
    public function __construct()
    {
        parent::__construct('Nothing changed - refusing to create an empty commit.');
    }
}
