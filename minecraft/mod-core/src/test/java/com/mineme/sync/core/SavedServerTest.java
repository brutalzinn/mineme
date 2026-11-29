package com.mineme.sync.core;

import org.junit.jupiter.api.Test;
import org.junit.jupiter.api.io.TempDir;

import java.nio.file.Files;
import java.nio.file.Path;

import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertNull;

class SavedServerTest {

    @TempDir
    Path tempDir;

    @Test
    void roundTripsTheLink() throws Exception {
        Path file = tempDir.resolve("mineme/server.json");

        SavedServer.save(file, PackLink.parse("https://example.test/modpacks/demo-pack"));

        assertEquals("https://example.test/modpacks/demo-pack", SavedServer.load(file).toLink());
    }

    @Test
    void missingCorruptOrInvalidFilesLoadAsNull() throws Exception {
        assertNull(SavedServer.load(tempDir.resolve("missing.json")));
        assertNull(SavedServer.load(Files.writeString(tempDir.resolve("bad.json"), "{not json")));
        assertNull(SavedServer.load(Files.writeString(tempDir.resolve("odd.json"), "{\"link\":\"nope\"}")));
    }
}
