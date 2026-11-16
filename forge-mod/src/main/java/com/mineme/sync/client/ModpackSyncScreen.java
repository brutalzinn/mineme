package com.mineme.sync.client;

import com.mineme.sync.core.RestartManager;
import com.mineme.sync.core.SyncProgress;
import com.mojang.logging.LogUtils;
import net.minecraft.client.Minecraft;
import net.minecraft.client.gui.GuiGraphics;
import net.minecraft.client.gui.components.Button;
import net.minecraft.client.gui.screens.Screen;
import net.minecraft.network.chat.Component;
import org.slf4j.Logger;

/**
 * Minimal, non-polished progress overlay shown in place of the title screen
 * while a modpack sync is in flight. Purely a thin presentation layer: all it
 * does is poll {@link SyncProgress} every tick/frame and react to phase
 * changes - all real sync logic lives in {@code com.mineme.sync.core}.
 *
 * Client-only by construction (package {@code com.mineme.sync.client}, lives
 * under the Forge "client" dist) - never touched on a dedicated server.
 */
public class ModpackSyncScreen extends Screen {

    private static final Logger LOGGER = LogUtils.getLogger();

    /** The real title screen this overlay was opened in place of; handed back to once we're done. */
    private final Screen titleScreen;

    private SyncProgress.Phase lastHandledPhase;
    private boolean buttonsAdded = false;
    private String restartFailureMessage = null;

    public ModpackSyncScreen(Screen titleScreen) {
        super(Component.literal("Syncing Modpack..."));
        this.titleScreen = titleScreen;
    }

    @Override
    protected void init() {
        // Buttons are added lazily once the sync reaches CHANGES_APPLIED - see tick().
    }

    @Override
    public void tick() {
        super.tick();

        SyncProgress.Snapshot snapshot = SyncProgress.INSTANCE.get();
        SyncProgress.Phase phase = snapshot.phase();

        if (phase == lastHandledPhase) {
            return;
        }
        lastHandledPhase = phase;

        switch (phase) {
            case UP_TO_DATE, FAILED -> {
                // Nothing worth showing the user - hand off to the real title screen
                // immediately so this overlay barely flashes on screen.
                Minecraft.getInstance().setScreen(titleScreen);
            }
            case CHANGES_APPLIED -> addRestartButtons();
            default -> {
                // CHECKING / DOWNLOADING / DELETING: keep showing live progress, no buttons yet.
            }
        }
    }

    private void addRestartButtons() {
        if (buttonsAdded) {
            return;
        }
        buttonsAdded = true;

        int buttonWidth = 200;
        int buttonHeight = 20;
        int centerX = this.width / 2;
        int centerY = this.height / 2;

        this.addRenderableWidget(Button.builder(Component.literal("Restart Game"), button -> onRestartPressed())
                .bounds(centerX - buttonWidth / 2, centerY + 10, buttonWidth, buttonHeight)
                .build());

        this.addRenderableWidget(Button.builder(Component.literal("Continue Without Restarting"), button -> onContinuePressed())
                .bounds(centerX - buttonWidth / 2, centerY + 36, buttonWidth, buttonHeight)
                .build());
    }

    private void onRestartPressed() {
        boolean started = RestartManager.restart(LOGGER);
        if (started) {
            LOGGER.info("[MineMe] Replacement process launched; stopping this instance.");
            Minecraft.getInstance().stop();
            Runtime.getRuntime().exit(0);
        } else {
            restartFailureMessage = "Automatic restart isn't available on this system; please restart Minecraft manually.";
        }
    }

    private void onContinuePressed() {
        Minecraft.getInstance().setScreen(titleScreen);
    }

    @Override
    public void render(GuiGraphics guiGraphics, int mouseX, int mouseY, float partialTick) {
        this.renderBackground(guiGraphics);

        int centerX = this.width / 2;

        guiGraphics.drawCenteredString(this.font, this.getTitle(), centerX, 40, 0xFFFFFF);

        SyncProgress.Snapshot snapshot = SyncProgress.INSTANCE.get();
        String statusLine = restartFailureMessage != null ? restartFailureMessage : snapshot.statusMessage();
        int statusColor = restartFailureMessage != null ? 0xFF5555 : 0xA0A0A0;
        guiGraphics.drawCenteredString(this.font, statusLine, centerX, 60, statusColor);

        renderProgressBar(guiGraphics, snapshot, centerX);

        super.render(guiGraphics, mouseX, mouseY, partialTick);
    }

    private void renderProgressBar(GuiGraphics guiGraphics, SyncProgress.Snapshot snapshot, int centerX) {
        if (snapshot.phase() != SyncProgress.Phase.DOWNLOADING || snapshot.totalFiles() <= 0) {
            // Indeterminate states (checking / deleting / not started yet): no bar, text only.
            return;
        }

        int barWidth = 200;
        int barHeight = 10;
        int left = centerX - barWidth / 2;
        int top = 80;

        // Background track.
        guiGraphics.fill(left, top, left + barWidth, top + barHeight, 0xFF2B2B2B);

        double ratio = Math.min(1.0, snapshot.currentFileIndex() / (double) snapshot.totalFiles());
        int filledWidth = (int) Math.round(barWidth * ratio);
        if (filledWidth > 0) {
            guiGraphics.fill(left, top, left + filledWidth, top + barHeight, 0xFF55AA55);
        }
    }

    @Override
    public boolean isPauseScreen() {
        return false;
    }
}
