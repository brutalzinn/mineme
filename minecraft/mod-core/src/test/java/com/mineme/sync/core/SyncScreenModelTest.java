package com.mineme.sync.core;

import org.junit.jupiter.api.Test;

import java.util.List;
import java.util.stream.Collectors;

import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertFalse;
import static org.junit.jupiter.api.Assertions.assertTrue;

class SyncScreenModelTest {

    /** 6px per character, like a monospace stand-in for the game font. */
    private static final SyncScreenModel.TextWidth FONT = text -> text.length() * 6;

    @Test
    void buttonsFollowThePhase() {
        SyncProgress progress = new SyncProgress();
        progress.checking("Checking...");
        assertEquals(SyncScreenModel.Buttons.NONE, SyncScreenModel.buttonsFor(progress.get()));

        progress.upToDate("c1");
        assertEquals(SyncScreenModel.Buttons.CLOSE, SyncScreenModel.buttonsFor(progress.get()));

        progress.checking("Checking...");
        progress.failed("offline");
        assertEquals(SyncScreenModel.Buttons.CLOSE, SyncScreenModel.buttonsFor(progress.get()),
                "failing before touching any file goes straight back to the title screen");

        progress.checking("Checking...");
        progress.planDownload("mods/a.jar", false, 10);
        progress.downloadFinished("mods/a.jar", false);
        progress.failed("hash mismatch");
        assertEquals(SyncScreenModel.Buttons.CONTINUE, SyncScreenModel.buttonsFor(progress.get()));

        progress.checking("Checking...");
        progress.planDownload("mods/a.jar", false, 10);
        progress.downloadFinished("mods/a.jar", true);
        progress.changesApplied("c2");
        assertEquals(SyncScreenModel.Buttons.RESTART_OR_CONTINUE, SyncScreenModel.buttonsFor(progress.get()));
    }

    @Test
    void layoutShowsProgressAndEveryFileWithItsState() {
        SyncProgress progress = new SyncProgress();
        progress.checking("Checking...");
        progress.planDownload("mods/a.jar", false, 1024);
        progress.planDownload("config/b.toml", true, 1024);
        progress.planDelete("mods/old.jar");
        progress.downloadStarted("mods/a.jar", 1024);
        progress.bytesReceived("mods/a.jar", 512);

        List<String> texts = texts(SyncScreenModel.layout(progress.get(), 854, 480, FONT, null));

        assertTrue(texts.contains(SyncScreenModel.TITLE));
        assertTrue(texts.contains("0 of 3 files  -  512 B / 2.0 KB  (25%)"), texts.toString());
        assertTrue(texts.contains("+ mods/a.jar"));
        assertTrue(texts.contains("50%"));
        assertTrue(texts.contains("~ config/b.toml"));
        assertTrue(texts.contains("- mods/old.jar"));
    }

    @Test
    void finishedPassShowsASummaryAndErrorReplacesTheStatusLine() {
        SyncProgress progress = new SyncProgress();
        progress.checking("Checking...");
        progress.planDownload("mods/a.jar", false, 4);
        progress.planDelete("mods/old.jar");
        progress.downloadStarted("mods/a.jar", 4);
        progress.bytesReceived("mods/a.jar", 4);
        progress.downloadFinished("mods/a.jar", true);
        progress.deleting("mods/old.jar");
        progress.deleteFinished("mods/old.jar", true);
        progress.changesApplied("c2");

        List<SyncScreenModel.DrawOp> ops = SyncScreenModel.layout(progress.get(), 854, 480, FONT, "restart failed");
        List<String> texts = texts(ops);

        assertTrue(texts.contains("1 added, 1 deleted  -  4 B downloaded"), texts.toString());
        SyncScreenModel.DrawOp status = ops.get(1);
        assertEquals("restart failed", status.text);
        assertEquals(0xFF5555, status.color);
    }

    @Test
    void longPathsKeepTheFileNameVisible() {
        String trimmed = SyncScreenModel.trim("config/some/very/deep/folder/file.toml", 90, FONT);

        assertTrue(trimmed.startsWith("..."));
        assertTrue(trimmed.endsWith("file.toml"));
        assertTrue(FONT.of(trimmed) <= 90);
    }

    @Test
    void listScrollsToKeepTheActiveFileInView() {
        SyncProgress progress = new SyncProgress();
        progress.checking("Checking...");
        for (int i = 0; i < 50; i++) {
            progress.planDownload("mods/m" + i + ".jar", false, 1);
        }
        progress.downloadStarted("mods/m30.jar", 1);

        assertEquals(25, SyncScreenModel.firstVisibleRow(progress.get(), 10));
    }

    @Test
    void formatsByteSizes() {
        assertEquals("512 B", SyncScreenModel.formatBytes(512));
        assertEquals("1.5 KB", SyncScreenModel.formatBytes(1536));
        assertEquals("2.0 MB", SyncScreenModel.formatBytes(2L * 1024 * 1024));
    }

    @Test
    void syncScreenIsShownOnlyWhileSyncIsStillWorthWatching() {
        assertTrue(SyncScreenModel.shouldShowSyncScreen(SyncProgress.Phase.CHECKING));
        assertTrue(SyncScreenModel.shouldShowSyncScreen(SyncProgress.Phase.CHANGES_APPLIED));
        assertFalse(SyncScreenModel.shouldShowSyncScreen(SyncProgress.Phase.UP_TO_DATE));
        assertFalse(SyncScreenModel.shouldShowSyncScreen(SyncProgress.Phase.FAILED));
        assertTrue(SyncScreenModel.shouldShowSyncScreen(SyncProgress.Phase.NEEDS_LINK));
        assertTrue(SyncScreenModel.shouldShowSyncScreen(SyncProgress.Phase.UNREACHABLE));
    }

    @Test
    void missingOrUnreachableServerShowsTheLinkFormWithTheReason() {
        SyncProgress progress = new SyncProgress();
        progress.needsLink("");
        assertEquals(SyncScreenModel.Buttons.LINK_FORM, SyncScreenModel.buttonsFor(progress.get()));
        assertEquals(List.of(SyncScreenModel.LINK_TITLE, SyncScreenModel.LINK_HELP),
                texts(SyncScreenModel.linkFormLayout(progress.get(), 400, 300, null)));

        progress.unreachable("Could not reach the modpack server at http://x.test.");
        assertEquals(SyncScreenModel.Buttons.LINK_FORM, SyncScreenModel.buttonsFor(progress.get()));
        assertTrue(texts(SyncScreenModel.linkFormLayout(progress.get(), 400, 300, null))
                .contains("Could not reach the modpack server at http://x.test."));
        assertTrue(texts(SyncScreenModel.linkFormLayout(progress.get(), 400, 300, PackLink.INVALID))
                .contains(PackLink.INVALID));
    }

    @Test
    void syncScreenCanBeDisabledForAutomatedGameRuns() {
        System.setProperty(SyncScreenModel.DISABLE_SCREEN_PROPERTY, "true");
        try {
            assertFalse(SyncScreenModel.shouldShowSyncScreen(SyncProgress.Phase.CHECKING));
        } finally {
            System.clearProperty(SyncScreenModel.DISABLE_SCREEN_PROPERTY);
        }
    }

    private static List<String> texts(List<SyncScreenModel.DrawOp> ops) {
        return ops.stream().filter(op -> op.text != null).map(op -> op.text).collect(Collectors.toList());
    }
}
