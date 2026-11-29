package com.mineme.sync.core;

import java.util.ArrayList;
import java.util.Collections;
import java.util.List;

/**
 * Version-free layout of the sync progress screen.
 *
 * Turns a {@link SyncProgress.Snapshot} into a flat list of draw operations
 * (filled rectangles and strings) plus which buttons to show, so every
 * Minecraft version only needs a tiny renderer that maps {@link DrawOp}s onto
 * its own GUI API (GuiScreen in 1.12, MatrixStack/PoseStack in 1.16-1.19,
 * GuiGraphics in 1.20+). All layout, text and color decisions live here and are
 * unit tested without Minecraft.
 */
public final class SyncScreenModel {

    /** Measures rendered text width in pixels with the game's font. */
    public interface TextWidth {
        int of(String text);
    }

    /** What the screen should do with its buttons / itself for a phase. */
    public enum Buttons {
        /** Sync still running: no buttons. */
        NONE,
        /** Hand straight back to the title screen. */
        CLOSE,
        /** Failed after touching files: a single "Continue" button. */
        CONTINUE,
        /** Changes applied: "Restart Game" and "Continue Without Restarting". */
        RESTART_OR_CONTINUE,
        /** No usable server: pack link text field, "Save" and "Play offline". */
        LINK_FORM
    }

    /** One primitive draw call. Colors are 0xRRGGBB for text, 0xAARRGGBB for rectangles. */
    public static final class DrawOp {
        public enum Kind { RECT, TEXT, CENTERED_TEXT }

        public final Kind kind;
        public final int x1;
        public final int y1;
        public final int x2;
        public final int y2;
        public final int color;
        public final String text;

        private DrawOp(Kind kind, int x1, int y1, int x2, int y2, int color, String text) {
            this.kind = kind;
            this.x1 = x1;
            this.y1 = y1;
            this.x2 = x2;
            this.y2 = y2;
            this.color = color;
            this.text = text;
        }

        static DrawOp rect(int x1, int y1, int x2, int y2, int color) {
            return new DrawOp(Kind.RECT, x1, y1, x2, y2, color, null);
        }

        static DrawOp text(String text, int x, int y, int color) {
            return new DrawOp(Kind.TEXT, x, y, x, y, color, text);
        }

        static DrawOp centered(String text, int centerX, int y, int color) {
            return new DrawOp(Kind.CENTERED_TEXT, centerX, y, centerX, y, color, text);
        }
    }

    public static final String TITLE = "Syncing Modpack...";
    public static final String RESTART_UNAVAILABLE =
            "Automatic restart isn't available on this system; please restart Minecraft manually.";
    public static final int BUTTON_WIDTH = 200;
    public static final int BUTTON_HEIGHT = 20;

    public static final String LINK_TITLE = "Connect to a modpack";
    public static final String LINK_HELP = "Paste the pack link from the MineMe website and click Save.";
    public static final String SAVE = "Save";
    public static final String PLAY_OFFLINE = "Play offline";
    public static final String CHANGE_SERVER = "Change server";
    /** Max characters the pack link field accepts. */
    public static final int LINK_MAX_LENGTH = 256;
    public static final int LINK_BUTTON_WIDTH = 150;

    private SyncScreenModel() {
    }

    /**
     * System property that turns the sync screen off (sync still runs). Used by
     * automated game runs, where a screen waiting for a click would stall the client.
     */
    public static final String DISABLE_SCREEN_PROPERTY = "mineme.disableSyncScreen";

    /** Whether the first title screen should be swapped for the sync screen. */
    public static boolean shouldShowSyncScreen(SyncProgress.Phase phase) {
        if (Boolean.getBoolean(DISABLE_SCREEN_PROPERTY)) {
            return false;
        }
        // Sync already finished (or failed) with nothing worth showing. NEEDS_LINK and
        // UNREACHABLE are shown: the player can paste a (new) pack link or play offline.
        return phase != SyncProgress.Phase.UP_TO_DATE && phase != SyncProgress.Phase.FAILED;
    }

    /** Which buttons the screen should show for this snapshot. */
    public static Buttons buttonsFor(SyncProgress.Snapshot snapshot) {
        switch (snapshot.phase()) {
            case UP_TO_DATE:
                return Buttons.CLOSE;
            case FAILED:
                // Offline / bad response before any file was touched: nothing worth showing.
                return snapshot.files().isEmpty() ? Buttons.CLOSE : Buttons.CONTINUE;
            case CHANGES_APPLIED:
                return Buttons.RESTART_OR_CONTINUE;
            case NEEDS_LINK:
            case UNREACHABLE:
                return Buttons.LINK_FORM;
            default:
                return Buttons.NONE;
        }
    }

