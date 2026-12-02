package com.mineme.sync.core;

import com.google.gson.Gson;
import com.google.gson.JsonSyntaxException;
import org.slf4j.Logger;

import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.io.ByteArrayOutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.net.URLEncoder;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.nio.file.StandardCopyOption;
import java.security.MessageDigest;
import java.security.NoSuchAlgorithmException;
import java.time.Duration;
import java.util.ArrayList;
import java.util.LinkedHashSet;
import java.util.List;
import java.util.Set;
import java.util.concurrent.CompletableFuture;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import java.util.concurrent.TimeUnit;
import java.util.concurrent.atomic.AtomicBoolean;
import java.util.concurrent.atomic.AtomicInteger;
import java.util.stream.Collectors;

/**
 * Pure Java 8 core engine for the modpack auto-sync vertical slice.
 *
 * Deliberately has no dependency on Forge/Minecraft classes (beyond the slf4j
 * {@link Logger} interface, which carries no runtime binding requirement at
 * compile time) so it can be exercised in plain unit tests. The Forge-specific
 * glue (event hook-up, {@code FMLPaths} resolution, config) lives in the
 * sibling {@code com.mineme.sync} package and simply calls into this class.
 */
public class ModpackSyncEngine {

    private static final Gson GSON = new Gson();
    private static final int DOWNLOAD_THREADS = 4;
    private static final long PROGRESS_REPORT_BYTES = 64 * 1024;
    private static final int HTTP_TIMEOUT_MS = (int) Duration.ofSeconds(30).toMillis();

    private final String apiBaseUrl;
    private final String modpackSlug;
    /** Root directory that manifest "path" entries (e.g. "mods/foo.jar") are resolved against. */
    private final Path gameDir;
    /** Where pack-state.json is read from / written to. */
    private final Path stateFile;
    private final Logger logger;
    private final SyncProgress progress;

    public ModpackSyncEngine(String apiBaseUrl, String modpackSlug, Path gameDir, Path stateFile, Logger logger) {
        this(apiBaseUrl, modpackSlug, gameDir, stateFile, logger, SyncProgress.INSTANCE);
    }

    ModpackSyncEngine(String apiBaseUrl, String modpackSlug, Path gameDir, Path stateFile, Logger logger,
            SyncProgress progress) {
        this.progress = progress;
        this.apiBaseUrl = stripTrailingSlash(SyncSettings.override(apiBaseUrl, SyncSettings.API_BASE_URL_PROPERTY));
        this.modpackSlug = SyncSettings.override(modpackSlug, SyncSettings.MODPACK_SLUG_PROPERTY);
        this.gameDir = gameDir;
        this.stateFile = stateFile;
        this.logger = logger;
    }

    private static String stripTrailingSlash(String url) {
        if (url != null && url.endsWith("/")) {
            return url.substring(0, url.length() - 1);
        }
        return url;
    }

