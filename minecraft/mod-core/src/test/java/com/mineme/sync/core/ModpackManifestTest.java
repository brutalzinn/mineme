package com.mineme.sync.core;

import com.google.gson.Gson;
import org.junit.jupiter.api.Test;

import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertTrue;

class ModpackManifestTest {

    @Test
    void parsesTheDiffApiPayload() {
        String json = "{"
                + "\"modpack\":{\"slug\":\"demo-pack\",\"mc_version\":\"1.20.1\",\"loader_type\":\"forge\"},"
                + "\"from_commit\":\"aaa\",\"to_commit\":\"bbb\","
                + "\"add\":[{\"path\":\"config/x.toml\",\"hash\":\"h1\",\"size\":12,\"url\":\"http://x/b\"}],"
                + "\"modify\":[],"
                + "\"delete\":[{\"path\":\"mods/old.jar\"}]"
                + "}";

        ModpackManifest manifest = new Gson().fromJson(json, ModpackManifest.class);

        assertEquals("demo-pack", manifest.modpack.slug);
        assertEquals("bbb", manifest.to_commit);
        assertEquals("config/x.toml", manifest.addOrEmpty().get(0).path);
        assertEquals(12, manifest.addOrEmpty().get(0).size);
        assertEquals("mods/old.jar", manifest.deleteOrEmpty().get(0).path);
    }

    @Test
    void missingListsAreTreatedAsEmpty() {
        ModpackManifest manifest = new Gson().fromJson("{\"to_commit\":\"bbb\"}", ModpackManifest.class);

        assertTrue(manifest.addOrEmpty().isEmpty());
        assertTrue(manifest.modifyOrEmpty().isEmpty());
        assertTrue(manifest.deleteOrEmpty().isEmpty());
    }
}
