package com.mineme.sync;

import com.mineme.sync.core.SyncLauncher;
import com.mojang.logging.LogUtils;
import net.minecraftforge.fml.common.Mod;
import net.minecraftforge.fml.config.ModConfig;
import net.minecraftforge.fml.event.lifecycle.FMLCommonSetupEvent;
import net.minecraftforge.fml.javafmlmod.FMLJavaModLoadingContext;
import net.minecraftforge.fml.loading.FMLPaths;
import org.slf4j.Logger;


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

    private static final Logger LOGGER = LogUtils.getLogger();

    public MineMeMod() {
        net.minecraftforge.fml.ModLoadingContext.get().registerConfig(ModConfig.Type.COMMON, Config.SPEC);
        FMLJavaModLoadingContext.get().getModEventBus().addListener(this::onCommonSetup);
        // Mods list "Config" button: the same pack link form as at startup.
        net.minecraftforge.fml.ModLoadingContext.get().registerExtensionPoint(
                net.minecraftforge.client.ConfigScreenHandler.ConfigScreenFactory.class,
                () -> new net.minecraftforge.client.ConfigScreenHandler.ConfigScreenFactory(
                        (mc, parent) -> new com.mineme.sync.client.ModpackSyncScreen(parent, true)));
    }

    private void onCommonSetup(final FMLCommonSetupEvent event) {
        LOGGER.info("[MineMe] Common setup: scheduling background modpack sync.");

        // Config values are only guaranteed populated once ModConfigEvent has
        // fired, which happens before FMLCommonSetupEvent, so it's safe to read
        // Config.apiBaseUrl / Config.modpackSlug here.
        String apiBaseUrl = Config.apiBaseUrl;
        String modpackSlug = Config.modpackSlug;

        var gameDir = FMLPaths.GAMEDIR.get();
        var stateFile = FMLPaths.CONFIGDIR.get().resolve("mineme").resolve("pack-state.json");

        SyncLauncher.INSTANCE.init(gameDir, stateFile.getParent().getParent(), apiBaseUrl, modpackSlug, LOGGER);
    }
}
