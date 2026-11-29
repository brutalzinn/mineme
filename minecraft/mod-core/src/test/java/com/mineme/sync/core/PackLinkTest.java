package com.mineme.sync.core;

import org.junit.jupiter.api.Test;

import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertNull;

class PackLinkTest {

    @Test
    void splitsAPackPageLinkIntoServerAndSlug() {
        PackLink link = PackLink.parse("  https://mineme.example.com/modpacks/demo-pack/  ");

        assertEquals("https://mineme.example.com", link.apiBaseUrl());
        assertEquals("demo-pack", link.slug());
        assertEquals("https://mineme.example.com/modpacks/demo-pack", link.toLink());
    }

    @Test
    void keepsPortAndPathPrefixAndDropsQueryAndTrailingPages() {
        PackLink link = PackLink.parse("http://192.168.0.5:8000/mineme/modpacks/my_pack.v2/edit?tab=files#x");

        assertEquals("http://192.168.0.5:8000/mineme", link.apiBaseUrl());
        assertEquals("my_pack.v2", link.slug());
    }

    @Test
    void acceptsTheApiDiffUrl() {
        PackLink link = PackLink.parse("http://localhost:8000/api/modpacks/demo-pack/diff?current_commit=abc");

        assertEquals("http://localhost:8000", link.apiBaseUrl());
        assertEquals("demo-pack", link.slug());
    }

    @Test
    void rejectsTextThatIsNotAPackLink() {
        assertNull(PackLink.parse(null));
        assertNull(PackLink.parse(""));
        assertNull(PackLink.parse("demo-pack"));
        assertNull(PackLink.parse("mineme.example.com/modpacks/demo-pack"));
        assertNull(PackLink.parse("ftp://mineme.example.com/modpacks/demo-pack"));
        assertNull(PackLink.parse("https://mineme.example.com/"));
        assertNull(PackLink.parse("https://mineme.example.com/modpacks/"));
        assertNull(PackLink.parse("https:///modpacks/demo-pack"));
    }
}
