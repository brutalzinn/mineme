package com.mineme.sync.client;

import com.mineme.sync.MineMeMod;
import com.mineme.sync.core.SyncProgress;
import com.mineme.sync.core.FirstTitleScreen;
import net.minecraft.client.gui.screens.TitleScreen;
import net.neoforged.api.distmarker.Dist;
import net.neoforged.bus.api.SubscribeEvent;
import net.neoforged.fml.common.EventBusSubscriber;
import net.neoforged.neoforge.client.event.ScreenEvent;

/** Swaps the first {@link TitleScreen} of the session for {@link ModpackSyncScreen}. */
@EventBusSubscriber(modid = MineMeMod.MODID, bus = EventBusSubscriber.Bus.GAME, value = Dist.CLIENT)
public final class ClientEvents {

    private ClientEvents() {
    }

    @SubscribeEvent
    public static void onScreenOpening(ScreenEvent.Opening event) {
        if (!(event.getNewScreen() instanceof TitleScreen titleScreen)) {
            return;
        }
        if (!FirstTitleScreen.INSTANCE.claim(SyncProgress.INSTANCE.get().phase())) {
            // Not the first title screen, or sync already done: open the real one.
            return;
        }
        event.setNewScreen(new ModpackSyncScreen(titleScreen));
    }
}
