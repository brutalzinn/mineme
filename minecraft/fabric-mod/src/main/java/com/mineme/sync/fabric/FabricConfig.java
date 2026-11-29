package com.mineme.sync.fabric;

import org.slf4j.Logger;

import java.io.IOException;
import java.io.Reader;
import java.io.Writer;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.util.Properties;

/**
 * Fabric has no built-in config system, so settings live in a plain
 * {@code config/mineme.properties} file with the same two keys as Forge's
 * {@code mineme-common.toml}. Written with defaults on first launch.
 * Kept Java 8 compatible: Fabric 1.16 targets compile it too.
 */
public final class FabricConfig {

    private final String apiBaseUrl;
    private final String modpackSlug;

    public FabricConfig(String apiBaseUrl, String modpackSlug) {
        this.apiBaseUrl = apiBaseUrl;
        this.modpackSlug = modpackSlug;
    }

    public String apiBaseUrl() {
        return apiBaseUrl;
    }

    public String modpackSlug() {
        return modpackSlug;
    }

    static final String DEFAULT_API_BASE_URL = "";
    static final String DEFAULT_MODPACK_SLUG = "";

    public static FabricConfig load(Path file, Logger logger) {
        Properties props = new Properties();
        if (Files.exists(file)) {
            try (Reader reader = Files.newBufferedReader(file, StandardCharsets.UTF_8)) {
                props.load(reader);
            } catch (IOException e) {
                logger.warn("[MineMe] Could not read {}; using defaults.", file, e);
            }
        } else {
            props.setProperty("apiBaseUrl", DEFAULT_API_BASE_URL);
            props.setProperty("modpackSlug", DEFAULT_MODPACK_SLUG);
            try {
                Files.createDirectories(file.getParent());
                try (Writer writer = Files.newBufferedWriter(file, StandardCharsets.UTF_8)) {
                    props.store(writer, "MineMe modpack sync. apiBaseUrl: backend base URL; modpackSlug: modpack to sync. Leave blank to paste a pack link in game.");
                }
            } catch (IOException e) {
                logger.warn("[MineMe] Could not write default config {}.", file, e);
            }
        }
        return new FabricConfig(
                props.getProperty("apiBaseUrl", DEFAULT_API_BASE_URL).trim(),
                props.getProperty("modpackSlug", DEFAULT_MODPACK_SLUG).trim());
    }
}
