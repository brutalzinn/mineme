package com.mineme.sync.core;

import com.sun.net.httpserver.HttpServer;
import org.junit.jupiter.api.AfterEach;
import org.junit.jupiter.api.Test;
import org.junit.jupiter.api.io.TempDir;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;

import java.net.InetSocketAddress;
import java.nio.charset.StandardCharsets;
import java.nio.file.Path;
import java.util.List;
import java.util.concurrent.CopyOnWriteArrayList;
import java.util.concurrent.Executors;

import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertNotNull;
import static org.junit.jupiter.api.Assertions.assertNull;
import static org.junit.jupiter.api.Assertions.assertTrue;

/**
 * Covers the self-healing behavior added for the "server no longer recognizes
 * our locally cached commit" case (HTTP 409 from the diff endpoint, e.g. after
 * a backend {@code migrate:fresh}): the engine must discard the stale commit,
 * retry exactly once as a fresh install (no {@code current_commit} param),
 * and NOT get permanently stuck doing nothing on every future launch.
 *
 * Uses the JDK's built-in {@link HttpServer} to stand in for the backend, so
 * this needs no extra mocking dependency beyond JUnit itself.
 */
class ModpackSyncEngineUnknownCommitTest {

    private static final Logger LOGGER = LoggerFactory.getLogger(ModpackSyncEngineUnknownCommitTest.class);

    private HttpServer server;
    private final List<String> requestedQueries = new CopyOnWriteArrayList<>();

    @TempDir
    Path tempDir;

    @AfterEach
    void stopServer() {
        if (server != null) {
            server.stop(0);
        }
    }

    @Test
    void selfHealsOnUnknownCommitByRetryingOnceWithNoCommit() throws Exception {
        server = HttpServer.create(new InetSocketAddress("localhost", 0), 0);
        server.setExecutor(Executors.newSingleThreadExecutor());
        server.createContext("/api/modpacks/test-pack/diff", exchange -> {
            String query = exchange.getRequestURI().getQuery();
            requestedQueries.add(query);

            byte[] body;
            int status;
            if (query != null && query.contains("current_commit=stale-commit")) {
                // Simulate the backend no longer recognizing the cached commit id.
                status = 409;
                body = "{\"error\":\"unknown_commit\",\"action\":\"reset\"}".getBytes(StandardCharsets.UTF_8);
            } else {
                // Fresh-install style request (no current_commit) succeeds with an empty diff.
                status = 200;
                body = ("{"
                        + "\"modpack\":{\"slug\":\"test-pack\",\"mc_version\":\"1.20.1\",\"loader_type\":\"forge\"},"
                        + "\"from_commit\":null,"
                        + "\"to_commit\":\"new-commit-456\","
                        + "\"add\":[],\"modify\":[],\"delete\":[]"
                        + "}").getBytes(StandardCharsets.UTF_8);
            }

            exchange.getResponseHeaders().add("Content-Type", "application/json");
            exchange.sendResponseHeaders(status, body.length);
            exchange.getResponseBody().write(body);
            exchange.close();
        });
        server.start();

        String baseUrl = "http://localhost:" + server.getAddress().getPort();

        Path stateFile = tempDir.resolve("pack-state.json");
        new PackState("stale-commit", "test-pack").save(stateFile);

        ModpackSyncEngine engine = new ModpackSyncEngine(baseUrl, "test-pack", tempDir, stateFile, LOGGER);
        engine.sync();

        // Exactly two requests reached the server: the original one carrying the stale
        // commit (which 409s), then exactly one retry with no current_commit at all.
        // If this were ever more than 2, that would mean a 409 retry loop.
        assertEquals(2, requestedQueries.size(), "expected exactly one retry after the 409");
        assertTrue(requestedQueries.get(0).contains("current_commit=stale-commit"),
                "first request should have carried the stale local commit id");
        assertNull(requestedQueries.get(1), "retry must omit current_commit entirely (fresh-install style)");

        // Self-healed: local state now reflects the new commit from the successful retry,
        // instead of staying stuck on the orphaned 'stale-commit' forever.
        PackState healed = PackState.load(stateFile);
        assertNotNull(healed, "pack-state.json should have been (re)written after the successful retry");
        assertEquals("new-commit-456", healed.commitId);

        // GUI-facing progress ended in a terminal, non-stuck phase (empty diff -> up to date).
        assertEquals(SyncProgress.Phase.UP_TO_DATE, SyncProgress.INSTANCE.get().phase());
    }
}
