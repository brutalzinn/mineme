package com.mineme.sync.client;

import com.mineme.sync.MineMeMod;
import com.mineme.sync.core.SyncProgress;
import com.mineme.sync.core.FirstTitleScreen;
import net.minecraft.client.gui.screens.TitleScreen;
import net.minecraftforge.api.distmarker.Dist;
import net.minecraftforge.client.event.ScreenEvent;
import net.minecraftforge.eventbus.api.SubscribeEvent;
import net.minecraftforge.fml.common.Mod;

/**
 * Intercepts the very first {@link TitleScreen} opening to swap in
 * {@link ModpackSyncScreen} instead, so sync progress is shown before the
 * player ever sees the normal title screen.
 *
 * Only the first title screen of the session is ever replaced; that once-only
 * decision lives in {@link com.mineme.sync.core.FirstTitleScreen}.
 */
@Mod.EventBusSubscriber(modid = MineMeMod.MODID, bus = Mod.EventBusSubscriber.Bus.FORGE, value = Dist.CLIENT)
public final class ClientEvents {

    private ClientEvents() {
    }

    @SubscribeEvent
    public static void onScreenOpening(ScreenEvent.Opening event) {
        if (!(event.getScreen() instanceof TitleScreen titleScreen)) {
            return;
        }
        if (!FirstTitleScreen.INSTANCE.claim(SyncProgress.INSTANCE.get().phase())) {
            // Not the first title screen, or sync already done: open the real one.
            return;
        }

        event.setNewScreen(new ModpackSyncScreen(titleScreen));
    }
}
