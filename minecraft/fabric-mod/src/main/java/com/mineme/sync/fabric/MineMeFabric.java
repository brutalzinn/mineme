package com.mineme.sync.fabric;

import com.mineme.sync.core.ModpackSyncEngine;
import net.fabricmc.api.ClientModInitializer;
import net.fabricmc.loader.api.FabricLoader;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;

import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/**
 * Fabric loader glue: reads the config and runs the shared
 * {@link ModpackSyncEngine} on a background thread, exactly like the Forge
 * {@code MineMeMod}. Never blocks or crashes startup.
 */
public final class MineMeFabric implements ClientModInitializer {

    public static final Logger LOGGER = LoggerFactory.getLogger("mineme");

    private static final ExecutorService SYNC_THREAD = Executors.newSingleThreadExecutor(r -> {
        Thread t = new Thread(r, "mineme-modpack-sync");
        t.setDaemon(true);
        return t;
    });

    @Override
    public void onInitializeClient() {
        FabricLoader loader = FabricLoader.getInstance();
        FabricConfig config = FabricConfig.load(loader.getConfigDir().resolve("mineme.properties"), LOGGER);
        java.nio.file.Path stateFile = loader.getConfigDir().resolve("mineme").resolve("pack-state.json");

        LOGGER.info("[MineMe] Client init: scheduling background modpack sync.");
        ModpackSyncEngine engine = new ModpackSyncEngine(
                config.apiBaseUrl(), config.modpackSlug(), loader.getGameDir(), stateFile, LOGGER);

        SYNC_THREAD.submit(() -> {
            try {
                engine.sync();
            } catch (Exception e) {
                LOGGER.error("[MineMe] Unexpected error during modpack sync; continuing without blocking game startup.", e);
            }
        });
    }
}
