package com.mineme.sync;

import com.mineme.sync.client.ModpackSyncScreen;
import com.mineme.sync.core.ModpackSyncEngine;
import com.mineme.sync.core.SyncProgress;
import com.mineme.sync.core.SyncScreenModel;
import net.minecraft.client.gui.GuiMainMenu;
import net.minecraftforge.client.event.GuiOpenEvent;
import net.minecraftforge.common.MinecraftForge;
import net.minecraftforge.common.config.Configuration;
import net.minecraftforge.fml.common.Mod;
import net.minecraftforge.fml.common.event.FMLPreInitializationEvent;
import net.minecraftforge.fml.common.eventhandler.SubscribeEvent;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;

import java.io.File;
import java.nio.file.Path;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/**
 * Forge 1.12.2 loader glue: reads {@code config/mineme.cfg}, runs the shared
 * {@link ModpackSyncEngine} on a background thread, and swaps the first main
 * menu for {@link ModpackSyncScreen}. Never blocks or crashes startup.
 */
@Mod(modid = MineMeMod.MODID, name = "MineMe Modpack Sync", version = "0.1.0",
        clientSideOnly = true, acceptedMinecraftVersions = "[1.12.2]")
public class MineMeMod {

    public static final String MODID = "mineme";

    private static final Logger LOGGER = LoggerFactory.getLogger("mineme");

    private static final ExecutorService SYNC_THREAD = Executors.newSingleThreadExecutor(r -> {
        Thread t = new Thread(r, "mineme-modpack-sync");
        t.setDaemon(true);
        return t;
    });

    private static volatile boolean intercepted = false;

    @Mod.EventHandler
    public void preInit(FMLPreInitializationEvent event) {
        File configDir = event.getModConfigurationDirectory();
        Configuration config = new Configuration(new File(configDir, "mineme.cfg"));
        String apiBaseUrl = config.getString("apiBaseUrl", Configuration.CATEGORY_GENERAL, "http://localhost:8000",
                "Base URL of the MineMe backend exposing GET /api/modpacks/{slug}/diff.");
        String modpackSlug = config.getString("modpackSlug", Configuration.CATEGORY_GENERAL, "test-pack",
                "Slug of the modpack to sync.");
        if (config.hasChanged()) {
            config.save();
        }

        Path gameDir = configDir.toPath().toAbsolutePath().getParent();
        Path stateFile = configDir.toPath().resolve("mineme").resolve("pack-state.json");
        ModpackSyncEngine engine = new ModpackSyncEngine(apiBaseUrl.trim(), modpackSlug.trim(), gameDir, stateFile, LOGGER);

        MinecraftForge.EVENT_BUS.register(this);

        LOGGER.info("[MineMe] Pre-init: scheduling background modpack sync.");
        SYNC_THREAD.submit(() -> {
            try {
                engine.sync();
            } catch (Exception e) {
                LOGGER.error("[MineMe] Unexpected error during modpack sync; continuing without blocking game startup.", e);
            }
        });
    }

    /** Replaces only the very first main menu of the session with the sync screen. */
    @SubscribeEvent
    public void onGuiOpen(GuiOpenEvent event) {
        if (intercepted || !(event.getGui() instanceof GuiMainMenu)) {
            return;
        }
        intercepted = true;

        SyncProgress.Phase phase = SyncProgress.INSTANCE.get().phase();
        if (!SyncScreenModel.shouldShowSyncScreen(phase)) {
            return;
        }
        event.setGui(new ModpackSyncScreen(event.getGui()));
    }
}
