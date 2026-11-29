package com.mineme.sync.core;

import java.util.Locale;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

/**
 * The single "pack link" a player pastes into the game, e.g.
 * {@code https://mineme.example.com/modpacks/demo-pack}. It carries both the
 * backend base URL and the modpack slug. The API form
 * ({@code .../api/modpacks/demo-pack/diff}) is accepted too.
 */
public final class PackLink {

    /** Path segment that precedes the slug, with an optional {@code /api} in front. */
    private static final Pattern MODPACK_PATH =
            Pattern.compile("^(.*?)(?:/api)?/modpacks/([A-Za-z0-9._-]+)(?:/.*)?$");

    public static final String INVALID =
            "That isn't a pack link. Copy it from the modpack page, e.g. https://example.com/modpacks/my-pack";

    private final String apiBaseUrl;
    private final String slug;

    public PackLink(String apiBaseUrl, String slug) {
        this.apiBaseUrl = apiBaseUrl;
        this.slug = slug;
    }

    public String apiBaseUrl() {
        return apiBaseUrl;
    }

    public String slug() {
        return slug;
    }

    /** Canonical link, used to pre-fill the input. */
    public String toLink() {
        return apiBaseUrl + "/modpacks/" + slug;
    }

    /** Parses a pasted link, or returns null when it isn't one. */
    public static PackLink parse(String raw) {
        if (raw == null) {
            return null;
        }
        String link = raw.trim();
        int cut = indexOfAny(link, '?', '#');
        if (cut >= 0) {
            link = link.substring(0, cut);
        }
        while (link.endsWith("/")) {
            link = link.substring(0, link.length() - 1);
        }
        String lower = link.toLowerCase(Locale.ROOT);
        if (!lower.startsWith("http://") && !lower.startsWith("https://")) {
            return null;
        }
        int pathStart = link.indexOf('/', link.indexOf("://") + 3);
        if (pathStart < 0) {
            return null;
        }
        String host = link.substring(0, pathStart);
        if (host.length() <= link.indexOf("://") + 3 || host.contains(" ")) {
            return null;
        }
        Matcher matcher = MODPACK_PATH.matcher(link.substring(pathStart));
        if (!matcher.matches()) {
            return null;
        }
        return new PackLink(host + matcher.group(1), matcher.group(2));
    }

    private static int indexOfAny(String text, char a, char b) {
        int i = text.indexOf(a);
        int j = text.indexOf(b);
        if (i < 0) {
            return j;
        }
        return j < 0 ? i : Math.min(i, j);
    }
}
