package com.mineme.sync.core;

import java.util.concurrent.atomic.AtomicBoolean;

/**
 * Decides, once per game session, whether the first title screen is swapped
 * for the sync screen. Every loader's title-screen hook calls {@link #claim}
 * and only does the version-specific {@code instanceof}/{@code setScreen}.
 */
public final class FirstTitleScreen {

    public static final FirstTitleScreen INSTANCE = new FirstTitleScreen();

    private final AtomicBoolean seen = new AtomicBoolean(false);

    FirstTitleScreen() {
    }

    /**
     * Call when a title screen is about to open. True only for the first one
     * of the session, and only if the sync screen is worth showing; later
     * title screens (e.g. after leaving a world) always return false.
     */
    public boolean claim(SyncProgress.Phase phase) {
        return seen.compareAndSet(false, true) && SyncScreenModel.shouldShowSyncScreen(phase);
    }
}
