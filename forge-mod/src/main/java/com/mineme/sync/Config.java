package com.mineme.sync;

import net.minecraftforge.common.ForgeConfigSpec;
import net.minecraftforge.eventbus.api.SubscribeEvent;
import net.minecraftforge.fml.common.Mod;
import net.minecraftforge.fml.event.config.ModConfigEvent;

/**
 * Common config for the MineMe modpack sync vertical slice.
 *
 * Only two settings today: where the backend lives and which modpack slug to
 * sync. Generated to {@code config/mineme-common.toml} on first launch.
 */
@Mod.EventBusSubscriber(modid = MineMeMod.MODID, bus = Mod.EventBusSubscriber.Bus.MOD)
public class Config {

    private static final ForgeConfigSpec.Builder BUILDER = new ForgeConfigSpec.Builder();

    private static final ForgeConfigSpec.ConfigValue<String> API_BASE_URL = BUILDER
            .comment(
                    "Base URL of the MineMe Laravel backend exposing GET /api/modpacks/{slug}/diff.",
                    "If the Minecraft client runs on Windows and the backend runs inside WSL2,",
                    "'localhost' may not be reachable depending on your WSL2 networking mode -",
                    "try the WSL2 VM IP (run 'ip addr show eth0' inside WSL) if the default fails.")
            .define("apiBaseUrl", "http://localhost:8000");

    private static final ForgeConfigSpec.ConfigValue<String> MODPACK_SLUG = BUILDER
            .comment(
                    "Slug of the modpack to sync, as defined on the backend.",
                    "TODO: replace 'test-pack' with the real seeded slug reported by the backend team.")
            .define("modpackSlug", "test-pack");

    public static final ForgeConfigSpec SPEC = BUILDER.build();

    public static volatile String apiBaseUrl = "http://localhost:8000";
    public static volatile String modpackSlug = "test-pack";

    @SubscribeEvent
    static void onLoad(final ModConfigEvent event) {
        apiBaseUrl = API_BASE_URL.get();
        modpackSlug = MODPACK_SLUG.get();
    }
}
