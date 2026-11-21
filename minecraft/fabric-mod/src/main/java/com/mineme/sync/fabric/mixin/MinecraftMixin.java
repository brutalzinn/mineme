package com.mineme.sync.fabric.mixin;

import com.mineme.sync.client.ModpackSyncScreen;
import com.mineme.sync.core.SyncProgress;
import com.mineme.sync.core.SyncScreenModel;
import net.minecraft.client.Minecraft;
import net.minecraft.client.gui.screens.Screen;
import net.minecraft.client.gui.screens.TitleScreen;
import org.spongepowered.asm.mixin.Mixin;
import org.spongepowered.asm.mixin.Unique;
import org.spongepowered.asm.mixin.injection.At;
import org.spongepowered.asm.mixin.injection.ModifyVariable;

/**
 * Fabric counterpart of Forge's {@code ClientEvents}: swaps the very first
 * {@link TitleScreen} for the shared {@link ModpackSyncScreen}. A mixin is
 * used instead of Fabric API so players don't need to install Fabric API.
 */
@Mixin(Minecraft.class)
public abstract class MinecraftMixin {

    @Unique
    private static boolean mineme$intercepted = false;

    @ModifyVariable(method = "setScreen", at = @At("HEAD"), argsOnly = true)
    private Screen mineme$replaceFirstTitleScreen(Screen screen) {
        if (mineme$intercepted || !(screen instanceof TitleScreen)) {
            return screen;
        }
        mineme$intercepted = true;
        SyncProgress.Phase phase = SyncProgress.INSTANCE.get().phase();
        if (!SyncScreenModel.shouldShowSyncScreen(phase)) {
            return screen;
        }
        return new ModpackSyncScreen(screen);
    }
}