    /** Top edge of the button row; buttons sit under the file list. */
    public static int buttonTop(int screenHeight) {
        return screenHeight - 56;
    }

    /** Top edge of the "Change server" button, under the button row. */
    public static int changeServerTop(int screenHeight) {
        return buttonTop(screenHeight) + BUTTON_HEIGHT + 4;
    }

    private static int linkFormTop(int screenHeight) {
        return Math.max(8, screenHeight / 2 - 50);
    }

    public static int linkFieldWidth(int screenWidth) {
        return Math.min(320, screenWidth - 40);
    }

    public static int linkFieldLeft(int screenWidth) {
        return screenWidth / 2 - linkFieldWidth(screenWidth) / 2;
    }

    public static int linkFieldTop(int screenHeight) {
        return linkFormTop(screenHeight) + 44;
    }

    /** Top of the "Save" / "Play offline" row; Save sits left of center, Play offline right. */
    public static int linkButtonsTop(int screenHeight) {
        return linkFieldTop(screenHeight) + BUTTON_HEIGHT + 10;
    }

    public static int saveButtonLeft(int screenWidth) {
        return screenWidth / 2 - LINK_BUTTON_WIDTH - 4;
    }

    public static int playOfflineButtonLeft(int screenWidth) {
        return screenWidth / 2 + 4;
    }

    /**
     * Lays out the pack link form's text (the field and buttons are widgets
     * placed with {@link #linkFieldTop} etc.).
     *
     * @param formError validation error from the last Save; may be null
     */
    public static List<DrawOp> linkFormLayout(SyncProgress.Snapshot snapshot, int width, int height,
            String formError) {
        List<DrawOp> ops = new ArrayList<>();
        int centerX = width / 2;
        int top = linkFormTop(height);
        ops.add(DrawOp.centered(LINK_TITLE, centerX, top, 0xFFFFFF));
        ops.add(DrawOp.centered(LINK_HELP, centerX, top + 14, 0xA0A0A0));
        String error = formError != null ? formError
                : snapshot.phase() == SyncProgress.Phase.UNREACHABLE ? snapshot.statusMessage() : null;
        if (error != null && !error.isEmpty()) {
            ops.add(DrawOp.centered(error, centerX, top + 28, 0xFF5555));
        }
        return Collections.unmodifiableList(ops);
    }

    /**
     * Lays out the whole screen.
     *
     * @param errorMessage shown in red in place of the status line (e.g. restart failed); may be null
     */
    public static List<DrawOp> layout(SyncProgress.Snapshot snapshot, int width, int height, TextWidth font,
            String errorMessage) {
        List<DrawOp> ops = new ArrayList<>();
        int centerX = width / 2;

        ops.add(DrawOp.centered(TITLE, centerX, 16, 0xFFFFFF));
        String status = errorMessage != null ? errorMessage : snapshot.statusMessage();
        ops.add(DrawOp.centered(status, centerX, 30, errorMessage != null ? 0xFF5555 : 0xA0A0A0));

        if (snapshot.totalFiles() > 0) {
            int y = overall(ops, snapshot, width, centerX, 44);
            y = currentFile(ops, snapshot, width, centerX, y, font);
            fileList(ops, snapshot, width, height, centerX, y + 4, font);
        }
        return Collections.unmodifiableList(ops);
    }

    static boolean isFinished(SyncProgress.Snapshot snapshot) {
        return snapshot.phase() == SyncProgress.Phase.CHANGES_APPLIED
                || snapshot.phase() == SyncProgress.Phase.FAILED;
    }

    private static int barWidth(int width) {
        return Math.min(300, width - 40);
    }

    private static int overall(List<DrawOp> ops, SyncProgress.Snapshot snapshot, int width, int centerX, int y) {
        int barWidth = barWidth(width);
        bar(ops, centerX - barWidth / 2, y, barWidth, 8, snapshot.overallFraction(), 0xFF55AA55);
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
        ops.add(DrawOp.centered(line, centerX, y, 0xFFFFFF));
        return y + 12;
    }

