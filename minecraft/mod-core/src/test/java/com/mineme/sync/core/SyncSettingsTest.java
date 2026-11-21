package com.mineme.sync.core;

import org.junit.jupiter.api.Test;

import static org.junit.jupiter.api.Assertions.assertEquals;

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
}
