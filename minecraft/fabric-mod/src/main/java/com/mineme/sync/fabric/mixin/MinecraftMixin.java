package com.mineme.sync.fabric.mixin;

import com.mineme.sync.client.ModpackSyncScreen;
import com.mineme.sync.core.SyncProgress;
import com.mineme.sync.core.FirstTitleScreen;
import net.minecraft.client.Minecraft;
import net.minecraft.client.gui.screens.Screen;
import net.minecraft.client.gui.screens.TitleScreen;
import org.spongepowered.asm.mixin.Mixin;
import org.spongepowered.asm.mixin.injection.At;
import org.spongepowered.asm.mixin.injection.ModifyVariable;

/**
 * Fabric counterpart of Forge's {@code ClientEvents}: swaps the very first
 * {@link TitleScreen} for the shared {@link ModpackSyncScreen}. A mixin is
 * used instead of Fabric API so players don't need to install Fabric API.
 */
@Mixin(Minecraft.class)
public abstract class MinecraftMixin {

    @ModifyVariable(method = "setScreen", at = @At("HEAD"), argsOnly = true)
    private Screen mineme$replaceFirstTitleScreen(Screen screen) {
        if (!(screen instanceof TitleScreen)) {
            return screen;
        }
        if (!FirstTitleScreen.INSTANCE.claim(SyncProgress.INSTANCE.get().phase())) {
            // Not the first title screen, or sync already done: open the real one.
            return screen;
        }
        return new ModpackSyncScreen(screen);
    }
}
