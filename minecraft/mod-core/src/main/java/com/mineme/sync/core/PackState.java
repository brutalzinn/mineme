package com.mineme.sync.core;

import com.google.gson.Gson;
import com.google.gson.GsonBuilder;
import com.google.gson.JsonSyntaxException;

import java.io.IOException;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;

/**
 * Local record of the last modpack commit this client successfully synced to.
 * Persisted as {@code pack-state.json} in the mod's config directory.
 */
public class PackState {

    private static final Gson GSON = new GsonBuilder().setPrettyPrinting().create();

    public String commitId;
    public String modpackSlug;

    public PackState() {
    }

    public PackState(String commitId, String modpackSlug) {
        this.commitId = commitId;
        this.modpackSlug = modpackSlug;
    }

    /**
     * Loads the pack state from disk, or returns {@code null} if the file does not
     * exist or cannot be parsed (treated the same as "no local state yet").
     */
    public static PackState load(Path stateFile) {
        if (stateFile == null || !Files.isRegularFile(stateFile)) {
            return null;
        }
        try {
            String json = new String(Files.readAllBytes(stateFile), StandardCharsets.UTF_8);
            return GSON.fromJson(json, PackState.class);
        } catch (IOException | JsonSyntaxException e) {
            return null;
        }
    }

    public void save(Path stateFile) throws IOException {
        Path parent = stateFile.getParent();
        if (parent != null) {
            Files.createDirectories(parent);
        }
        Files.write(stateFile, GSON.toJson(this).getBytes(StandardCharsets.UTF_8));
    }
}
