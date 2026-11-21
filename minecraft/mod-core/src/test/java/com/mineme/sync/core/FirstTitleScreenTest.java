package com.mineme.sync.core;

import org.junit.jupiter.api.Test;

import static org.junit.jupiter.api.Assertions.assertFalse;
import static org.junit.jupiter.api.Assertions.assertTrue;

class FirstTitleScreenTest {

    @Test
    void onlyTheFirstTitleScreenIsSwappedForTheSyncScreen() {
        FirstTitleScreen latch = new FirstTitleScreen();

        assertTrue(latch.claim(SyncProgress.Phase.CHECKING));
        assertFalse(latch.claim(SyncProgress.Phase.CHECKING));
    }

    @Test
    void aFinishedSyncStillUsesUpTheFirstTitleScreen() {
        FirstTitleScreen latch = new FirstTitleScreen();

        assertFalse(latch.claim(SyncProgress.Phase.UP_TO_DATE));
        assertFalse(latch.claim(SyncProgress.Phase.CHECKING));
    }
}
