package com.mineme.sync;

import com.mineme.sync.core.SyncLauncher;
import com.mojang.logging.LogUtils;
import net.neoforged.bus.api.IEventBus;
import net.neoforged.fml.ModContainer;
import net.neoforged.fml.common.Mod;
import net.neoforged.fml.config.ModConfig;
import net.neoforged.fml.event.lifecycle.FMLCommonSetupEvent;
import net.neoforged.fml.loading.FMLPaths;
import org.slf4j.Logger;


/** NeoForge loader glue: schedules one background sync per launch; never blocks startup. */
@Mod(MineMeMod.MODID)
public class MineMeMod {

    public static final String MODID = "mineme";

    private static final Logger LOGGER = LogUtils.getLogger();

    public MineMeMod(IEventBus modEventBus, ModContainer container) {
        container.registerConfig(ModConfig.Type.COMMON, Config.SPEC);
        modEventBus.addListener(this::onCommonSetup);
    }

    private void onCommonSetup(final FMLCommonSetupEvent event) {
        var gameDir = FMLPaths.GAMEDIR.get();
        var stateFile = FMLPaths.CONFIGDIR.get().resolve("mineme").resolve("pack-state.json");
        SyncLauncher.INSTANCE.init(gameDir, stateFile.getParent().getParent(), Config.apiBaseUrl, Config.modpackSlug, LOGGER);
    }
}
