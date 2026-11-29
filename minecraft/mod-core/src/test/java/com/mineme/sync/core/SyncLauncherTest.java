package com.mineme.sync.core;

import org.junit.jupiter.api.Test;
import org.junit.jupiter.api.io.TempDir;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;

import java.nio.file.Files;
import java.nio.file.Path;

import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertFalse;
import static org.junit.jupiter.api.Assertions.assertNull;

class SyncLauncherTest {

    private static final Logger LOGGER = LoggerFactory.getLogger(SyncLauncherTest.class);

    @TempDir
    Path gameDir;

    private final SyncProgress progress = new SyncProgress();
    private final SyncLauncher launcher = new SyncLauncher(progress);

    @Test
    void asksForALinkWhenNothingIsConfigured() {
        launcher.init(gameDir, gameDir.resolve("config"), "", "", LOGGER);

        assertEquals(SyncProgress.Phase.NEEDS_LINK, progress.get().phase());
        assertEquals("", launcher.currentLink());
    }

    @Test
    void rejectsAnInvalidLinkWithoutSavingIt() {
        launcher.init(gameDir, gameDir.resolve("config"), "", "", LOGGER);

        assertEquals(PackLink.INVALID, launcher.submitLink("demo-pack"));
        assertFalse(Files.exists(launcher.serverFile()));
        assertEquals(SyncProgress.Phase.NEEDS_LINK, progress.get().phase());
    }

    @Test
    void savesAValidLinkResetsTheOldPackStateAndStartsSyncing() throws Exception {
        Path config = gameDir.resolve("config");
        new PackState("c1", "old-pack").save(config.resolve("mineme/pack-state.json"));
        launcher.init(gameDir, config, "", "", LOGGER);

        assertNull(launcher.submitLink("http://127.0.0.1:1/modpacks/demo-pack"));

        assertEquals("http://127.0.0.1:1/modpacks/demo-pack", SavedServer.load(launcher.serverFile()).toLink());
        assertEquals("http://127.0.0.1:1/modpacks/demo-pack", launcher.currentLink());
        assertNull(PackState.load(config.resolve("mineme/pack-state.json")));
        // Nothing listens on port 1, so the pass ends unreachable (back to the link form).
        long deadline = System.currentTimeMillis() + 10_000;
        while (progress.get().phase() != SyncProgress.Phase.UNREACHABLE && System.currentTimeMillis() < deadline) {
            Thread.sleep(20);
        }
        assertEquals(SyncProgress.Phase.UNREACHABLE, progress.get().phase());
    }

    @Test
    void aSavedLinkWinsOverTheLoaderConfig() throws Exception {
        Path config = gameDir.resolve("config");
        SavedServer.save(config.resolve("mineme/server.json"), PackLink.parse("http://127.0.0.1:1/modpacks/saved"));

        launcher.init(gameDir, config, "http://other.test", "configured", LOGGER);

        assertEquals("http://127.0.0.1:1/modpacks/saved", launcher.currentLink());
    }

    @Test
    void aPackLinkSystemPropertyIsSavedLikeTheForm() {
        System.setProperty(SyncLauncher.PACK_LINK_PROPERTY, "http://127.0.0.1:1/modpacks/from-property");
        try {
            launcher.init(gameDir, gameDir.resolve("config"), "", "", LOGGER);
        } finally {
            System.clearProperty(SyncLauncher.PACK_LINK_PROPERTY);
        }

        assertEquals("http://127.0.0.1:1/modpacks/from-property", SavedServer.load(launcher.serverFile()).toLink());
    }
}
