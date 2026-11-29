package com.mineme.sync.core;

import com.google.gson.Gson;
import com.google.gson.GsonBuilder;
import com.google.gson.JsonParseException;

import java.io.IOException;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;

/**
 * The pack link the player saved in game, persisted as
 * {@code config/mineme/server.json} so nobody has to edit a config file.
 */
public final class SavedServer {

    private static final Gson GSON = new GsonBuilder().setPrettyPrinting().create();

    public String link;

    public SavedServer() {
    }

    public SavedServer(String link) {
        this.link = link;
    }

    /** The saved link, or null when the file is missing, unreadable or not a valid link. */
    public static PackLink load(Path file) {
        if (file == null || !Files.isRegularFile(file)) {
            return null;
        }
        try {
            SavedServer saved = GSON.fromJson(new String(Files.readAllBytes(file), StandardCharsets.UTF_8),
                    SavedServer.class);
            return saved == null ? null : PackLink.parse(saved.link);
        } catch (IOException | JsonParseException e) {
            return null;
        }
    }

    public static void save(Path file, PackLink link) throws IOException {
        Path parent = file.getParent();
        if (parent != null) {
            Files.createDirectories(parent);
        }
        Files.write(file, GSON.toJson(new SavedServer(link.toLink())).getBytes(StandardCharsets.UTF_8));
    }
}
