package com.mineme.sync.client;

import com.mineme.sync.MineMeMod;
import com.mineme.sync.core.SyncProgress;
import com.mineme.sync.core.SyncScreenModel;
import net.minecraft.client.gui.screen.MainMenuScreen;
import net.minecraftforge.api.distmarker.Dist;
import net.minecraftforge.client.event.GuiOpenEvent;
import net.minecraftforge.eventbus.api.SubscribeEvent;
import net.minecraftforge.fml.common.Mod;

/**
 * Intercepts the very first {@link MainMenuScreen} opening to swap in
 * {@link ModpackSyncScreen} instead, so sync progress is shown before the
 * player ever sees the normal title screen.
 *
 * Only ever fires once per game session: a static flag is latched the first
 * time a {@code MainMenuScreen} tries to open, so returning to the title screen
 * later (e.g. after leaving a world) is never intercepted again.
 */
@Mod.EventBusSubscriber(modid = MineMeMod.MODID, bus = Mod.EventBusSubscriber.Bus.FORGE, value = Dist.CLIENT)
public final class ClientEvents {

    private static volatile boolean intercepted = false;

    private ClientEvents() {
    }

    @SubscribeEvent
    public static void onScreenOpening(GuiOpenEvent event) {
        if (intercepted) {
            return;
        }
        if (!(event.getGui() instanceof MainMenuScreen)) {
            return;
        }

        // Only the very first title screen open is ever eligible for interception.
        intercepted = true;

        SyncProgress.Phase phase = SyncProgress.INSTANCE.get().phase();
        if (!SyncScreenModel.shouldShowSyncScreen(phase)) {
            // Sync already finished (or failed) with nothing worth showing - let the
            // real title screen open immediately rather than flashing our overlay.
            return;
        }

        event.setGui(new ModpackSyncScreen(event.getGui()));
    }
}