    static String summary(SyncProgress.Snapshot snapshot) {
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

    private static int currentFile(List<DrawOp> ops, SyncProgress.Snapshot snapshot, int width, int centerX, int y,
            TextWidth font) {
        String current = snapshot.currentFileName();
        if (current == null || isFinished(snapshot)) {
            return y;
        }
        SyncProgress.FileProgress file = null;
        for (SyncProgress.FileProgress candidate : snapshot.files()) {
            if (candidate.path().equals(current)) {
                file = candidate;
                break;
            }
        }
        if (file == null || file.action() == SyncProgress.Action.DELETE) {
            return y;
        }
        int barWidth = barWidth(width);
        bar(ops, centerX - barWidth / 2, y, barWidth, 4, file.fraction(), 0xFF5599FF);
        y += 7;
        String bytes = file.bytesTotal() > 0
                ? formatBytes(file.bytesDone()) + " / " + formatBytes(file.bytesTotal())
                        + " (" + Math.round(file.fraction() * 100) + "%)"
                : formatBytes(file.bytesDone());
        ops.add(DrawOp.centered(trim(current, barWidth - 80, font) + "  " + bytes, centerX, y, 0xA0A0A0));
        return y + 12;
    }

    /** Scrolling list of every file; keeps the in-progress file in view, shows the top once finished. */
    private static void fileList(List<DrawOp> ops, SyncProgress.Snapshot snapshot, int width, int height,
            int centerX, int top, TextWidth font) {
        List<SyncProgress.FileProgress> files = snapshot.files();
        int bottom = buttonTop(height) - 6;
        int lineHeight = 10;
        int visible = Math.max(1, (bottom - top) / lineHeight);
        int listWidth = Math.min(360, width - 20);
        int left = centerX - listWidth / 2;

        ops.add(DrawOp.rect(left - 2, top - 2, left + listWidth + 2, top + visible * lineHeight + 1, 0x80000000));

        int first = firstVisibleRow(snapshot, visible);
        for (int row = 0; row < visible && first + row < files.size(); row++) {
            SyncProgress.FileProgress file = files.get(first + row);
            int y = top + row * lineHeight;
            if (file.status() == SyncProgress.FileStatus.IN_PROGRESS) {
                ops.add(DrawOp.rect(left - 2, y - 1, left + listWidth + 2, y + lineHeight - 1, 0x60FFFFFF));
            }
            String state = stateLabel(file);
            int color = colorFor(file);
            int stateWidth = font.of(state);
            ops.add(DrawOp.text(tag(file.action()) + " " + trim(file.path(), listWidth - stateWidth - 20, font),
                    left, y, color));
            ops.add(DrawOp.text(state, left + listWidth - stateWidth, y, color));
        }

        if (files.size() > visible) {
            String more = (first + 1) + "-" + Math.min(files.size(), first + visible) + " of " + files.size();
            ops.add(DrawOp.centered(more, centerX, top + visible * lineHeight + 2, 0x808080));
        }
    }

    /** First list row to show so the in-progress file stays roughly centered. */
    static int firstVisibleRow(SyncProgress.Snapshot snapshot, int visible) {
        if (isFinished(snapshot)) {
            return 0;
        }
        List<SyncProgress.FileProgress> files = snapshot.files();
        int focus = -1;
        for (int i = 0; i < files.size(); i++) {
            if (files.get(i).status() == SyncProgress.FileStatus.IN_PROGRESS) {
                focus = i;
                break;
            }
        }
        if (focus < 0) {
            focus = Math.max(0, snapshot.finishedFiles() - 1);
        }
        return Math.max(0, Math.min(focus - visible / 2, files.size() - visible));
    }

    static String tag(SyncProgress.Action action) {
        switch (action) {
            case ADD:
                return "+";
            case REPLACE:
                return "~";
            default:
                return "-";
        }
    }

    static String stateLabel(SyncProgress.FileProgress file) {
        switch (file.status()) {
            case IN_PROGRESS:
                return file.action() == SyncProgress.Action.DELETE ? "..." : Math.round(file.fraction() * 100) + "%";
            case DONE:
                return "ok";
            case FAILED:
                return "FAILED";
            default:
                return "";
        }
    }

    static int colorFor(SyncProgress.FileProgress file) {
        switch (file.status()) {
            case IN_PROGRESS:
                return 0xFFFF55;
            case DONE:
                return file.action() == SyncProgress.Action.DELETE ? 0xFF8855 : 0x55FF55;
            case FAILED:
                return 0xFF5555;
            default:
                return 0x808080;
        }
    }

    private static void bar(List<DrawOp> ops, int left, int top, int width, int height, double ratio, int color) {
        ops.add(DrawOp.rect(left, top, left + width, top + height, 0xFF2B2B2B));
        int filled = (int) Math.round(width * Math.max(0.0, Math.min(1.0, ratio)));
        if (filled > 0) {
            ops.add(DrawOp.rect(left, top, left + filled, top + height, color));
        }
    }

    /** Cuts the start of a long path so the file name stays visible. */
    static String trim(String text, int maxWidth, TextWidth font) {
        if (font.of(text) <= maxWidth) {
            return text;
        }
        String ellipsis = "...";
        String tail = text;
        while (tail.length() > 1 && font.of(ellipsis + tail) > maxWidth) {
            tail = tail.substring(1);
        }
        return ellipsis + tail;
    }

    public static String formatBytes(long bytes) {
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
}
