package com.mineme.sync;

import com.mineme.sync.core.ModpackSyncEngine;
import com.mojang.logging.LogUtils;
import net.neoforged.bus.api.IEventBus;
import net.neoforged.fml.ModContainer;
import net.neoforged.fml.common.Mod;
import net.neoforged.fml.config.ModConfig;
import net.neoforged.fml.event.lifecycle.FMLCommonSetupEvent;
import net.neoforged.fml.loading.FMLPaths;
import org.slf4j.Logger;

import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/** NeoForge loader glue: schedules one background sync per launch; never blocks startup. */
@Mod(MineMeMod.MODID)
public class MineMeMod {

    public static final String MODID = "mineme";

    private static final Logger LOGGER = LogUtils.getLogger();

    private static final ExecutorService SYNC_THREAD = Executors.newSingleThreadExecutor(r -> {
        Thread t = new Thread(r, "mineme-modpack-sync");
        t.setDaemon(true);
        return t;
    });

    public MineMeMod(IEventBus modEventBus, ModContainer container) {
        container.registerConfig(ModConfig.Type.COMMON, Config.SPEC);
        modEventBus.addListener(this::onCommonSetup);
    }

    private void onCommonSetup(final FMLCommonSetupEvent event) {
        var gameDir = FMLPaths.GAMEDIR.get();
        var stateFile = FMLPaths.CONFIGDIR.get().resolve("mineme").resolve("pack-state.json");
        ModpackSyncEngine engine = new ModpackSyncEngine(Config.apiBaseUrl, Config.modpackSlug, gameDir, stateFile, LOGGER);

        SYNC_THREAD.submit(() -> {
            try {
                engine.sync();
            } catch (Exception e) {
                LOGGER.error("[MineMe] Unexpected error during modpack sync; continuing without blocking game startup.", e);
            }
        });
    }
}
