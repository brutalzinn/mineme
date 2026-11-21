package com.mineme.sync.core;

/**
 * JVM system properties that override the loader's config file, so automated
 * runs and launch scripts can point any loader at a backend without writing
 * that loader's config format.
 */
public final class SyncSettings {

    public static final String API_BASE_URL_PROPERTY = "mineme.apiBaseUrl";
    public static final String MODPACK_SLUG_PROPERTY = "mineme.modpackSlug";

    private SyncSettings() {
    }

    /** The system property's value when set and not blank, otherwise {@code configured}. */
    public static String override(String configured, String property) {
        String value = System.getProperty(property);
        return value == null || value.trim().isEmpty() ? configured : value.trim();
    }
}
