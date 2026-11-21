package com.mineme.sync.core;

import java.util.Collections;
import java.util.List;

/**
 * Plain-data model mirroring the JSON contract returned by
 * {@code GET /api/modpacks/{slug}/diff?current_commit={hash}}.
 *
 * Kept dependency-free (just Gson field binding) so it can be parsed and
 * unit-tested without any Forge/Minecraft classes on the classpath.
 */
public class ModpackManifest {

    public ModpackInfo modpack;
    public String from_commit;
    public String to_commit;
    public List<FileEntry> add;
    public List<FileEntry> modify;
    public List<DeleteEntry> delete;

    public List<FileEntry> addOrEmpty() {
        return add == null ? Collections.emptyList() : add;
    }

    public List<FileEntry> modifyOrEmpty() {
        return modify == null ? Collections.emptyList() : modify;
    }

    public List<DeleteEntry> deleteOrEmpty() {
        return delete == null ? Collections.emptyList() : delete;
    }

    public static class ModpackInfo {
        public String slug;
        public String mc_version;
        public String loader_type;
    }

    public static class FileEntry {
        /** Path relative to the Minecraft game directory, e.g. "mods/foo.jar". */
        public String path;
        /** SHA-1 hex digest of the file contents, used for post-download verification. */
        public String hash;
        public long size;
        /** Absolute URL to download the blob from. */
        public String url;
    }

    public static class DeleteEntry {
        /** Path relative to the Minecraft game directory. */
        public String path;
    }
}
