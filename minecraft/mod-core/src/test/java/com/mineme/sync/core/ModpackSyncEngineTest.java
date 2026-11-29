package com.mineme.sync.core;

import com.sun.net.httpserver.HttpServer;
import org.junit.jupiter.api.AfterEach;
import org.junit.jupiter.api.BeforeEach;
import org.junit.jupiter.api.Test;
import org.junit.jupiter.api.io.TempDir;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;

import java.net.InetSocketAddress;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.security.MessageDigest;
import java.util.HexFormat;
import java.util.Map;
import java.util.concurrent.ConcurrentHashMap;
import java.util.concurrent.Executors;

import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertFalse;
import static org.junit.jupiter.api.Assertions.assertNull;
import static org.junit.jupiter.api.Assertions.assertTrue;

/**
 * End-to-end behavior of one sync pass against a fake backend (JDK HttpServer):
 * installs, incremental updates, path safety, hash verification and offline handling.
 */
class ModpackSyncEngineTest {

    private static final Logger LOGGER = LoggerFactory.getLogger(ModpackSyncEngineTest.class);

    @TempDir
    Path tempDir;

    private Path gameDir;
    private Path stateFile;
    private HttpServer server;
    private String baseUrl;
    private SyncProgress progress;

    /** Diff response body and status served for the next request. */
    private volatile String diffBody = "{}";
    private volatile int diffStatus = 200;
    private final Map<String, byte[]> blobs = new ConcurrentHashMap<>();

    @BeforeEach
    void startServer() throws Exception {
        gameDir = Files.createDirectories(tempDir.resolve("game"));
        stateFile = gameDir.resolve("config/mineme/pack-state.json");
        progress = new SyncProgress();

        server = HttpServer.create(new InetSocketAddress("localhost", 0), 0);
        server.setExecutor(Executors.newFixedThreadPool(4));
        server.createContext("/api/modpacks/test-pack/diff", exchange -> {
            byte[] body = diffBody.getBytes(StandardCharsets.UTF_8);
            exchange.sendResponseHeaders(diffStatus, body.length);
            exchange.getResponseBody().write(body);
            exchange.close();
        });
        server.createContext("/blobs/", exchange -> {
            byte[] body = blobs.get(exchange.getRequestURI().getPath());
            if (body == null) {
                exchange.sendResponseHeaders(404, -1);
            } else {
                exchange.sendResponseHeaders(200, body.length);
                exchange.getResponseBody().write(body);
            }
            exchange.close();
        });
        server.start();
        baseUrl = "http://localhost:" + server.getAddress().getPort();
    }

    @AfterEach
    void stopServer() {
        server.stop(0);
    }

    @Test
    void fullInstallWritesFilesAtArbitraryPathsAndSavesState() throws Exception {
        String mod = entry("mods/a.jar", "jar-bytes");
        String cfg = entry("config/deep/b.toml", "key = 1");
        diffBody = manifest("c1", "[" + mod + "," + cfg + "]", "[]", "[]");

        sync();

        assertEquals("jar-bytes", Files.readString(gameDir.resolve("mods/a.jar")));
        assertEquals("key = 1", Files.readString(gameDir.resolve("config/deep/b.toml")));
        assertEquals("c1", PackState.load(stateFile).commitId);
        assertEquals(SyncProgress.Phase.CHANGES_APPLIED, progress.get().phase());
    }

    @Test
    void aNewPlayerPastesThePackLinkAndGetsTheFiles() throws Exception {
        diffBody = manifest("c1", "[" + entry("mods/a.jar", "jar-bytes") + "]", "[]", "[]");
        SyncLauncher launcher = new SyncLauncher(progress);
        launcher.init(gameDir, gameDir.resolve("config"), "", "", LOGGER);
        assertEquals(SyncProgress.Phase.NEEDS_LINK, progress.get().phase());

        assertNull(launcher.submitLink("  " + baseUrl + "/modpacks/test-pack  "));
        long deadline = System.currentTimeMillis() + 10_000;
        while (progress.get().phase() != SyncProgress.Phase.CHANGES_APPLIED && System.currentTimeMillis() < deadline) {
            Thread.sleep(20);
        }

        assertEquals(SyncProgress.Phase.CHANGES_APPLIED, progress.get().phase());
        assertEquals("jar-bytes", Files.readString(gameDir.resolve("mods/a.jar")));
        assertEquals("c1", PackState.load(stateFile).commitId);
        assertEquals(baseUrl + "/modpacks/test-pack",
                SavedServer.load(gameDir.resolve("config/mineme/server.json")).toLink());
    }

    @Test
    void incrementalSyncReplacesModifiedDeletesRemovedAndLeavesOthersAlone() throws Exception {
        new PackState("c1", "test-pack").save(stateFile);
        write("mods/keep.jar", "keep");
        write("mods/change.jar", "old");
        write("mods/gone.jar", "bye");
        diffBody = manifest("c2", "[]", "[" + entry("mods/change.jar", "new") + "]",
                "[{\"path\":\"mods/gone.jar\"}]");

        sync();

        assertEquals("keep", Files.readString(gameDir.resolve("mods/keep.jar")));
        assertEquals("new", Files.readString(gameDir.resolve("mods/change.jar")));
        assertFalse(Files.exists(gameDir.resolve("mods/gone.jar")));
        assertEquals("c2", PackState.load(stateFile).commitId);
    }