    /**
     * Runs one full sync pass: fetch the diff, download adds/modifies in parallel,
     * delete removed files, verify hashes, and persist the new commit pointer.
     *
     * Never throws: any network or IO failure is logged and swallowed so that
     * mod/game startup is never blocked by sync problems ("offline-first").
     */
    public void sync() {
        if (isBlank(modpackSlug)) {
            logger.warn("[MineMe] No modpack configured; waiting for a pack link.");
            progress.needsLink("");
            return;
        }

        progress.checking("Checking for updates...");

        PackState localState = PackState.load(stateFile);
        String currentCommit = localState != null ? localState.commitId : null;
        Set<String> managedFiles = new LinkedHashSet<>(localState != null ? localState.filesOrEmpty() : new ArrayList<String>());
        Set<String> pendingDeletes = new LinkedHashSet<>();
        if (localState != null) {
            for (String path : localState.pendingDeletesOrEmpty()) {
                if (!tryDelete(path)) {
                    pendingDeletes.add(path);
                }
            }
        }
        boolean fullInstall = isBlank(currentCommit);

        ModpackManifest manifest;
        try {
            manifest = fetchDiff(currentCommit);
        } catch (UnknownCommitException e) {
            // Self-heal: the server no longer knows about our cached commit (e.g. the
            // backend's data was reset). Discard it and retry exactly once as a fresh
            // install, rather than getting permanently stuck on every future launch.
            logger.warn("[MineMe] Server does not recognize local commit {}; resetting and re-syncing from scratch. Cause: {}",
                    currentCommit, e.toString());
            progress.checking("Local state is stale; resetting and re-checking for updates...");
            try {
                manifest = fetchDiff(null);
                fullInstall = true;
            } catch (Exception retryFailure) {
                logger.warn("[MineMe] Retry after unknown-commit reset also failed; continuing offline. Cause: {}",
                        retryFailure.toString());
                progress.unreachable("Could not reach the modpack server at " + apiBaseUrl + ".");
                return;
            }
        } catch (Exception e) {
            logger.warn("[MineMe] Could not reach modpack sync server ({}); continuing offline. Cause: {}",
                    apiBaseUrl, e.toString());
            progress.unreachable(unreachableMessage(e));
            return;
        }

        if (manifest == null) {
            logger.warn("[MineMe] Modpack sync server returned an unparseable response; skipping sync.");
            progress.unreachable("The modpack server returned an unreadable response.");
            return;
        }

        List<ModpackManifest.FileEntry> toDownload = new java.util.ArrayList<>();
        toDownload.addAll(manifest.addOrEmpty());
        toDownload.addAll(manifest.modifyOrEmpty());
        List<ModpackManifest.DeleteEntry> toDelete = new ArrayList<>(manifest.deleteOrEmpty());
        Set<String> newManaged = new LinkedHashSet<>();
        if (fullInstall) {
            // A full install carries no delete list, so remove files we installed earlier that
            // the pack no longer contains. Only previously managed paths are touched.
            for (ModpackManifest.FileEntry entry : toDownload) {
                newManaged.add(entry.path);
            }
            for (String path : managedFiles) {
                if (!newManaged.contains(path) && !pendingDeletes.contains(path)) {
                    ModpackManifest.DeleteEntry stale = new ModpackManifest.DeleteEntry();
                    stale.path = path;
                    toDelete.add(stale);
                }
            }
        } else {
            newManaged.addAll(managedFiles);
            for (ModpackManifest.FileEntry entry : toDownload) {
                newManaged.add(entry.path);
            }
            for (ModpackManifest.DeleteEntry entry : toDelete) {
                newManaged.remove(entry.path);
            }
        }

        boolean anyChanges = !toDownload.isEmpty() || !toDelete.isEmpty();

        if (!anyChanges) {
            logger.info("[MineMe] Modpack already up to date (commit {}).", manifest.to_commit);
            // Still persist state in case this is the first run and from_commit was null.
            persistState(manifest, newManaged, pendingDeletes);
            progress.upToDate(manifest.to_commit);
            return;
        }

        for (ModpackManifest.FileEntry entry : manifest.addOrEmpty()) {
            progress.planDownload(entry.path, false, entry.size);
        }
        for (ModpackManifest.FileEntry entry : manifest.modifyOrEmpty()) {
            progress.planDownload(entry.path, true, entry.size);
        }
        for (ModpackManifest.DeleteEntry entry : toDelete) {
            if (!isBlank(entry.path)) {
                progress.planDelete(entry.path);
            }
        }

        // Deletions first, then downloads (order doesn't matter for correctness here,
        // but doing cheap deletes first gives fast feedback in the log).
        for (ModpackManifest.DeleteEntry entry : toDelete) {
            if (!deleteFile(entry) && resolveSafe(entry.path) != null) {
                pendingDeletes.add(entry.path);
            }
        }
        if (!pendingDeletes.isEmpty()) {
            logger.warn("[MineMe] {} file(s) could not be deleted now; will retry when Minecraft closes and on next launch.",
                    pendingDeletes.size());
            scheduleDeleteOnExit(pendingDeletes);
        }

        boolean allDownloadsOk = downloadAllInParallel(toDownload);

        if (!allDownloadsOk) {
            String msg = "One or more files failed hash verification or failed to download.";
            logger.error("[MineMe] {} Not updating local commit pointer; will retry the full diff next launch.", msg);
            progress.failed(msg);
            return;
        }

        persistState(manifest, newManaged, pendingDeletes);
        logger.info("[MineMe] Sync complete, commit {}.", manifest.to_commit);
        logger.info("[MineMe] Restart Minecraft to apply changes.");
        progress.changesApplied(manifest.to_commit);
    }

