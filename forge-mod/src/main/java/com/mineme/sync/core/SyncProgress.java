package com.mineme.sync.core;

import java.util.concurrent.atomic.AtomicReference;

/**
 * Thread-safe shared snapshot of the current sync pass, so the (client-only)
 * GUI can poll what {@link ModpackSyncEngine} is doing without the two being
 * coupled to each other. The engine stays pure Java / Forge-agnostic; the GUI
 * just reads this holder every frame.
 *
 * One process-wide instance is held in {@link #INSTANCE}; a fresh snapshot
 * {@link Snapshot} is swapped in atomically on every state change.
 */
public final class SyncProgress {

    public static final SyncProgress INSTANCE = new SyncProgress();

    public enum Phase {
        /** Nothing has happened yet / not started. */
        IDLE,
        /** Calling the diff endpoint. */
        CHECKING,
        /** Downloading added/modified files. */
        DOWNLOADING,
        /** Deleting obsolete files. */
        DELETING,
        /** Diff had nothing to add/modify/delete. */
        UP_TO_DATE,
        /** Diff was applied successfully and changed at least one file. */
        CHANGES_APPLIED,
        /** Sync could not complete (offline, bad response, hash mismatch, etc.). */
        FAILED
    }

    public record Snapshot(
            Phase phase,
            int currentFileIndex,
            int totalFiles,
            String currentFileName,
            String statusMessage,
            String commitId) {

        static Snapshot initial() {
            return new Snapshot(Phase.IDLE, 0, 0, null, "", null);
        }
    }

    private final AtomicReference<Snapshot> current = new AtomicReference<>(Snapshot.initial());

    private SyncProgress() {
    }

    public Snapshot get() {
        return current.get();
    }

    public void checking(String statusMessage) {
        set(new Snapshot(Phase.CHECKING, 0, 0, null, statusMessage, null));
    }

    public void downloading(int currentFileIndex, int totalFiles, String currentFileName) {
        String message = currentFileName == null
                ? "Downloading 0 of " + totalFiles + "..."
                : "Downloading " + currentFileIndex + " of " + totalFiles + ": " + currentFileName;
        set(new Snapshot(Phase.DOWNLOADING, currentFileIndex, totalFiles, currentFileName, message, null));
    }

    public void deleting(String statusMessage) {
        set(new Snapshot(Phase.DELETING, 0, 0, null, statusMessage, null));
    }

    public void upToDate(String commitId) {
        set(new Snapshot(Phase.UP_TO_DATE, 0, 0, null, "Modpack already up to date.", commitId));
    }

    public void changesApplied(String commitId) {
        set(new Snapshot(Phase.CHANGES_APPLIED, 0, 0, null,
                "Modpack updated! Restart to apply changes.", commitId));
    }

    public void failed(String statusMessage) {
        set(new Snapshot(Phase.FAILED, 0, 0, null, statusMessage, null));
    }

    private void set(Snapshot snapshot) {
        current.set(snapshot);
    }
}
