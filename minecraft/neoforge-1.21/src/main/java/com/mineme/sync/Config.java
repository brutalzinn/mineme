package com.mineme.sync;

import net.neoforged.bus.api.SubscribeEvent;
import net.neoforged.fml.common.EventBusSubscriber;
import net.neoforged.fml.event.config.ModConfigEvent;
import net.neoforged.neoforge.common.ModConfigSpec;

/** Common config, generated to {@code config/mineme-common.toml}. Same keys as the Forge build. */
@EventBusSubscriber(modid = MineMeMod.MODID, bus = EventBusSubscriber.Bus.MOD)
public class Config {

    private static final ModConfigSpec.Builder BUILDER = new ModConfigSpec.Builder();

    private static final ModConfigSpec.ConfigValue<String> API_BASE_URL = BUILDER
            .comment("Base URL of the MineMe backend exposing GET /api/modpacks/{slug}/diff.")
            .define("apiBaseUrl", "http://localhost:8000");

    private static final ModConfigSpec.ConfigValue<String> MODPACK_SLUG = BUILDER
            .comment("Slug of the modpack to sync, as defined on the backend.")
            .define("modpackSlug", "test-pack");

    public static final ModConfigSpec SPEC = BUILDER.build();

    public static volatile String apiBaseUrl = "http://localhost:8000";
    public static volatile String modpackSlug = "test-pack";

    @SubscribeEvent
    static void onLoad(final ModConfigEvent event) {
        apiBaseUrl = API_BASE_URL.get();
        modpackSlug = MODPACK_SLUG.get();
    }
}
