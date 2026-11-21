package com.mineme.sync.client;

import com.mineme.sync.core.RestartManager;
import com.mineme.sync.core.SyncProgress;
import com.mineme.sync.core.SyncScreenModel;
import net.minecraft.client.Minecraft;
import net.minecraft.client.gui.GuiButton;
import net.minecraft.client.gui.GuiScreen;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;

/**
 * Forge 1.12.2 ({@link GuiScreen}) renderer for the shared {@link SyncScreenModel}.
 */
public class ModpackSyncScreen extends GuiScreen {

    private static final Logger LOGGER = LoggerFactory.getLogger(ModpackSyncScreen.class);

    private static final int RESTART_BUTTON = 1;
    private static final int CONTINUE_BUTTON = 2;

    private final GuiScreen titleScreen;

    private SyncProgress.Phase lastHandledPhase;
    private boolean offerRestart = false;
    private boolean buttonsVisible = false;
    private String restartFailureMessage = null;

    public ModpackSyncScreen(GuiScreen titleScreen) {
        this.titleScreen = titleScreen;
    }

    @Override
    public void initGui() {
        super.initGui();
        // initGui runs again on resize and clears buttonList, so rebuild from state.
        if (buttonsVisible) {
            addButtons();
        }
    }

    @Override
    public void updateScreen() {
        super.updateScreen();

        SyncProgress.Snapshot snapshot = SyncProgress.INSTANCE.get();
        if (snapshot.phase() == lastHandledPhase) {
            return;
        }
        lastHandledPhase = snapshot.phase();

        switch (SyncScreenModel.buttonsFor(snapshot)) {
            case CLOSE:
                Minecraft.getMinecraft().displayGuiScreen(titleScreen);
                break;
            case CONTINUE:
                showButtons(false);
                break;
            case RESTART_OR_CONTINUE:
                showButtons(true);
                break;
            default:
                // Still checking / downloading / deleting: keep showing live progress.
                break;
        }
    }

    private void showButtons(boolean restart) {
        if (buttonsVisible) {
            return;
        }
        buttonsVisible = true;
        offerRestart = restart;
        addButtons();
    }

    private void addButtons() {
        buttonList.clear();
        int w = SyncScreenModel.BUTTON_WIDTH;
        int h = SyncScreenModel.BUTTON_HEIGHT;
        int centerX = this.width / 2;
        int top = SyncScreenModel.buttonTop(this.height);
        if (offerRestart) {
            buttonList.add(new GuiButton(RESTART_BUTTON, centerX - w - 4, top, w, h, "Restart Game"));
            buttonList.add(new GuiButton(CONTINUE_BUTTON, centerX + 4, top, w, h, "Continue Without Restarting"));
        } else {
            buttonList.add(new GuiButton(CONTINUE_BUTTON, centerX - w / 2, top, w, h, "Continue"));
        }
    }

    @Override
    protected void actionPerformed(GuiButton button) {
        if (button.id == RESTART_BUTTON) {
            if (RestartManager.restart(LOGGER)) {
                LOGGER.info("[MineMe] Replacement process launched; stopping this instance.");
                Minecraft.getMinecraft().shutdown();
                Runtime.getRuntime().exit(0);
            } else {
                restartFailureMessage = SyncScreenModel.RESTART_UNAVAILABLE;
            }
        } else if (button.id == CONTINUE_BUTTON) {
            Minecraft.getMinecraft().displayGuiScreen(titleScreen);
        }
    }

    @Override
    public void drawScreen(int mouseX, int mouseY, float partialTicks) {
        drawDefaultBackground();

        for (SyncScreenModel.DrawOp op : SyncScreenModel.layout(SyncProgress.INSTANCE.get(), this.width,
                this.height, fontRenderer::getStringWidth, restartFailureMessage)) {
            switch (op.kind) {
                case RECT:
                    drawRect(op.x1, op.y1, op.x2, op.y2, op.color);
                    break;
                case TEXT:
                    drawString(fontRenderer, op.text, op.x1, op.y1, op.color);
                    break;
                case CENTERED_TEXT:
                    drawCenteredString(fontRenderer, op.text, op.x1, op.y1, op.color);
                    break;
            }
        }

        super.drawScreen(mouseX, mouseY, partialTicks);
    }

    @Override
    public boolean doesGuiPauseGame() {
        return false;
    }
}
