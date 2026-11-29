package com.mineme.sync.fabric;

import com.mineme.sync.core.SyncLauncher;
import net.fabricmc.api.ClientModInitializer;
import net.fabricmc.loader.api.FabricLoader;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;


/**
 * Fabric loader glue: reads the config and runs the shared
 * {@link ModpackSyncEngine} on a background thread, exactly like the Forge
 * {@code MineMeMod}. Never blocks or crashes startup.
 */
public final class MineMeFabric implements ClientModInitializer {

    public static final Logger LOGGER = LoggerFactory.getLogger("mineme");

    @Override
    public void onInitializeClient() {
        FabricLoader loader = FabricLoader.getInstance();
        FabricConfig config = FabricConfig.load(loader.getConfigDir().resolve("mineme.properties"), LOGGER);
        java.nio.file.Path stateFile = loader.getConfigDir().resolve("mineme").resolve("pack-state.json");

        LOGGER.info("[MineMe] Client init: scheduling background modpack sync.");
        SyncLauncher.INSTANCE.init(loader.getGameDir(), stateFile.getParent().getParent(), config.apiBaseUrl(), config.modpackSlug(), LOGGER);
    }
}