    private void persistState(ModpackManifest manifest, Set<String> files, Set<String> pendingDeletes) {
        try {
            new PackState(manifest.to_commit, modpackSlug, files, pendingDeletes).save(stateFile);
        } catch (IOException e) {
            logger.error("[MineMe] Failed to write pack-state.json: {}", e.toString());
        }
    }

    private static boolean isBlank(String value) {
        return value == null || value.trim().isEmpty();
    }

    private static HttpURLConnection open(String url) throws IOException {
        HttpURLConnection connection = (HttpURLConnection) new URL(url).openConnection();
        connection.setConnectTimeout(HTTP_TIMEOUT_MS);
        connection.setReadTimeout(HTTP_TIMEOUT_MS);
        connection.setRequestMethod("GET");
        connection.setRequestProperty("Accept", "application/json");
        return connection;
    }

    /** Reads the response body as UTF-8, using the error stream for non-2xx responses. */
    private static String readBody(HttpURLConnection connection, int status) throws IOException {
        InputStream stream = status / 100 == 2 ? connection.getInputStream() : connection.getErrorStream();
        if (stream == null) {
            return "";
        }
        try (InputStream in = stream) {
            ByteArrayOutputStream out = new ByteArrayOutputStream();
            byte[] buf = new byte[8192];
            int n;
            while ((n = in.read(buf)) != -1) {
                out.write(buf, 0, n);
            }
            return new String(out.toByteArray(), StandardCharsets.UTF_8);
        }
    }

    private String unreachableMessage(Exception e) {
        String message = e.getMessage();
        if (message != null && message.startsWith("Diff endpoint returned HTTP 404")) {
            return "Modpack '" + modpackSlug + "' was not found on " + apiBaseUrl + ".";
        }
        return "Could not reach the modpack server at " + apiBaseUrl + ".";
    }

    private ModpackManifest fetchDiff(String currentCommit) throws IOException {
        StringBuilder url = new StringBuilder(apiBaseUrl)
                .append("/api/modpacks/")
                .append(URLEncoder.encode(modpackSlug, "UTF-8"))
                .append("/diff");
        if (!isBlank(currentCommit)) {
            url.append("?current_commit=").append(URLEncoder.encode(currentCommit, "UTF-8"));
        }

        logger.info("[MineMe] Checking for modpack updates: {}", url);

        HttpURLConnection connection = open(url.toString());
        String body;
        int status;
        try {
            status = connection.getResponseCode();
            body = readBody(connection, status);
        } finally {
            connection.disconnect();
        }
        if (status == 409) {
            // Backend's way of saying "I've never heard of that commit id" - typically
            // because the backend's data was reset/migrated out from under us. This is
            // recoverable (retry as a fresh install), unlike a generic server error.
            throw new UnknownCommitException(
                    "Server does not recognize local commit '" + currentCommit + "': " + body);
        }
        if (status / 100 != 2) {
            throw new IOException("Diff endpoint returned HTTP " + status + ": " + body);
        }

        try {
            return GSON.fromJson(body, ModpackManifest.class);
        } catch (JsonSyntaxException e) {
            throw new IOException("Malformed JSON from diff endpoint", e);
        }
    }

    /** @return false when the file still exists afterwards (worth retrying later). */
    private boolean deleteFile(ModpackManifest.DeleteEntry entry) {
        if (isBlank(entry.path)) {
            return true;
        }
        progress.deleting(entry.path);
        Path target = resolveSafe(entry.path);
        if (target == null) {
            logger.error("[MineMe] Refusing to delete path outside game directory: {}", entry.path);
            progress.deleteFinished(entry.path, false);
            return false;
        }
        try {
            boolean deleted = Files.deleteIfExists(target);
            if (deleted) {
                logger.info("[MineMe] Deleting obsolete file: {}", entry.path);
            }
            pruneEmptyParents(target);
            progress.deleteFinished(entry.path, true);
            return true;
        } catch (IOException e) {
            logger.error("[MineMe] Failed to delete {}: {}", entry.path, e.toString());
            progress.deleteFinished(entry.path, false);
            return false;
        }
    }

