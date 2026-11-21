package com.mineme.sync.core;

import org.junit.jupiter.api.Test;
import org.junit.jupiter.api.io.TempDir;

import java.nio.file.Files;
import java.nio.file.Path;

import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertNull;

class PackStateTest {

    @TempDir
    Path tempDir;

    @Test
    void savesAndLoadsRoundTripCreatingParentDirectories() throws Exception {
        Path stateFile = tempDir.resolve("config/mineme/pack-state.json");

        new PackState("abc123def456", "demo-pack").save(stateFile);
        PackState loaded = PackState.load(stateFile);

        assertEquals("abc123def456", loaded.commitId);
        assertEquals("demo-pack", loaded.modpackSlug);
    }

    @Test
    void missingFileLoadsAsNoState() {
        assertNull(PackState.load(tempDir.resolve("nope.json")));
        assertNull(PackState.load(null));
    }

    @Test
    void corruptFileLoadsAsNoStateInsteadOfThrowing() throws Exception {
        Path stateFile = tempDir.resolve("pack-state.json");
        Files.writeString(stateFile, "{not json");

        assertNull(PackState.load(stateFile));
    }
}
