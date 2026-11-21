package com.mineme.sync.client;

import com.mineme.sync.core.RestartManager;
import com.mineme.sync.core.SyncProgress;
import com.mineme.sync.core.SyncScreenModel;
import com.mojang.logging.LogUtils;
import net.minecraft.client.Minecraft;
import net.minecraft.client.gui.GuiGraphics;
import net.minecraft.client.gui.components.Button;
import net.minecraft.client.gui.screens.Screen;
import net.minecraft.network.chat.Component;
import org.slf4j.Logger;

/**
 * Progress screen shown in place of the title screen while a modpack sync runs.
 *
 * This is the 1.20.2+ ({@link GuiGraphics}) renderer, where {@code Screen#render}
 * draws the background itself: layout, text and
 * button decisions come from {@link SyncScreenModel} in the shared core, so
 * other Minecraft versions reuse the same model with their own small renderer.
 */
public class ModpackSyncScreen extends Screen {

    private static final Logger LOGGER = LogUtils.getLogger();

    /** The real title screen this overlay was opened in place of; handed back to once we're done. */
    private final Screen titleScreen;

    private SyncProgress.Phase lastHandledPhase;
    private boolean buttonsAdded = false;
    private String restartFailureMessage = null;

    public ModpackSyncScreen(Screen titleScreen) {
        super(Component.literal(SyncScreenModel.TITLE));
        this.titleScreen = titleScreen;
    }

    @Override
    public void tick() {
        super.tick();

        SyncProgress.Snapshot snapshot = SyncProgress.INSTANCE.get();
        if (snapshot.phase() == lastHandledPhase) {
            return;
        }
        lastHandledPhase = snapshot.phase();

        switch (SyncScreenModel.buttonsFor(snapshot)) {
            case CLOSE -> Minecraft.getInstance().setScreen(titleScreen);
            case CONTINUE -> addButtons(false);
            case RESTART_OR_CONTINUE -> addButtons(true);
            case NONE -> {
                // Still checking / downloading / deleting: keep showing live progress.
            }
        }
    }

    private void addButtons(boolean offerRestart) {
        if (buttonsAdded) {
            return;
        }
        buttonsAdded = true;

        int width = SyncScreenModel.BUTTON_WIDTH;
        int height = SyncScreenModel.BUTTON_HEIGHT;
        int centerX = this.width / 2;
        int top = SyncScreenModel.buttonTop(this.height);

        if (offerRestart) {
            this.addRenderableWidget(Button.builder(Component.literal("Restart Game"), button -> onRestartPressed())
                    .bounds(centerX - width - 4, top, width, height)
                    .build());
            this.addRenderableWidget(Button.builder(Component.literal("Continue Without Restarting"), button -> onContinuePressed())
                    .bounds(centerX + 4, top, width, height)
                    .build());
        } else {
            this.addRenderableWidget(Button.builder(Component.literal("Continue"), button -> onContinuePressed())
                    .bounds(centerX - width / 2, top, width, height)
                    .build());
        }
    }

    private void onRestartPressed() {
        if (RestartManager.restart(LOGGER)) {
            LOGGER.info("[MineMe] Replacement process launched; stopping this instance.");
            Minecraft.getInstance().stop();
            Runtime.getRuntime().exit(0);
        } else {
            restartFailureMessage = SyncScreenModel.RESTART_UNAVAILABLE;
        }
    }

    private void onContinuePressed() {
        Minecraft.getInstance().setScreen(titleScreen);
    }

    @Override
    public void render(GuiGraphics guiGraphics, int mouseX, int mouseY, float partialTick) {
        super.render(guiGraphics, mouseX, mouseY, partialTick);

        for (SyncScreenModel.DrawOp op : SyncScreenModel.layout(SyncProgress.INSTANCE.get(), this.width,
                this.height, this.font::width, restartFailureMessage)) {
            switch (op.kind) {
                case RECT -> guiGraphics.fill(op.x1, op.y1, op.x2, op.y2, op.color);
                case TEXT -> guiGraphics.drawString(this.font, op.text, op.x1, op.y1, op.color);
                case CENTERED_TEXT -> guiGraphics.drawCenteredString(this.font, op.text, op.x1, op.y1, op.color);
            }
        }
    }

    @Override
    public boolean isPauseScreen() {
        return false;
    }
}
