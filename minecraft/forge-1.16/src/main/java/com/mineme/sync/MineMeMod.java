package com.mineme.sync;

import com.mineme.sync.core.ModpackSyncEngine;
import net.minecraftforge.fml.common.Mod;
import net.minecraftforge.fml.config.ModConfig;
import net.minecraftforge.fml.event.lifecycle.FMLCommonSetupEvent;
import net.minecraftforge.fml.javafmlmod.FMLJavaModLoadingContext;
import net.minecraftforge.fml.loading.FMLPaths;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;

import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/**
 * Thin Forge loader glue for the modpack auto-sync vertical slice.
 *
 * All real logic lives in {@link ModpackSyncEngine} (plain Java, no Forge
 * dependency) so it stays unit-testable and so this class can stay a small
 * "hook this into the game lifecycle" shim as the project grows (future: a
 * GUI overlay and a restart button will likely replace/extend this class
 * without touching the core engine).
 */
@Mod(MineMeMod.MODID)
public class MineMeMod {

    public static final String MODID = "mineme";

    private static final Logger LOGGER = LoggerFactory.getLogger(MineMeMod.class);

    // A single background thread is enough: we only ever run one sync pass per
    // launch, and we must not block FMLCommonSetupEvent (and therefore the
    // loading screen) on network I/O - that would violate the "offline-first,
    // never block game startup" requirement.
    private static final ExecutorService SYNC_THREAD = Executors.newSingleThreadExecutor(r -> {
        Thread t = new Thread(r, "mineme-modpack-sync");
        t.setDaemon(true);
        return t;
    });

    public MineMeMod() {
        net.minecraftforge.fml.ModLoadingContext.get().registerConfig(ModConfig.Type.COMMON, Config.SPEC);
        FMLJavaModLoadingContext.get().getModEventBus().addListener(this::onCommonSetup);
    }

    private void onCommonSetup(final FMLCommonSetupEvent event) {
        LOGGER.info("[MineMe] Common setup: scheduling background modpack sync.");

        // Config values are only guaranteed populated once ModConfigEvent has
        // fired, which happens before FMLCommonSetupEvent, so it's safe to read
        // Config.apiBaseUrl / Config.modpackSlug here.
        String apiBaseUrl = Config.apiBaseUrl;
        String modpackSlug = Config.modpackSlug;

        java.nio.file.Path gameDir = FMLPaths.GAMEDIR.get();
        java.nio.file.Path stateFile = FMLPaths.CONFIGDIR.get().resolve("mineme").resolve("pack-state.json");

        ModpackSyncEngine engine = new ModpackSyncEngine(apiBaseUrl, modpackSlug, gameDir, stateFile, LOGGER);

        // Run off the mod-loading thread entirely; sync() itself already catches
        // and logs every failure mode instead of throwing, but we wrap defensively
        // here too so a truly unexpected error can never crash game startup.
        SYNC_THREAD.submit(() -> {
            try {
                engine.sync();
            } catch (Exception e) {
                LOGGER.error("[MineMe] Unexpected error during modpack sync; continuing without blocking game startup.", e);
            }
        });
    }
}
