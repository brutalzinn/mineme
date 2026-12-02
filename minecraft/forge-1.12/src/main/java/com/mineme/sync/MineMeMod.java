package com.mineme.sync;

import com.mineme.sync.client.ModpackSyncScreen;
import com.mineme.sync.core.SyncLauncher;
import com.mineme.sync.core.SyncProgress;
import com.mineme.sync.core.FirstTitleScreen;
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

/**
 * Forge 1.12.2 loader glue: reads {@code config/mineme.cfg}, runs the shared
 * {@link ModpackSyncEngine} on a background thread, and swaps the first main
 * menu for {@link ModpackSyncScreen}. Never blocks or crashes startup.
 */
@Mod(modid = MineMeMod.MODID, name = "MineMe Modpack Sync", version = "0.1.0",
        clientSideOnly = true, acceptedMinecraftVersions = "[1.12.2]",
        guiFactory = "com.mineme.sync.client.MineMeGuiFactory")
public class MineMeMod {

    public static final String MODID = "mineme";

    private static final Logger LOGGER = LoggerFactory.getLogger("mineme");


    @Mod.EventHandler
    public void preInit(FMLPreInitializationEvent event) {
        File configDir = event.getModConfigurationDirectory();
        Configuration config = new Configuration(new File(configDir, "mineme.cfg"));
        String apiBaseUrl = config.getString("apiBaseUrl", Configuration.CATEGORY_GENERAL, "",
                "Base URL of the MineMe backend exposing GET /api/modpacks/{slug}/diff.");
        String modpackSlug = config.getString("modpackSlug", Configuration.CATEGORY_GENERAL, "",
                "Slug of the modpack to sync. Leave both blank to paste a pack link in game instead.");
        if (config.hasChanged()) {
            config.save();
        }

        Path gameDir = configDir.toPath().toAbsolutePath().getParent();
        Path stateFile = configDir.toPath().resolve("mineme").resolve("pack-state.json");
        SyncLauncher.INSTANCE.init(gameDir, stateFile.getParent().getParent(), apiBaseUrl.trim(), modpackSlug.trim(), LOGGER);

        MinecraftForge.EVENT_BUS.register(this);

        LOGGER.info("[MineMe] Pre-init: scheduling background modpack sync.");
    }

    /** Replaces only the very first main menu of the session with the sync screen. */
    @SubscribeEvent
    public void onGuiOpen(GuiOpenEvent event) {
        if (!(event.getGui() instanceof GuiMainMenu)) {
            return;
        }
        if (!FirstTitleScreen.INSTANCE.claim(SyncProgress.INSTANCE.get().phase())) {
            // Not the first title screen, or sync already done: open the real one.
            return;
        }
        event.setGui(new ModpackSyncScreen(event.getGui()));
    }
}
