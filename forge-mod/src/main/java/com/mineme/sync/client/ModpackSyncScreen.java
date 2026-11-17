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

import java.util.List;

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
            case UP_TO_DATE -> Minecraft.getInstance().setScreen(titleScreen);
            case FAILED -> {
                if (snapshot.files().isEmpty()) {
                    // Offline / bad response before any file was touched: nothing worth
                    // showing, so hand off to the real title screen right away.
                    Minecraft.getInstance().setScreen(titleScreen);
                } else {
                    addContinueButton();
                }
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
        int top = buttonTop();

        this.addRenderableWidget(Button.builder(Component.literal("Restart Game"), button -> onRestartPressed())
                .bounds(centerX - buttonWidth - 4, top, buttonWidth, buttonHeight)
                .build());

        this.addRenderableWidget(Button.builder(Component.literal("Continue Without Restarting"), button -> onContinuePressed())
                .bounds(centerX + 4, top, buttonWidth, buttonHeight)
                .build());
    }

    private void addContinueButton() {
        if (buttonsAdded) {
            return;
        }
        buttonsAdded = true;
        int buttonWidth = 200;
        this.addRenderableWidget(Button.builder(Component.literal("Continue"), button -> onContinuePressed())
                .bounds(this.width / 2 - buttonWidth / 2, buttonTop(), buttonWidth, 20)
                .build());
    }

    /** Buttons sit under the file list, near the bottom of the screen. */
    private int buttonTop() {
        return this.height - 56;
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
        SyncProgress.Snapshot snapshot = SyncProgress.INSTANCE.get();

        guiGraphics.drawCenteredString(this.font, this.getTitle(), centerX, 16, 0xFFFFFF);

        String statusLine = restartFailureMessage != null ? restartFailureMessage : snapshot.statusMessage();
        int statusColor = restartFailureMessage != null ? 0xFF5555 : 0xA0A0A0;
        guiGraphics.drawCenteredString(this.font, statusLine, centerX, 30, statusColor);

        int y = 44;
        if (snapshot.totalFiles() > 0) {
            y = renderOverall(guiGraphics, snapshot, centerX, y);
            y = renderCurrentFile(guiGraphics, snapshot, centerX, y);
            renderFileList(guiGraphics, snapshot, centerX, y + 4);
        }

        super.render(guiGraphics, mouseX, mouseY, partialTick);
    }

    private boolean isFinished(SyncProgress.Snapshot snapshot) {
        return snapshot.phase() == SyncProgress.Phase.CHANGES_APPLIED || snapshot.phase() == SyncProgress.Phase.FAILED;
    }

    /** Overall bar plus "N of M files" and bytes, or the summary once the pass ended. */
    private int renderOverall(GuiGraphics guiGraphics, SyncProgress.Snapshot snapshot, int centerX, int y) {
        int barWidth = Math.min(300, this.width - 40);
        drawBar(guiGraphics, centerX - barWidth / 2, y, barWidth, 8, snapshot.overallFraction(), 0xFF55AA55);
        y += 12;

        String line;
        if (isFinished(snapshot)) {
            line = summary(snapshot);
        } else {
            line = snapshot.finishedFiles() + " of " + snapshot.totalFiles() + " files";
            if (snapshot.bytesTotal() > 0) {
                line += "  -  " + formatBytes(snapshot.bytesDone()) + " / " + formatBytes(snapshot.bytesTotal());
            }
            line += "  (" + Math.round(snapshot.overallFraction() * 100) + "%)";
        }
        guiGraphics.drawCenteredString(this.font, line, centerX, y, 0xFFFFFF);
        return y + 12;
    }

    private String summary(SyncProgress.Snapshot snapshot) {
        StringBuilder sb = new StringBuilder();
        appendCount(sb, snapshot.count(SyncProgress.Action.ADD, SyncProgress.FileStatus.DONE), "added");
        appendCount(sb, snapshot.count(SyncProgress.Action.REPLACE, SyncProgress.FileStatus.DONE), "replaced");
        appendCount(sb, snapshot.count(SyncProgress.Action.DELETE, SyncProgress.FileStatus.DONE), "deleted");
        appendCount(sb, snapshot.failedFiles(), "failed");
        if (snapshot.bytesDone() > 0) {
            sb.append("  -  ").append(formatBytes(snapshot.bytesDone())).append(" downloaded");
        }
        return sb.toString();
    }

    private static void appendCount(StringBuilder sb, int count, String label) {
        if (count <= 0) {
            return;
        }
        if (sb.length() > 0) {
            sb.append(", ");
        }
        sb.append(count).append(' ').append(label);
    }

    /** Per-file bar for the file currently being worked on. */
    private int renderCurrentFile(GuiGraphics guiGraphics, SyncProgress.Snapshot snapshot, int centerX, int y) {
        String current = snapshot.currentFileName();
        if (current == null || isFinished(snapshot)) {
            return y;
        }
        SyncProgress.FileProgress file = snapshot.files().stream()
                .filter(f -> f.path().equals(current))
                .findFirst()
                .orElse(null);
        if (file == null || file.action() == SyncProgress.Action.DELETE) {
            return y;
        }
        int barWidth = Math.min(300, this.width - 40);
        drawBar(guiGraphics, centerX - barWidth / 2, y, barWidth, 4, file.fraction(), 0xFF5599FF);
        y += 7;
        String bytes = file.bytesTotal() > 0
                ? formatBytes(file.bytesDone()) + " / " + formatBytes(file.bytesTotal())
                        + " (" + Math.round(file.fraction() * 100) + "%)"
                : formatBytes(file.bytesDone());
        guiGraphics.drawCenteredString(this.font, trim(current, barWidth - 80) + "  " + bytes, centerX, y, 0xA0A0A0);
        return y + 12;
    }

    /**
     * Scrolling list of every file in the pass. Keeps the in-progress file in
     * view (highlighted); shows the start of the list once finished.
     */
    private void renderFileList(GuiGraphics guiGraphics, SyncProgress.Snapshot snapshot, int centerX, int top) {
        List<SyncProgress.FileProgress> files = snapshot.files();
        int bottom = buttonTop() - 6;
        int lineHeight = 10;
        int visible = Math.max(1, (bottom - top) / lineHeight);
        int listWidth = Math.min(360, this.width - 20);
        int left = centerX - listWidth / 2;

        guiGraphics.fill(left - 2, top - 2, left + listWidth + 2, top + visible * lineHeight + 1, 0x80000000);

        int focus = -1;
        if (!isFinished(snapshot)) {
            for (int i = 0; i < files.size(); i++) {
                if (files.get(i).status() == SyncProgress.FileStatus.IN_PROGRESS) {
                    focus = i;
                    break;
                }
            }
            if (focus < 0) {
                focus = Math.max(0, snapshot.finishedFiles() - 1);
            }
        }
        int first = focus < 0 ? 0 : Math.max(0, Math.min(focus - visible / 2, files.size() - visible));

        for (int row = 0; row < visible && first + row < files.size(); row++) {
            SyncProgress.FileProgress file = files.get(first + row);
            int y = top + row * lineHeight;
            if (file.status() == SyncProgress.FileStatus.IN_PROGRESS) {
                guiGraphics.fill(left - 2, y - 1, left + listWidth + 2, y + lineHeight - 1, 0x60FFFFFF);
            }
            String tag = switch (file.action()) {
                case ADD -> "+";
                case REPLACE -> "~";
                case DELETE -> "-";
            };
            String state = switch (file.status()) {
                case PENDING -> "";
                case IN_PROGRESS -> file.action() == SyncProgress.Action.DELETE
                        ? "..."
                        : Math.round(file.fraction() * 100) + "%";
                case DONE -> "ok";
                case FAILED -> "FAILED";
            };
            int color = switch (file.status()) {
                case PENDING -> 0x808080;
                case IN_PROGRESS -> 0xFFFF55;
                case DONE -> file.action() == SyncProgress.Action.DELETE ? 0xFF8855 : 0x55FF55;
                case FAILED -> 0xFF5555;
            };
            int stateWidth = this.font.width(state);
            guiGraphics.drawString(this.font, tag + " " + trim(file.path(), listWidth - stateWidth - 20), left, y, color);
            guiGraphics.drawString(this.font, state, left + listWidth - stateWidth, y, color);
        }

        if (files.size() > visible) {
            String more = first + 1 + "-" + Math.min(files.size(), first + visible) + " of " + files.size();
            guiGraphics.drawCenteredString(this.font, more, centerX, top + visible * lineHeight + 2, 0x808080);
        }
    }

    private static void drawBar(GuiGraphics guiGraphics, int left, int top, int width, int height, double ratio, int color) {
        guiGraphics.fill(left, top, left + width, top + height, 0xFF2B2B2B);
        int filled = (int) Math.round(width * Math.max(0.0, Math.min(1.0, ratio)));
        if (filled > 0) {
            guiGraphics.fill(left, top, left + filled, top + height, color);
        }
    }

    /** Cuts the start of a long path so the file name stays visible. */
    private String trim(String text, int maxWidth) {
        if (this.font.width(text) <= maxWidth) {
            return text;
        }
        String ellipsis = "...";
        String tail = text;
        while (tail.length() > 1 && this.font.width(ellipsis + tail) > maxWidth) {
            tail = tail.substring(1);
        }
        return ellipsis + tail;
    }

    static String formatBytes(long bytes) {
        if (bytes < 1024) {
            return bytes + " B";
        }
        if (bytes < 1024 * 1024) {
            return String.format("%.1f KB", bytes / 1024.0);
        }
        if (bytes < 1024L * 1024 * 1024) {
            return String.format("%.1f MB", bytes / (1024.0 * 1024));
        }
        return String.format("%.2f GB", bytes / (1024.0 * 1024 * 1024));
    }

    @Override
    public boolean isPauseScreen() {
        return false;
    }
}