    @Test
    void refusesToWriteOrDeleteOutsideTheGameDirectory() throws Exception {
        Path outsider = Files.writeString(tempDir.resolve("victim.txt"), "safe");
        diffBody = manifest("c1", "[" + entry("../evil.jar", "evil") + "]", "[]",
                "[{\"path\":\"../victim.txt\"}]");

        sync();

        assertFalse(Files.exists(tempDir.resolve("evil.jar")));
        assertEquals("safe", Files.readString(outsider));
        assertNull(PackState.load(stateFile), "a refused file must not advance the commit pointer");
        assertEquals(SyncProgress.Phase.FAILED, progress.get().phase());
    }

    @Test
    void hashMismatchDiscardsTheDownloadAndKeepsTheOldCommit() throws Exception {
        new PackState("c1", "test-pack").save(stateFile);
        write("mods/a.jar", "original");
        blobs.put("/blobs/tampered", "tampered".getBytes(StandardCharsets.UTF_8));
        diffBody = manifest("c2", "[]",
                "[{\"path\":\"mods/a.jar\",\"hash\":\"" + sha1("expected") + "\",\"size\":8,"
                        + "\"url\":\"" + baseUrl + "/blobs/tampered\"}]", "[]");

        sync();

        assertEquals("original", Files.readString(gameDir.resolve("mods/a.jar")));
        assertFalse(Files.exists(gameDir.resolve("mods/a.jar.minemedownload")));
        assertEquals("c1", PackState.load(stateFile).commitId);
    }

    @Test
    void serverErrorIsSwallowedAndStateIsUntouched() throws Exception {
        new PackState("c1", "test-pack").save(stateFile);
        diffStatus = 500;
        diffBody = "{\"message\":\"boom\"}";

        sync();

        assertEquals("c1", PackState.load(stateFile).commitId);
        assertEquals(SyncProgress.Phase.UNREACHABLE, progress.get().phase());
    }

    @Test
    void unknownSlugAsksForAnotherLink() throws Exception {
        diffStatus = 404;
        diffBody = "{\"message\":\"Not Found\"}";

        sync();

        assertEquals(SyncProgress.Phase.UNREACHABLE, progress.get().phase());
        assertTrue(progress.get().statusMessage().contains("'test-pack' was not found"));
    }

    @Test
    void unreachableServerIsSwallowed() throws Exception {
        server.stop(0);

        sync();

        assertNull(PackState.load(stateFile));
        assertEquals(SyncProgress.Phase.UNREACHABLE, progress.get().phase());
    }

    @Test
    void upToDateManifestWritesNothingButRecordsTheCommit() throws Exception {
        diffBody = manifest("c1", "[]", "[]", "[]");

        sync();

        assertEquals("c1", PackState.load(stateFile).commitId);
        assertEquals(SyncProgress.Phase.UP_TO_DATE, progress.get().phase());
        try (var files = Files.list(gameDir)) {
            assertEquals(1, files.count(), "only config/ (holding the state file) should exist");
        }
    }

    @Test
    void blankSlugSkipsSyncWithoutContactingTheServer() {
        new ModpackSyncEngine(baseUrl, " ", gameDir, stateFile, LOGGER, progress).sync();

        assertEquals(SyncProgress.Phase.NEEDS_LINK, progress.get().phase());
        assertNull(PackState.load(stateFile));
    }

    @Test
    void sha1HexMatchesKnownVector() throws Exception {
        Path file = Files.writeString(tempDir.resolve("abc.txt"), "abc");

        assertEquals("a9993e364706816aba3e25717850c26c9cd0d89d", ModpackSyncEngine.sha1Hex(file));
    }

    private void sync() {
        new ModpackSyncEngine(baseUrl + "/", "test-pack", gameDir, stateFile, LOGGER, progress).sync();
    }

    private void write(String relative, String content) throws Exception {
        Path path = gameDir.resolve(relative);
        Files.createDirectories(path.getParent());
        Files.writeString(path, content);
    }

    /** Registers a blob on the fake server and returns its manifest entry JSON. */
    private String entry(String path, String content) throws Exception {
        String hash = sha1(content);
        blobs.put("/blobs/" + hash, content.getBytes(StandardCharsets.UTF_8));
        return "{\"path\":\"" + path + "\",\"hash\":\"" + hash + "\",\"size\":" + content.length()
                + ",\"url\":\"" + baseUrl + "/blobs/" + hash + "\"}";
    }

    private static String manifest(String toCommit, String add, String modify, String delete) {
        return "{\"modpack\":{\"slug\":\"test-pack\"},\"from_commit\":null,\"to_commit\":\"" + toCommit + "\","
                + "\"add\":" + add + ",\"modify\":" + modify + ",\"delete\":" + delete + "}";
    }

    private static String sha1(String content) throws Exception {
        return HexFormat.of().formatHex(
                MessageDigest.getInstance("SHA-1").digest(content.getBytes(StandardCharsets.UTF_8)));
    }
}
