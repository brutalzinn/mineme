package com.mineme.sync.core;

import java.util.ArrayList;
import java.util.Collections;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;

/**
 * Thread-safe shared state of the current sync pass, so the (client-only)
 * GUI can poll what {@link ModpackSyncEngine} is doing without the two being
 * coupled to each other. The engine stays pure Java / Forge-agnostic; the GUI
 * just calls {@link #get()} every frame and receives an immutable
 * {@link Snapshot}.
 *
 * Besides the overall phase it tracks every file of the pass (what is done to
 * it, whether it is pending, in progress, done or failed, and how many bytes
 * have been received), so the screen can show per-file and overall byte
 * progress, "N of M files", and a summary when the pass ends.
 *
 * One process-wide instance is held in {@link #INSTANCE}; tests create their
 * own through the package-private constructor.
 */
public final class SyncProgress {

    public static final SyncProgress INSTANCE = new SyncProgress();

    public enum Phase {
        /** Nothing has happened yet / not started. */
        IDLE,
        /** No server configured: waiting for the player to paste a pack link. */
        NEEDS_LINK,
        /** The server could not be reached or didn't answer with a diff; no file was touched. */
        UNREACHABLE,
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

    /** What the sync does to a file. */
    public enum Action {
        /** New file, downloaded. */
        ADD,
        /** Existing file replaced by a downloaded one. */
        REPLACE,
        /** Obsolete file removed. */
        DELETE
    }

    public enum FileStatus {
        PENDING,
        IN_PROGRESS,
        DONE,
        FAILED
    }

    /** Immutable view of one file's progress. */
    public static final class FileProgress {
        private final String path;
        private final Action action;
        private final FileStatus status;
        private final long bytesDone;
        private final long bytesTotal;

        public FileProgress(String path, Action action, FileStatus status, long bytesDone, long bytesTotal) {
            this.path = path;
            this.action = action;
            this.status = status;
            this.bytesDone = bytesDone;
            this.bytesTotal = bytesTotal;
        }

        public String path() {
            return path;
        }

        public Action action() {
            return action;
        }

        public FileStatus status() {
            return status;
        }

        public long bytesDone() {
            return bytesDone;
        }

        public long bytesTotal() {
            return bytesTotal;
        }

        /** Fraction 0..1 for this file; unknown sizes count as 0 until done. */
        public double fraction() {
            if (status == FileStatus.DONE) {
                return 1.0;
            }
            if (bytesTotal <= 0) {
                return 0.0;
            }
            return Math.min(1.0, bytesDone / (double) bytesTotal);
        }
    }

    public static final class Snapshot {
        private final Phase phase;
        private final String statusMessage;
        private final String commitId;
        private final List<FileProgress> files;
        private final String currentFileName;

        public Snapshot(Phase phase, String statusMessage, String commitId, List<FileProgress> files,
                String currentFileName) {
            this.phase = phase;
            this.statusMessage = statusMessage;
            this.commitId = commitId;
            this.files = files;
            this.currentFileName = currentFileName;
        }

        public Phase phase() {
            return phase;
        }

        public String statusMessage() {
            return statusMessage;
        }

        public String commitId() {
            return commitId;
        }

        public List<FileProgress> files() {
            return files;
        }

        public String currentFileName() {
            return currentFileName;
        }

        public int totalFiles() {
            return files.size();
        }

        /** Files that finished, successfully or not. */
        public int finishedFiles() {
            return (int) files.stream()
                    .filter(f -> f.status() == FileStatus.DONE || f.status() == FileStatus.FAILED)
                    .count();
        }

        public int count(Action action, FileStatus status) {
            return (int) files.stream()
                    .filter(f -> f.action() == action && f.status() == status)
                    .count();
        }

        public int failedFiles() {
            return (int) files.stream().filter(f -> f.status() == FileStatus.FAILED).count();
        }

        /** Bytes received so far across all downloads. */
        public long bytesDone() {
            return files.stream().filter(f -> f.action() != Action.DELETE).mapToLong(FileProgress::bytesDone).sum();
        }

        /** Expected bytes across all downloads (sizes from the manifest or Content-Length). */
        public long bytesTotal() {
            return files.stream().filter(f -> f.action() != Action.DELETE).mapToLong(FileProgress::bytesTotal).sum();
        }

        /**
         * Overall fraction 0..1. Uses bytes when every download has a known size,
         * otherwise falls back to finished file count.
         */
        public double overallFraction() {
            if (files.isEmpty()) {
                return 0.0;
            }
            boolean allSizesKnown = files.stream()
                    .filter(f -> f.action() != Action.DELETE)
                    .allMatch(f -> f.bytesTotal() > 0);
            long total = bytesTotal();
            boolean hasDownloads = files.stream().anyMatch(f -> f.action() != Action.DELETE);
            if (hasDownloads && allSizesKnown && total > 0) {
                return Math.min(1.0, bytesDone() / (double) total);
            }
            return finishedFiles() / (double) files.size();
        }

        static Snapshot initial() {
            return new Snapshot(Phase.IDLE, "", null, Collections.<FileProgress>emptyList(), null);
        }
    }

