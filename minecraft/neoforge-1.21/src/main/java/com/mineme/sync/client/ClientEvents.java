package com.mineme.sync.client;

import com.mineme.sync.MineMeMod;
import com.mineme.sync.core.SyncProgress;
import com.mineme.sync.core.SyncScreenModel;
import net.minecraft.client.gui.screens.TitleScreen;
import net.neoforged.api.distmarker.Dist;
import net.neoforged.bus.api.SubscribeEvent;
import net.neoforged.fml.common.EventBusSubscriber;
import net.neoforged.neoforge.client.event.ScreenEvent;

/** Swaps the first {@link TitleScreen} of the session for {@link ModpackSyncScreen}. */
@EventBusSubscriber(modid = MineMeMod.MODID, bus = EventBusSubscriber.Bus.GAME, value = Dist.CLIENT)
public final class ClientEvents {

    private static volatile boolean intercepted = false;

    private ClientEvents() {
    }

    @SubscribeEvent
    public static void onScreenOpening(ScreenEvent.Opening event) {
        if (intercepted || !(event.getNewScreen() instanceof TitleScreen titleScreen)) {
            return;
        }
        intercepted = true;

        SyncProgress.Phase phase = SyncProgress.INSTANCE.get().phase();
        if (!SyncScreenModel.shouldShowSyncScreen(phase)) {
            return;
        }
        event.setNewScreen(new ModpackSyncScreen(titleScreen));
    }
}
