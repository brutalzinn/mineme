package com.mineme.sync.core;

import org.junit.jupiter.api.Test;

import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertNull;

class SyncSettingsTest {

    @Test
    void usesTheConfiguredValueWhenNoSystemPropertyIsSet() {
        assertEquals("http://example.test", SyncSettings.override("http://example.test", "mineme.test.unset"));
    }

    @Test
    void aSystemPropertyOverridesTheConfiguredValue() {
        System.setProperty(SyncSettings.API_BASE_URL_PROPERTY, "http://127.0.0.1:8000");
        try {
            assertEquals("http://127.0.0.1:8000",
                    SyncSettings.override("http://example.test", SyncSettings.API_BASE_URL_PROPERTY));
        } finally {
            System.clearProperty(SyncSettings.API_BASE_URL_PROPERTY);
        }
    }

    @Test
    void aBlankSystemPropertyIsIgnored() {
        System.setProperty(SyncSettings.MODPACK_SLUG_PROPERTY, "  ");
        try {
            assertEquals("my-pack", SyncSettings.override("my-pack", SyncSettings.MODPACK_SLUG_PROPERTY));
        } finally {
            System.clearProperty(SyncSettings.MODPACK_SLUG_PROPERTY);
        }
    }

    @Test
    void resolveUsesTheSavedLinkOverTheConfigAndBlankMeansAsk() {
        PackLink saved = PackLink.parse("https://saved.test/modpacks/saved-pack");

        assertEquals("https://saved.test/modpacks/saved-pack",
                SyncSettings.resolve("http://config.test", "config-pack", saved).toLink());
        assertEquals("http://config.test/modpacks/config-pack",
                SyncSettings.resolve("http://config.test/", "config-pack", null).toLink());
        assertNull(SyncSettings.resolve("", "", null));
        assertNull(SyncSettings.resolve("http://config.test", " ", null));
    }

    @Test
    void resolveLetsSystemPropertiesWinOverTheSavedLink() {
        System.setProperty(SyncSettings.API_BASE_URL_PROPERTY, "http://127.0.0.1:8000");
        System.setProperty(SyncSettings.MODPACK_SLUG_PROPERTY, "demo-pack");
        try {
            assertEquals("http://127.0.0.1:8000/modpacks/demo-pack", SyncSettings.resolve("", "",
                    PackLink.parse("https://saved.test/modpacks/saved-pack")).toLink());
        } finally {
            System.clearProperty(SyncSettings.API_BASE_URL_PROPERTY);
            System.clearProperty(SyncSettings.MODPACK_SLUG_PROPERTY);
        }
    }
}