    /** Silently retries a pending delete; true once the file is gone (or the path is unsafe and dropped). */
    private boolean tryDelete(String path) {
        Path target = isBlank(path) ? null : resolveSafe(path);
        if (target == null) {
            return true;
        }
        try {
            if (Files.deleteIfExists(target)) {
                logger.info("[MineMe] Deleted previously locked file: {}", path);
            }
            pruneEmptyParents(target);
            return true;
        } catch (IOException e) {
            return false;
        }
    }

    /**
     * Removes folders left empty by a delete, walking up to (never including) the game
     * directory. A folder deleted in MineMe arrives as deletes for each file under it, so
     * this is what makes the folder itself disappear. Folders holding anything else stay.
     */
    private void pruneEmptyParents(Path deleted) {
        Path root = gameDir.normalize();
        Path dir = deleted.getParent();
        while (dir != null && dir.startsWith(root) && !dir.equals(root)) {
            try (java.util.stream.Stream<Path> entries = Files.list(dir)) {
                if (entries.findAny().isPresent()) {
                    return;
                }
            } catch (IOException e) {
                return;
            }
            try {
                Files.delete(dir);
                logger.info("[MineMe] Removed empty folder: {}", root.relativize(dir));
            } catch (IOException e) {
                return;
            }
            dir = dir.getParent();
        }
    }

    private static final Set<Path> DELETE_ON_EXIT = new LinkedHashSet<>();
    private static boolean deleteOnExitHookRegistered;

    /**
     * Windows keeps loaded mod jars locked until the JVM exits, so hand the delete to a
     * detached cmd process that waits a few seconds after Minecraft closes.
     */
    private void scheduleDeleteOnExit(Set<String> paths) {
        if (!System.getProperty("os.name", "").toLowerCase(java.util.Locale.ROOT).contains("win")) {
            return;
        }
        synchronized (DELETE_ON_EXIT) {
            for (String path : paths) {
                Path target = resolveSafe(path);
                if (target != null) {
                    DELETE_ON_EXIT.add(target.toAbsolutePath());
                }
            }
            if (deleteOnExitHookRegistered) {
                return;
            }
            deleteOnExitHookRegistered = true;
        }
        Runtime.getRuntime().addShutdownHook(new Thread(() -> {
            StringBuilder cmd = new StringBuilder("ping -n 5 127.0.0.1 >nul");
            synchronized (DELETE_ON_EXIT) {
                for (Path target : DELETE_ON_EXIT) {
                    cmd.append(" & del /f /q \"").append(target.toString().replace("\"", "")).append('"');
                    // rmdir without /s only removes empty folders, so pruning stays safe.
                    Path root = gameDir.toAbsolutePath().normalize();
                    for (Path dir = target.getParent(); dir != null && dir.startsWith(root) && !dir.equals(root);
                            dir = dir.getParent()) {
                        cmd.append(" & rmdir \"").append(dir.toString().replace("\"", "")).append("\" 2>nul");
                    }
                }
            }
            try {
                new ProcessBuilder("cmd", "/c", cmd.toString()).start();
            } catch (IOException ignored) {
                // Next launch retries the pending deletes anyway.
            }
        }, "MineMe-delete-on-exit"));
    }

    /**
     * Downloads every entry using a small fixed-size thread pool, verifying each
     * file's SHA-1 before it is moved into place.
     *
     * @return true if every file downloaded and verified successfully.
     */
    private boolean downloadAllInParallel(List<ModpackManifest.FileEntry> entries) {
        int total = entries.size();
        AtomicInteger completed = new AtomicInteger(0);
        AtomicBoolean allOk = new AtomicBoolean(true);

        ExecutorService pool = Executors.newFixedThreadPool(DOWNLOAD_THREADS);
        try {
            List<CompletableFuture<Void>> futures = entries.stream()
                    .map(entry -> CompletableFuture.runAsync(() -> {
                        boolean ok;
                        try {
                            ok = downloadAndVerify(entry);
                        } catch (RuntimeException e) {
                            logger.error("[MineMe] Unexpected error downloading {}: {}", entry.path, e.toString());
                            ok = false;
                        }
                        progress.downloadFinished(entry.path, ok);
                        if (!ok) {
                            allOk.set(false);
                        }
                        int done = completed.incrementAndGet();
                        logger.info("[MineMe] Syncing modpack: downloading {} of {} ({})",
                                done, total, entry.path);
                    }, pool))
                    .collect(Collectors.toList());

            CompletableFuture.allOf(futures.toArray(new CompletableFuture[0])).join();
        } finally {
            pool.shutdown();
            try {
                if (!pool.awaitTermination(1, TimeUnit.MINUTES)) {
                    pool.shutdownNow();
                }
            } catch (InterruptedException e) {
                pool.shutdownNow();
                Thread.currentThread().interrupt();
            }
        }
        return allOk.get();
    }

