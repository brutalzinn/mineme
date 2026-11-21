package com.mineme.sync.core;

import java.io.IOException;

/**
 * Thrown by {@link ModpackSyncEngine#fetchDiff} when the backend responds with
 * HTTP 409 to a {@code current_commit} the server no longer recognizes
 * (e.g. the backend's data was reset/migrated and the client's locally
 * cached commit id is now orphaned/stale).
 *
 * This is distinguished from a generic {@link IOException} so {@code sync()}
 * can self-heal (discard the bad local commit and retry as a fresh install)
 * instead of treating it the same as "server unreachable" and giving up
 * forever.
 */
public class UnknownCommitException extends IOException {

    public UnknownCommitException(String message) {
        super(message);
    }
}
