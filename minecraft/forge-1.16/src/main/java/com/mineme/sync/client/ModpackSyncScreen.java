package com.mineme.sync.client;

import com.mineme.sync.core.RestartManager;
import com.mineme.sync.core.SyncLauncher;
import com.mineme.sync.core.SyncProgress;
import com.mineme.sync.core.SyncScreenModel;
import net.minecraft.client.Minecraft;
import com.mojang.blaze3d.matrix.MatrixStack;
import net.minecraft.client.gui.widget.button.Button;
import net.minecraft.client.gui.widget.TextFieldWidget;
import net.minecraft.client.gui.screen.Screen;
import net.minecraft.util.text.StringTextComponent;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;

import java.util.List;

/**
 * Screen shown in place of the title screen: the pack link form when no
 * server is set (or it can't be reached), otherwise sync progress.
 *
 * This is only the 1.16.x (MatrixStack, Java 8) renderer: layout, text and
 * button decisions come from {@link SyncScreenModel} in the shared core, so
 * other Minecraft versions reuse the same model with their own small renderer.
 */
public class ModpackSyncScreen extends Screen {

    private static final Logger LOGGER = LoggerFactory.getLogger(ModpackSyncScreen.class);
    private static final int KEY_ENTER = 257;
    private static final int KEY_KP_ENTER = 335;

    /** The real title screen this overlay was opened in place of; handed back to once we're done. */
    private final Screen titleScreen;

    /** Which widgets are currently built; null forces a rebuild. */
    private SyncScreenModel.Buttons shownMode;
    /** The player clicked "Change server". */
    private boolean editingLink;
    private String linkText;
    private String formError;
    private String restartFailureMessage;
    private TextFieldWidget linkField;

    public ModpackSyncScreen(Screen titleScreen) {
        super(new StringTextComponent(SyncScreenModel.TITLE));
        this.titleScreen = titleScreen;
        this.linkText = SyncLauncher.INSTANCE.currentLink();
    }

    /**
     * Opens straight on the pack link form (the mod list's "Config" button) and
     * returns to {@code parent} when done.
     */
    public ModpackSyncScreen(Screen parent, boolean startEditing) {
        this(parent);
        this.editingLink = startEditing;
    }

    private SyncScreenModel.Buttons mode() {
        return editingLink ? SyncScreenModel.Buttons.LINK_FORM : SyncScreenModel.buttonsFor(SyncProgress.INSTANCE.get());
    }

    @Override
    protected void init() {
        // Called on open and on resize, after the old widgets were cleared.
        shownMode = null;
        rebuild();
    }

    @Override
    public void tick() {
        super.tick();
        if (linkField != null) {
            linkField.tick();
        }
        SyncScreenModel.Buttons mode = mode();
        if (mode == SyncScreenModel.Buttons.CLOSE) {
            Minecraft.getInstance().setScreen(titleScreen);
        } else if (mode != shownMode) {
            rebuild();
        }
    }

    private void rebuild() {
        SyncScreenModel.Buttons mode = mode();
        if (linkField != null) {
            linkText = linkField.getValue();
        }
        this.buttons.clear();
        this.children.clear();
        linkField = null;
        shownMode = mode;

        int width = SyncScreenModel.BUTTON_WIDTH;
        int centerX = this.width / 2;
        int top = SyncScreenModel.buttonTop(this.height);
        switch (mode) {
            case LINK_FORM:
                addLinkForm();
                break;
            case CONTINUE:
                button("Continue", centerX - width / 2, top, width, this::onContinuePressed);
                button(SyncScreenModel.CHANGE_SERVER, centerX - width / 2, SyncScreenModel.changeServerTop(this.height),
                        width, this::onChangeServerPressed);
                break;
            case RESTART_OR_CONTINUE:
                button("Restart Game", centerX - width - 4, top, width, this::onRestartPressed);
                button("Continue Without Restarting", centerX + 4, top, width, this::onContinuePressed);
                button(SyncScreenModel.CHANGE_SERVER, centerX - width / 2, SyncScreenModel.changeServerTop(this.height),
                        width, this::onChangeServerPressed);
                break;
            default:
                // Still checking / downloading / deleting: keep showing live progress.
                break;
        }
    }

    private void addLinkForm() {
        linkField = new TextFieldWidget(this.font, SyncScreenModel.linkFieldLeft(this.width),
                SyncScreenModel.linkFieldTop(this.height), SyncScreenModel.linkFieldWidth(this.width),
                SyncScreenModel.BUTTON_HEIGHT, new StringTextComponent("Pack link"));
        linkField.setMaxLength(SyncScreenModel.LINK_MAX_LENGTH);
        linkField.setValue(linkText);
        this.addButton(linkField);
        this.setFocused(linkField);
        linkField.setFocus(true);

        int top = SyncScreenModel.linkButtonsTop(this.height);
        button(SyncScreenModel.SAVE, SyncScreenModel.saveButtonLeft(this.width), top,
                SyncScreenModel.LINK_BUTTON_WIDTH, this::onSavePressed);
        button(SyncScreenModel.PLAY_OFFLINE, SyncScreenModel.playOfflineButtonLeft(this.width), top,
                SyncScreenModel.LINK_BUTTON_WIDTH, this::onContinuePressed);
    }

    private void button(String label, int x, int y, int width, Runnable onPress) {
        this.addButton(new Button(x, y, width, SyncScreenModel.BUTTON_HEIGHT, new StringTextComponent(label), button -> onPress.run()));
    }

    private void onSavePressed() {
        String error = SyncLauncher.INSTANCE.submitLink(linkField.getValue());
        if (error != null) {
            formError = error;
            return;
        }
        formError = null;
        restartFailureMessage = null;
        editingLink = false;
        rebuild();
    }

    private void onChangeServerPressed() {
        editingLink = true;
        formError = null;
        rebuild();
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
    public boolean keyPressed(int keyCode, int scanCode, int modifiers) {
        if (linkField != null && (keyCode == KEY_ENTER || keyCode == KEY_KP_ENTER)) {
            onSavePressed();
            return true;
        }
        return super.keyPressed(keyCode, scanCode, modifiers);
    }

    @Override
    public void render(MatrixStack poseStack, int mouseX, int mouseY, float partialTick) {
        this.renderBackground(poseStack);

        SyncProgress.Snapshot snapshot = SyncProgress.INSTANCE.get();
        List<SyncScreenModel.DrawOp> ops = shownMode == SyncScreenModel.Buttons.LINK_FORM
                ? SyncScreenModel.linkFormLayout(snapshot, this.width, this.height, formError)
                : SyncScreenModel.layout(snapshot, this.width, this.height, this.font::width, restartFailureMessage);
        for (SyncScreenModel.DrawOp op : ops) {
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
