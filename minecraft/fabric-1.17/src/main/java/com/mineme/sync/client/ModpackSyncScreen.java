package com.mineme.sync.client;

import com.mineme.sync.core.RestartManager;
import com.mineme.sync.core.SyncProgress;
import com.mineme.sync.core.SyncScreenModel;
import net.minecraft.client.Minecraft;
import com.mojang.blaze3d.vertex.PoseStack;
import net.minecraft.client.gui.components.Button;
import net.minecraft.client.gui.screens.Screen;
import net.minecraft.network.chat.TextComponent;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;

/**
 * Progress screen shown in place of the title screen while a modpack sync runs.
 *
 * This is only the Fabric 1.17.1 (Mojang mappings, Java 16) renderer: layout, text and
 * button decisions come from {@link SyncScreenModel} in the shared core, so
 * other Minecraft versions reuse the same model with their own small renderer.
 */
public class ModpackSyncScreen extends Screen {

    private static final Logger LOGGER = LoggerFactory.getLogger(ModpackSyncScreen.class);

    /** The real title screen this overlay was opened in place of; handed back to once we're done. */
    private final Screen titleScreen;

    private SyncProgress.Phase lastHandledPhase;
    private boolean buttonsAdded = false;
    private String restartFailureMessage = null;

    public ModpackSyncScreen(Screen titleScreen) {
        super(new TextComponent(SyncScreenModel.TITLE));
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
            case CLOSE:
                Minecraft.getInstance().setScreen(titleScreen);
                break;
            case CONTINUE:
                addButtons(false);
                break;
            case RESTART_OR_CONTINUE:
                addButtons(true);
                break;
            default:
                // Still checking / downloading / deleting: keep showing live progress.
                break;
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
            this.addRenderableWidget(new Button(centerX - width - 4, top, width, height, new TextComponent("Restart Game"), button -> onRestartPressed()));
            this.addRenderableWidget(new Button(centerX + 4, top, width, height, new TextComponent("Continue Without Restarting"), button -> onContinuePressed()));
        } else {
            this.addRenderableWidget(new Button(centerX - width / 2, top, width, height, new TextComponent("Continue"), button -> onContinuePressed()));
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
    public void render(PoseStack poseStack, int mouseX, int mouseY, float partialTick) {
        this.renderBackground(poseStack);

        for (SyncScreenModel.DrawOp op : SyncScreenModel.layout(SyncProgress.INSTANCE.get(), this.width,
                this.height, this.font::width, restartFailureMessage)) {
            switch (op.kind) {
                case RECT:
                    fill(poseStack, op.x1, op.y1, op.x2, op.y2, op.color);
                    break;
                case TEXT:
                    drawString(poseStack, this.font, op.text, op.x1, op.y1, op.color);
                    break;
                case CENTERED_TEXT:
                    drawCenteredString(poseStack, this.font, op.text, op.x1, op.y1, op.color);
                    break;
            }
        }

        super.render(poseStack, mouseX, mouseY, partialTick);
    }

    @Override
    public boolean isPauseScreen() {
        return false;
    }
}
