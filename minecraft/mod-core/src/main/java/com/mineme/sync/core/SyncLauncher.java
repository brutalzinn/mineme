package com.mineme.sync.core;

import org.slf4j.Logger;

import java.io.IOException;
import java.nio.file.Files;
import java.nio.file.Path;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/**
 * Starts sync passes for every loader. At startup it resolves the server
 * ({@link SyncSettings#resolve}); with none it waits in
 * {@link SyncProgress.Phase#NEEDS_LINK} until the sync screen calls
 * {@link #submitLink} with the pack link the player pasted.
 *
 * Sync runs on one daemon thread, so it never blocks or crashes startup.
 */
public final class SyncLauncher {

    /**
     * System property that pastes a pack link at startup, exactly as the form's
     * Save would (validated, saved to server.json). Used by automated game runs.
     */
    public static final String PACK_LINK_PROPERTY = "mineme.packLink";

    public static final SyncLauncher INSTANCE = new SyncLauncher(SyncProgress.INSTANCE);

    private final SyncProgress progress;
    private final ExecutorService thread = Executors.newSingleThreadExecutor(r -> {
        Thread t = new Thread(r, "mineme-modpack-sync");
        t.setDaemon(true);
        return t;
    });

    private Path gameDir;
    private Path configDir;
    private Logger logger;
    private volatile PackLink current;

    SyncLauncher(SyncProgress progress) {
        this.progress = progress;
    }

    /**
     * Call once from loader setup with the loader's config values (blank when
     * unset). {@code configDir} is the game's {@code config/} directory.
     */
    public synchronized void init(Path gameDir, Path configDir, String configuredUrl, String configuredSlug,
            Logger logger) {
        this.gameDir = gameDir;
        this.configDir = configDir;
        this.logger = logger;
        String pasted = System.getProperty(PACK_LINK_PROPERTY);
        if (pasted != null && !pasted.trim().isEmpty()) {
            String error = submitLink(pasted);
            if (error == null) {
                return;
            }
            logger.warn("[MineMe] Ignoring -D{}: {}", PACK_LINK_PROPERTY, error);
        }
        current = SyncSettings.resolve(configuredUrl, configuredSlug, SavedServer.load(serverFile()));
        if (current == null) {
            logger.info("[MineMe] No modpack configured; the sync screen will ask for a pack link.");
            progress.needsLink("");
            return;
        }
        logger.info("[MineMe] Scheduling background modpack sync for {}.", current.toLink());
        start();
    }

    /** The link in use (to pre-fill the input), or empty. */
    public String currentLink() {
        PackLink link = current;
        return link == null ? "" : link.toLink();
    }

    /**
     * Saves the pasted link to {@code config/mineme/server.json} and starts a
     * sync from it. Returns a message for the player when the link is invalid,
     * otherwise null (the phase is then already {@code CHECKING}).
     */
    public synchronized String submitLink(String raw) {
        PackLink link = PackLink.parse(raw);
        if (link == null) {
            return PackLink.INVALID;
        }
        if (gameDir == null) {
            return "MineMe has not finished loading yet; try again.";
        }
        try {
            SavedServer.save(serverFile(), link);
        } catch (IOException e) {
            logger.warn("[MineMe] Could not save {}; using the link for this session only. Cause: {}",
                    serverFile(), e.toString());
        }
        if (current == null || !current.toLink().equals(link.toLink())) {
            // The local commit belongs to the old pack.
            try {
                Files.deleteIfExists(stateFile());
            } catch (IOException e) {
                logger.warn("[MineMe] Could not reset {}: {}", stateFile(), e.toString());
            }
        }
        current = link;
        logger.info("[MineMe] Pack link saved: {}", link.toLink());
        progress.checking("Checking for updates...");
        start();
        return null;
    }

    private void start() {
        final ModpackSyncEngine engine = new ModpackSyncEngine(current.apiBaseUrl(), current.slug(), gameDir,
                stateFile(), logger, progress);
        thread.submit(() -> {
            try {
                engine.sync();
            } catch (Exception e) {
                logger.error("[MineMe] Unexpected error during modpack sync; continuing without blocking game startup.", e);
                progress.failed("Unexpected error during modpack sync.");
            }
        });
    }

    Path serverFile() {
        return configDir.resolve("mineme").resolve("server.json");
    }

    private Path stateFile() {
        return configDir.resolve("mineme").resolve("pack-state.json");
    }
}
