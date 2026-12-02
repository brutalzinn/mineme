package com.mineme.sync.core;

import com.sun.net.httpserver.HttpServer;
import org.junit.jupiter.api.AfterEach;
import org.junit.jupiter.api.Test;
import org.junit.jupiter.api.io.TempDir;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;

import java.net.InetSocketAddress;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.util.Arrays;
import java.util.Collections;
import java.util.concurrent.Executors;

import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertFalse;
import static org.junit.jupiter.api.Assertions.assertTrue;

/** Files removed from the pack in the web panel must disappear from the game directory. */
class ModpackSyncEngineDeleteTest {

    private static final Logger LOGGER = LoggerFactory.getLogger(ModpackSyncEngineDeleteTest.class);

    private HttpServer server;

    @TempDir
    Path gameDir;

    @AfterEach
    void stopServer() {
        if (server != null) {
            server.stop(0);
        }
    }

    private String serve(int status, String json) throws Exception {
        server = HttpServer.create(new InetSocketAddress("localhost", 0), 0);
        server.setExecutor(Executors.newSingleThreadExecutor());
        server.createContext("/api/modpacks/test-pack/diff", exchange -> {
            String query = exchange.getRequestURI().getQuery();
            boolean stale = query != null && query.contains("current_commit=stale");
            byte[] body = (stale ? "{\"error\":\"unknown_commit\"}" : json).getBytes(StandardCharsets.UTF_8);
            exchange.sendResponseHeaders(stale ? 409 : status, body.length);
            exchange.getResponseBody().write(body);
            exchange.close();
        });
        server.start();
        return "http://localhost:" + server.getAddress().getPort();
    }

    private static String manifest(String from, String deletes) {
        return "{\"modpack\":{\"slug\":\"test-pack\"},\"from_commit\":" + from + ",\"to_commit\":\"c2\","
                + "\"add\":[],\"modify\":[],\"delete\":[" + deletes + "]}";
    }

    @Test
    void incrementalDeleteRemovesFileAndForgetsIt() throws Exception {
        Path jar = Files.createDirectories(gameDir.resolve("mods")).resolve("old.jar");
        Files.write(jar, new byte[] {1});
        Path stateFile = gameDir.resolve("pack-state.json");
        new PackState("c1", "test-pack", Arrays.asList("mods/old.jar", "mods/keep.jar"), Collections.<String>emptyList())
                .save(stateFile);

        String url = serve(200, manifest("\"c1\"", "{\"path\":\"mods/old.jar\"}"));
        new ModpackSyncEngine(url, "test-pack", gameDir, stateFile, LOGGER).sync();

        assertFalse(Files.exists(jar));
        PackState state = PackState.load(stateFile);
        assertEquals("c2", state.commitId);
        assertEquals(Collections.singletonList("mods/keep.jar"), state.filesOrEmpty());
    }

    @Test
    void fullInstallAfterResetDeletesStaleManagedFilesOnly() throws Exception {
        Path mods = Files.createDirectories(gameDir.resolve("mods"));
        Files.write(mods.resolve("removed.jar"), new byte[] {1});
        Files.write(mods.resolve("users-own.jar"), new byte[] {1});
        Path stateFile = gameDir.resolve("pack-state.json");
        new PackState("stale", "test-pack", Collections.singletonList("mods/removed.jar"), Collections.<String>emptyList())
                .save(stateFile);

        String url = serve(200, manifest("null", ""));
        new ModpackSyncEngine(url, "test-pack", gameDir, stateFile, LOGGER).sync();

        assertFalse(Files.exists(mods.resolve("removed.jar")));
        assertTrue(Files.exists(mods.resolve("users-own.jar")));
        assertEquals("c2", PackState.load(stateFile).commitId);
    }

    @Test
    void failedDeleteStaysPendingAndIsRetriedNextLaunch() throws Exception {
        // A non-empty directory cannot be deleted, standing in for a jar locked by the game.
        Path locked = Files.createDirectories(gameDir.resolve("mods/locked.jar"));
        Files.write(locked.resolve("inner"), new byte[] {1});
        Path stateFile = gameDir.resolve("pack-state.json");
        new PackState("c1", "test-pack", Collections.singletonList("mods/locked.jar"), Collections.<String>emptyList())
                .save(stateFile);

        String url = serve(200, manifest("\"c1\"", "{\"path\":\"mods/locked.jar\"}"));
        new ModpackSyncEngine(url, "test-pack", gameDir, stateFile, LOGGER).sync();

        PackState state = PackState.load(stateFile);
        assertEquals("c2", state.commitId);
        assertEquals(Collections.singletonList("mods/locked.jar"), state.pendingDeletesOrEmpty());

        Files.delete(locked.resolve("inner"));
        server.stop(0);
        url = serve(200, manifest("\"c2\"", ""));
        new ModpackSyncEngine(url, "test-pack", gameDir, stateFile, LOGGER).sync();

        assertFalse(Files.exists(locked));
        assertTrue(PackState.load(stateFile).pendingDeletesOrEmpty().isEmpty());
    }

    @Test
    void deletingAFolderRemovesItButKeepsFoldersWithOtherFiles() throws Exception {
        Path pack = Files.createDirectories(gameDir.resolve("config/packmod/sub"));
        Files.write(pack.resolve("a.toml"), new byte[] {1});
        Files.write(gameDir.resolve("config/packmod/b.toml"), new byte[] {1});
        Files.write(gameDir.resolve("config/users.toml"), new byte[] {1});
        Path stateFile = gameDir.resolve("pack-state.json");
        new PackState("c1", "test-pack", Arrays.asList("config/packmod/sub/a.toml", "config/packmod/b.toml"),
                Collections.<String>emptyList()).save(stateFile);

        String url = serve(200, manifest("\"c1\"",
                "{\"path\":\"config/packmod/sub/a.toml\"},{\"path\":\"config/packmod/b.toml\"}"));
        new ModpackSyncEngine(url, "test-pack", gameDir, stateFile, LOGGER).sync();

        assertFalse(Files.exists(gameDir.resolve("config/packmod")));
        assertTrue(Files.exists(gameDir.resolve("config/users.toml")));
    }
}