    private static final class MutableFile {
        final String path;
        final Action action;
        FileStatus status = FileStatus.PENDING;
        long bytesDone;
        long bytesTotal;

        MutableFile(String path, Action action, long bytesTotal) {
            this.path = path;
            this.action = action;
            this.bytesTotal = Math.max(0, bytesTotal);
        }

        FileProgress freeze() {
            return new FileProgress(path, action, status, bytesDone, bytesTotal);
        }
    }

    private final Map<String, MutableFile> files = new LinkedHashMap<>();
    private Phase phase = Phase.IDLE;
    private String statusMessage = "";
    private String commitId;
    private String currentFileName;
    private volatile Snapshot snapshot = Snapshot.initial();

    SyncProgress() {
    }

    public Snapshot get() {
        return snapshot;
    }

    /** Starts a new pass: clears the file list. */
    public synchronized void checking(String statusMessage) {
        files.clear();
        currentFileName = null;
        commitId = null;
        phase = Phase.CHECKING;
        this.statusMessage = statusMessage;
        publish();
    }

    /** Registers a file to download, with its expected size (0 when unknown). */
    public synchronized void planDownload(String path, boolean replacesExisting, long expectedBytes) {
        files.put(path, new MutableFile(path, replacesExisting ? Action.REPLACE : Action.ADD, expectedBytes));
        publish();
    }

    /** Registers an obsolete file to delete. */
    public synchronized void planDelete(String path) {
        files.put(path, new MutableFile(path, Action.DELETE, 0));
        publish();
    }

    public synchronized void deleting(String path) {
        phase = Phase.DELETING;
        MutableFile file = files.get(path);
        if (file != null) {
            file.status = FileStatus.IN_PROGRESS;
        }
        currentFileName = path;
        statusMessage = "Deleting " + path;
        publish();
    }

    public synchronized void deleteFinished(String path, boolean ok) {
        finish(path, ok);
    }

    /**
     * Marks a download as started. A positive {@code contentLength} (from the
     * HTTP response) overrides the manifest size.
     */
    public synchronized void downloadStarted(String path, long contentLength) {
        phase = Phase.DOWNLOADING;
        MutableFile file = files.get(path);
        if (file != null) {
            file.status = FileStatus.IN_PROGRESS;
            file.bytesDone = 0;
            if (contentLength > 0) {
                file.bytesTotal = contentLength;
            }
        }
        currentFileName = path;
        statusMessage = downloadMessage();
        publish();
    }

    /** Adds {@code bytes} received for a file. */
    public synchronized void bytesReceived(String path, long bytes) {
        MutableFile file = files.get(path);
        if (file == null || bytes <= 0) {
            return;
        }
        file.bytesDone += bytes;
        if (file.bytesTotal > 0 && file.bytesDone > file.bytesTotal) {
            file.bytesTotal = file.bytesDone;
        }
        publish();
    }

    public synchronized void downloadFinished(String path, boolean ok) {
        MutableFile file = files.get(path);
        if (file != null && ok && file.bytesTotal <= 0) {
            file.bytesTotal = file.bytesDone;
        }
        finish(path, ok);
        if (phase == Phase.DOWNLOADING) {
            statusMessage = downloadMessage();
            publish();
        }
    }

    public synchronized void upToDate(String commitId) {
        end(Phase.UP_TO_DATE, "Modpack already up to date.", commitId);
    }

    public synchronized void changesApplied(String commitId) {
        end(Phase.CHANGES_APPLIED, "Modpack updated! Restart to apply changes.", commitId);
    }

    /** Waiting for a pack link; {@code statusMessage} explains why (may be empty). */
    public synchronized void needsLink(String statusMessage) {
        files.clear();
        end(Phase.NEEDS_LINK, statusMessage == null ? "" : statusMessage, null);
    }

    /** The diff could not be fetched, before any file was touched. */
    public synchronized void unreachable(String statusMessage) {
        files.clear();
        end(Phase.UNREACHABLE, statusMessage, null);
    }

    public synchronized void failed(String statusMessage) {
        end(Phase.FAILED, statusMessage, null);
    }

    private void end(Phase endPhase, String message, String endCommitId) {
        phase = endPhase;
        statusMessage = message;
        commitId = endCommitId;
        currentFileName = null;
        publish();
    }

    private void finish(String path, boolean ok) {
        MutableFile file = files.get(path);
        if (file != null) {
            file.status = ok ? FileStatus.DONE : FileStatus.FAILED;
        }
        publish();
    }

    private String downloadMessage() {
        int downloads = 0;
        int finished = 0;
        for (MutableFile file : files.values()) {
            if (file.action != Action.DELETE) {
                downloads++;
                if (file.status == FileStatus.DONE || file.status == FileStatus.FAILED) {
                    finished++;
                }
            }
        }
        return "Downloading " + finished + " of " + downloads + " files";
    }

    private void publish() {
        List<FileProgress> frozen = new ArrayList<>(files.size());
        for (MutableFile file : files.values()) {
            frozen.add(file.freeze());
        }
        snapshot = new Snapshot(phase, statusMessage, commitId, Collections.unmodifiableList(frozen), currentFileName);
    }
}