    private boolean downloadAndVerify(ModpackManifest.FileEntry entry) {
        Path target = resolveSafe(entry.path);
        if (target == null) {
            logger.error("[MineMe] Refusing to write path outside game directory: {}", entry.path);
            return false;
        }

        Path tmp = target.resolveSibling(target.getFileName() + ".minemedownload");
        try {
            Files.createDirectories(target.getParent());

            HttpURLConnection connection = open(entry.url);
            try {
                int status = connection.getResponseCode();
                if (status / 100 != 2) {
                    logger.error("[MineMe] Failed to download {} (HTTP {})", entry.path, status);
                    return false;
                }

                progress.downloadStarted(entry.path, connection.getContentLengthLong());

                try (InputStream in = connection.getInputStream();
                        OutputStream out = Files.newOutputStream(tmp)) {
                    copyReportingProgress(in, out, entry.path);
                }
            } finally {
                connection.disconnect();
            }

            String actualHash = sha1Hex(tmp);
            if (!isBlank(entry.hash) && !entry.hash.equalsIgnoreCase(actualHash)) {
                logger.error("[MineMe] Hash mismatch for {}: expected {} but got {}. Discarding download.",
                        entry.path, entry.hash, actualHash);
                Files.deleteIfExists(tmp);
                return false;
            }

            Files.move(tmp, target, StandardCopyOption.REPLACE_EXISTING);
            return true;
        } catch (IOException e) {
            logger.error("[MineMe] Error downloading {}: {}", entry.path, e.toString());
            try {
                Files.deleteIfExists(tmp);
            } catch (IOException ignored) {
                // best effort cleanup
            }
            return false;
        }
    }

    /** Copies the stream, reporting received bytes to {@link SyncProgress} in ~64 KiB steps. */
    private void copyReportingProgress(InputStream in, OutputStream out, String path) throws IOException {
        byte[] buf = new byte[8192];
        long unreported = 0;
        int n;
        while ((n = in.read(buf)) != -1) {
            out.write(buf, 0, n);
            unreported += n;
            if (unreported >= PROGRESS_REPORT_BYTES) {
                progress.bytesReceived(path, unreported);
                unreported = 0;
            }
        }
        progress.bytesReceived(path, unreported);
    }

    /**
     * Resolves a manifest-provided relative path against the game directory,
     * rejecting anything that would escape it (e.g. "../../something").
     */
    private Path resolveSafe(String relativePath) {
        Path candidate = gameDir.resolve(relativePath).normalize();
        if (!candidate.startsWith(gameDir.normalize())) {
            return null;
        }
        return candidate;
    }

    static String sha1Hex(Path file) throws IOException {
        try {
            MessageDigest digest = MessageDigest.getInstance("SHA-1");
            try (InputStream in = Files.newInputStream(file)) {
                byte[] buf = new byte[8192];
                int n;
                while ((n = in.read(buf)) != -1) {
                    digest.update(buf, 0, n);
                }
            }
            byte[] hashBytes = digest.digest();
            StringBuilder sb = new StringBuilder(hashBytes.length * 2);
            for (byte b : hashBytes) {
                sb.append(Character.forDigit((b >> 4) & 0xF, 16));
                sb.append(Character.forDigit(b & 0xF, 16));
            }
            return sb.toString();
        } catch (NoSuchAlgorithmException e) {
            // SHA-1 is guaranteed to be available on every JVM implementation.
            throw new IllegalStateException(e);
        }
    }
}
