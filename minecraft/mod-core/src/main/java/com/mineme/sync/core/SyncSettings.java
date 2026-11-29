package com.mineme.sync.core;

/**
 * Where the mod syncs from. JVM system properties win (automated runs and
 * launch scripts), then the pack link saved in game, then the loader's config
 * file. Loader configs default to blank, which means "ask the player".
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

    /**
     * Resolves the server to sync from, or null when nothing usable is set and
     * the player must paste a pack link.
     */
    public static PackLink resolve(String configuredUrl, String configuredSlug, PackLink saved) {
        String url = saved != null ? saved.apiBaseUrl() : configuredUrl;
        String slug = saved != null ? saved.slug() : configuredSlug;
        url = override(url, API_BASE_URL_PROPERTY);
        slug = override(slug, MODPACK_SLUG_PROPERTY);
        if (isBlank(url) || isBlank(slug)) {
            return null;
        }
        url = url.trim();
        while (url.endsWith("/")) {
            url = url.substring(0, url.length() - 1);
        }
        return new PackLink(url, slug.trim());
    }

    private static boolean isBlank(String value) {
        return value == null || value.trim().isEmpty();
    }
}
