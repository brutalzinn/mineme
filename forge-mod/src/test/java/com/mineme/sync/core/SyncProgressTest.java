package com.mineme.sync.core;

import com.sun.net.httpserver.HttpServer;
import org.junit.jupiter.api.AfterEach;
import org.junit.jupiter.api.Test;
import org.junit.jupiter.api.io.TempDir;
import org.slf4j.LoggerFactory;

import java.net.InetSocketAddress;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.util.concurrent.Executors;

import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertNull;
import static org.junit.jupiter.api.Assertions.assertTrue;

class SyncProgressTest {

    @TempDir
    Path tempDir;

    private HttpServer server;

    @AfterEach
    void stopServer() {
        if (server != null) {
            server.stop(0);
        }
    }

    @Test
    void tracksBytesPerFileAndOverall() {
        SyncProgress progress = new SyncProgress();
        progress.checking("Checking...");
        progress.planDownload("mods/a.jar", false, 100);
        progress.planDownload("mods/b.jar", true, 300);

        progress.downloadStarted("mods/a.jar", -1);
        progress.bytesReceived("mods/a.jar", 50);

        SyncProgress.Snapshot snapshot = progress.get();
        assertEquals(SyncProgress.Phase.DOWNLOADING, snapshot.phase());
        assertEquals("mods/a.jar", snapshot.currentFileName());
        assertEquals(0.5, snapshot.files().get(0).fraction(), 1e-9);
        assertEquals(50, snapshot.bytesDone());
        assertEquals(400, snapshot.bytesTotal());
        assertEquals(50 / 400.0, snapshot.overallFraction(), 1e-9);
        assertEquals("Downloading 0 of 2 files", snapshot.statusMessage());

        progress.bytesReceived("mods/a.jar", 50);
        progress.downloadFinished("mods/a.jar", true);

        snapshot = progress.get();
        assertEquals(1, snapshot.finishedFiles());
        assertEquals("Downloading 1 of 2 files", snapshot.statusMessage());
    }

    @Test
    void contentLengthOverridesManifestSizeAndUnknownSizesFallBackToFileCount() {
        SyncProgress progress = new SyncProgress();
        progress.checking("Checking...");
        progress.planDownload("a", false, 0);
        progress.planDownload("b", false, 0);

        assertEquals(0.0, progress.get().overallFraction(), 1e-9);

        progress.downloadStarted("a", 1000);
        assertEquals(1000, progress.get().files().get(0).bytesTotal());
        progress.bytesReceived("a", 1000);
        progress.downloadFinished("a", true);

        // "b" has no known size yet, so overall uses finished-file count.
        assertEquals(0.5, progress.get().overallFraction(), 1e-9);
    }

    @Test
    void summaryCountsAddedReplacedDeletedAndFailed() {
        SyncProgress progress = new SyncProgress();
        progress.checking("Checking...");
        progress.planDownload("new", false, 10);
        progress.planDownload("changed", true, 10);
        progress.planDownload("broken", false, 10);
        progress.planDelete("old");

        progress.deleting("old");
        progress.deleteFinished("old", true);
        for (String path : new String[] {"new", "changed"}) {
            progress.downloadStarted(path, -1);
            progress.bytesReceived(path, 10);
            progress.downloadFinished(path, true);
        }
        progress.downloadStarted("broken", -1);
        progress.downloadFinished("broken", false);
        progress.failed("One or more files failed.");

        SyncProgress.Snapshot snapshot = progress.get();
        assertEquals(SyncProgress.Phase.FAILED, snapshot.phase());
        assertNull(snapshot.currentFileName());
        assertEquals(1, snapshot.count(SyncProgress.Action.ADD, SyncProgress.FileStatus.DONE));
        assertEquals(1, snapshot.count(SyncProgress.Action.REPLACE, SyncProgress.FileStatus.DONE));
        assertEquals(1, snapshot.count(SyncProgress.Action.DELETE, SyncProgress.FileStatus.DONE));
        assertEquals(1, snapshot.failedFiles());
        assertEquals(4, snapshot.finishedFiles());
    }

    @Test
    void checkingStartsAFreshPass() {
        SyncProgress progress = new SyncProgress();
        progress.checking("first");
        progress.planDelete("x");
        progress.checking("again");
        assertTrue(progress.get().files().isEmpty());
    }

    @Test
    void engineReportsStreamedBytesForEveryFile() throws Exception {
        byte[] blob = new byte[200_000];
        for (int i = 0; i < blob.length; i++) {
            blob[i] = (byte) i;
        }
        Path blobFile = tempDir.resolve("blob.bin");
        Files.write(blobFile, blob);
        String hash = ModpackSyncEngine.sha1Hex(blobFile);

        Path gameDir = Files.createDirectories(tempDir.resolve("game"));
        Files.writeString(gameDir.resolve("old.txt"), "bye");
        Files.createDirectories(gameDir.resolve("mods"));
        Files.writeString(gameDir.resolve("mods/b.jar"), "outdated");

        server = HttpServer.create(new InetSocketAddress("localhost", 0), 0);
        server.setExecutor(Executors.newFixedThreadPool(4));
        String base = "http://localhost:" + server.getAddress().getPort();
        server.createContext("/blob", exchange -> {
            exchange.sendResponseHeaders(200, blob.length);
            exchange.getResponseBody().write(blob);
            exchange.close();
        });
        server.createContext("/api/modpacks/p/diff", exchange -> {
            String entry = "{\"path\":\"%s\",\"hash\":\"" + hash + "\",\"size\":0,\"url\":\"" + base + "/blob\"}";
            byte[] body = ("{\"to_commit\":\"c1\","
                    + "\"add\":[" + entry.formatted("mods/a.jar") + "],"
                    + "\"modify\":[" + entry.formatted("mods/b.jar") + "],"
                    + "\"delete\":[{\"path\":\"old.txt\"}]}").getBytes(StandardCharsets.UTF_8);
            exchange.sendResponseHeaders(200, body.length);
            exchange.getResponseBody().write(body);
            exchange.close();
        });
        server.start();

        SyncProgress progress = new SyncProgress();
        new ModpackSyncEngine(base, "p", gameDir, tempDir.resolve("state.json"),
                LoggerFactory.getLogger(SyncProgressTest.class), progress).sync();

        SyncProgress.Snapshot snapshot = progress.get();
        assertEquals(SyncProgress.Phase.CHANGES_APPLIED, snapshot.phase());
        assertEquals(3, snapshot.totalFiles());
        assertEquals(1, snapshot.count(SyncProgress.Action.ADD, SyncProgress.FileStatus.DONE));
        assertEquals(1, snapshot.count(SyncProgress.Action.REPLACE, SyncProgress.FileStatus.DONE));
        assertEquals(1, snapshot.count(SyncProgress.Action.DELETE, SyncProgress.FileStatus.DONE));
        assertEquals(2L * blob.length, snapshot.bytesDone());
        assertEquals(2L * blob.length, snapshot.bytesTotal());
        assertEquals(1.0, snapshot.overallFraction(), 1e-9);
    }
}
