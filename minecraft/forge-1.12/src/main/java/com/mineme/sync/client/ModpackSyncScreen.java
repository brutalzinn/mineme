package com.mineme.sync.client;

import com.mineme.sync.core.RestartManager;
import com.mineme.sync.core.SyncLauncher;
import com.mineme.sync.core.SyncProgress;
import com.mineme.sync.core.SyncScreenModel;
import net.minecraft.client.Minecraft;
import net.minecraft.client.gui.GuiButton;
import net.minecraft.client.gui.GuiScreen;
import net.minecraft.client.gui.GuiTextField;
import org.lwjgl.input.Keyboard;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;

import java.io.IOException;
import java.util.List;

/**
 * Forge 1.12.2 ({@link GuiScreen}) renderer for the shared {@link SyncScreenModel}:
 * the pack link form when no server is set (or it can't be reached),
 * otherwise sync progress.
 */
public class ModpackSyncScreen extends GuiScreen {

    private static final Logger LOGGER = LoggerFactory.getLogger(ModpackSyncScreen.class);

    private static final int RESTART_BUTTON = 1;
    private static final int CONTINUE_BUTTON = 2;
    private static final int SAVE_BUTTON = 3;
    private static final int CHANGE_SERVER_BUTTON = 4;
    private static final int LINK_FIELD = 5;

    private final GuiScreen titleScreen;

    /** Which widgets are currently built; null forces a rebuild. */
    private SyncScreenModel.Buttons shownMode;
    /** The player clicked "Change server". */
    private boolean editingLink;
    private String linkText;
    private String formError;
    private String restartFailureMessage;
    private GuiTextField linkField;

    public ModpackSyncScreen(GuiScreen titleScreen) {
        this(titleScreen, false);
    }

    /**
     * @param startEditing open straight on the pack link form (the "Config" button in
     *     the Mods list), returning to {@code titleScreen} when done
     */
    public ModpackSyncScreen(GuiScreen titleScreen, boolean startEditing) {
        this.titleScreen = titleScreen;
        this.linkText = SyncLauncher.INSTANCE.currentLink();
        this.editingLink = startEditing;
    }

    private SyncScreenModel.Buttons mode() {
        return editingLink ? SyncScreenModel.Buttons.LINK_FORM : SyncScreenModel.buttonsFor(SyncProgress.INSTANCE.get());
    }

    @Override
    public void initGui() {
        super.initGui();
        Keyboard.enableRepeatEvents(true);
        // initGui runs again on resize and clears buttonList, so rebuild from state.
        rebuild();
    }

    @Override
    public void onGuiClosed() {
        Keyboard.enableRepeatEvents(false);
    }

    @Override
    public void updateScreen() {
        super.updateScreen();
        if (linkField != null) {
            linkField.updateCursorCounter();
        }
        SyncScreenModel.Buttons mode = mode();
        if (mode == SyncScreenModel.Buttons.CLOSE) {
            Minecraft.getMinecraft().displayGuiScreen(titleScreen);
        } else if (mode != shownMode) {
            rebuild();
        }
    }

    private void rebuild() {
        SyncScreenModel.Buttons mode = mode();
        if (linkField != null) {
            linkText = linkField.getText();
        }
        buttonList.clear();
        linkField = null;
        shownMode = mode;

        int w = SyncScreenModel.BUTTON_WIDTH;
        int h = SyncScreenModel.BUTTON_HEIGHT;
        int centerX = this.width / 2;
        int top = SyncScreenModel.buttonTop(this.height);
        int changeTop = SyncScreenModel.changeServerTop(this.height);
        switch (mode) {
            case LINK_FORM:
                linkField = new GuiTextField(LINK_FIELD, fontRenderer, SyncScreenModel.linkFieldLeft(this.width),
                        SyncScreenModel.linkFieldTop(this.height), SyncScreenModel.linkFieldWidth(this.width), h);
                linkField.setMaxStringLength(SyncScreenModel.LINK_MAX_LENGTH);
                linkField.setText(linkText);
                linkField.setFocused(true);
                int lw = SyncScreenModel.LINK_BUTTON_WIDTH;
                int linkTop = SyncScreenModel.linkButtonsTop(this.height);
                buttonList.add(new GuiButton(SAVE_BUTTON, SyncScreenModel.saveButtonLeft(this.width), linkTop, lw, h,
                        SyncScreenModel.SAVE));
                buttonList.add(new GuiButton(CONTINUE_BUTTON, SyncScreenModel.playOfflineButtonLeft(this.width),
                        linkTop, lw, h, SyncScreenModel.PLAY_OFFLINE));
                break;
            case CONTINUE:
                buttonList.add(new GuiButton(CONTINUE_BUTTON, centerX - w / 2, top, w, h, "Continue"));
                buttonList.add(new GuiButton(CHANGE_SERVER_BUTTON, centerX - w / 2, changeTop, w, h,
                        SyncScreenModel.CHANGE_SERVER));
                break;
            case RESTART_OR_CONTINUE:
                buttonList.add(new GuiButton(RESTART_BUTTON, centerX - w - 4, top, w, h, "Restart Game"));
                buttonList.add(new GuiButton(CONTINUE_BUTTON, centerX + 4, top, w, h, "Continue Without Restarting"));
                buttonList.add(new GuiButton(CHANGE_SERVER_BUTTON, centerX - w / 2, changeTop, w, h,
                        SyncScreenModel.CHANGE_SERVER));
                break;
            default:
                // Still checking / downloading / deleting: keep showing live progress.
                break;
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
        } else if (button.id == SAVE_BUTTON) {
            onSavePressed();
        } else if (button.id == CHANGE_SERVER_BUTTON) {
            editingLink = true;
            formError = null;
            rebuild();
        }
    }

    private void onSavePressed() {
        String error = SyncLauncher.INSTANCE.submitLink(linkField.getText());
        if (error != null) {
            formError = error;
            return;
        }
        formError = null;
        restartFailureMessage = null;
        editingLink = false;
        rebuild();
    }

    @Override
    protected void keyTyped(char typedChar, int keyCode) throws IOException {
        if (linkField != null) {
            if (keyCode == Keyboard.KEY_RETURN || keyCode == Keyboard.KEY_NUMPADENTER) {
                onSavePressed();
                return;
            }
            if (linkField.textboxKeyTyped(typedChar, keyCode)) {
                return;
            }
        }
        super.keyTyped(typedChar, keyCode);
    }

    @Override
    protected void mouseClicked(int mouseX, int mouseY, int mouseButton) throws IOException {
        super.mouseClicked(mouseX, mouseY, mouseButton);
        if (linkField != null) {
            linkField.mouseClicked(mouseX, mouseY, mouseButton);
        }
    }

    @Override
    public void drawScreen(int mouseX, int mouseY, float partialTicks) {
        drawDefaultBackground();

        SyncProgress.Snapshot snapshot = SyncProgress.INSTANCE.get();
        List<SyncScreenModel.DrawOp> ops = shownMode == SyncScreenModel.Buttons.LINK_FORM
                ? SyncScreenModel.linkFormLayout(snapshot, this.width, this.height, formError)
                : SyncScreenModel.layout(snapshot, this.width, this.height, fontRenderer::getStringWidth,
                        restartFailureMessage);
        for (SyncScreenModel.DrawOp op : ops) {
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
        if (linkField != null) {
            linkField.drawTextBox();
        }

        super.drawScreen(mouseX, mouseY, partialTicks);
    }

    @Override
    public boolean doesGuiPauseGame() {
        return false;
    }
}
