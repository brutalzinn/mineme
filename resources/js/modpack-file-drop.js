/**
 * Alpine component for the shared folder/file upload widget
 * (resources/views/livewire/partials/file-drop-zone.blade.php).
 * Lives in the Vite bundle, not inline in the partial: an inline <script>
 * inside a Livewire component is not executed when the partial appears via
 * a morph (wizard step change) or wire:navigate, which left the pickers dead.
 */
export function modpackFileDrop() {
    // Deliberately NOT a property on the returned reactive object: Alpine
    // wraps everything returned from an x-data factory in its own
    // reactivity Proxy, and storing Livewire's $wire object as reactive
    // state causes Alpine's reactivity internals to probe it for symbols
    // like `__v_raw`, which Livewire's $wire Proxy misinterprets as a
    // request to call a server-side method named "__v_raw" (500 error).
    // Keeping it in this closure instead of on `this` sidesteps that
    // entirely.
    let wire = null;

    return {
        dragging: false,
        uploading: false,
        uploadProgress: 0,
        uploadError: '',
        pairs: [], // {file, relativePath}

        resetAfterUpload: false,

        /**
         * @param resetAfterUpload when true (file manager), every upload is a
         *   separate batch: the server ingests it straight away, so pairs are
         *   cleared instead of being re-sent with the next upload.
         */
        init(wireComponent, resetAfterUpload = false) {
            wire = wireComponent;
            this.resetAfterUpload = resetAfterUpload;
        },

        /**
         * Folder-drop relative-path convention (documented here because it's
         * the one genuinely ambiguous design decision in this feature):
         *
         * - If exactly ONE top-level item is dropped and it is a directory,
         *   we treat it as the "pack root" and strip ITS OWN name from the
         *   resulting paths - only what's inside it matters. So dropping a
         *   folder called "MyInstance" containing mods/foo.jar and
         *   config/bar.cfg yields relative paths "mods/foo.jar" and
         *   "config/bar.cfg" (not "MyInstance/mods/foo.jar").
         * - If MULTIPLE top-level items are dropped together (e.g. dragging
         *   a "mods" folder and a "config" folder side by side in one
         *   drag), each one's own name IS kept as the first path segment,
         *   since there is no single enclosing root to strip in that case -
         *   the result is the same "mods/foo.jar", "config/bar.cfg" shape.
         * - A single top-level item that is a bare file (no folder at all)
         *   lands at the pack root under its own filename.
         *
         * Known tradeoff: dropping a SINGLE folder named e.g. "mods" directly
         * (with nothing else alongside it) will strip "mods" too, landing its
         * contents at the pack root. Creators who want a bare "mods/" folder
         * preserved should drop it together with at least one sibling, or use
         * the folder-picker/file-picker fallbacks below.
         */
        async handleDrop(event) {
            const items = event.dataTransfer ? event.dataTransfer.items : [];
            const topLevelEntries = [];

            for (let i = 0; i < items.length; i++) {
                const entry = items[i].webkitGetAsEntry ? items[i].webkitGetAsEntry() : null;
                if (entry) topLevelEntries.push(entry);
            }

            if (topLevelEntries.length === 0) {
                return;
            }

            const pairs = [];
            const singleRootDir = topLevelEntries.length === 1 && topLevelEntries[0].isDirectory;

            const readAllEntries = (reader) => new Promise((resolve, reject) => {
                let all = [];
                const readBatch = () => {
                    reader.readEntries((batch) => {
                        if (batch.length === 0) {
                            resolve(all);
                        } else {
                            all = all.concat(batch);
                            readBatch();
                        }
                    }, reject);
                };
                readBatch();
            });

            const getFile = (entry) => new Promise((resolve, reject) => entry.file(resolve, reject));

            const walk = async (entry, prefix) => {
                if (entry.isFile) {
                    const file = await getFile(entry);
                    pairs.push({ file, relativePath: prefix + entry.name });
                } else if (entry.isDirectory) {
                    const children = await readAllEntries(entry.createReader());
                    for (const child of children) {
                        await walk(child, prefix + entry.name + '/');
                    }
                }
            };

            for (const entry of topLevelEntries) {
                if (singleRootDir) {
                    const children = await readAllEntries(entry.createReader());
                    for (const child of children) {
                        await walk(child, '');
                    }
                } else {
                    await walk(entry, '');
                }
            }

            await this.upload(pairs);
        },

        /**
         * Fallback path: a plain <input webkitdirectory> folder picker.
         * The browser gives us file.webkitRelativePath already including
         * the chosen folder's own name as the first segment (e.g.
         * "MyInstance/mods/foo.jar") - strip that first segment to match
         * the same "pack root" convention used for drag-and-drop above.
         */
        async handleFolderPick(event) {
            const files = Array.from(event.target.files || []);
            const pairs = files.map((file) => {
                const parts = (file.webkitRelativePath || file.name).split('/');
                const relativePath = parts.length > 1 ? parts.slice(1).join('/') : parts[0];
                return { file, relativePath };
            });

            await this.upload(pairs);
            event.target.value = '';
        },

        /**
         * Second fallback: plain multi-file picker, no folder structure at
         * all - every file lands at the pack root under its own name.
         */
        async handleFilePick(event) {
            const files = Array.from(event.target.files || []);
            const pairs = files.map((file) => ({ file, relativePath: file.name }));

            await this.upload(pairs);
            event.target.value = '';
        },

        async upload(newPairs) {
            if (newPairs.length === 0) {
                return;
            }

            this.pairs = this.pairs.concat(newPairs);
            this.uploading = true;
            this.uploadProgress = 0;
            this.uploadError = '';

            const allFiles = this.pairs.map((p) => p.file);

            // Strip any Alpine/Vue reactivity proxying off this array before
            // it crosses into Livewire's $wire boundary. Passing a
            // reactive-wrapped array into $wire.call() can make Livewire's
            // property-fallback mechanism misinterpret an internal
            // reactivity-probe symbol (`__v_raw`) as a server method name,
            // producing a bogus RPC call and a 500. A JSON round-trip
            // guarantees a plain array of plain strings.
            const allPaths = JSON.parse(JSON.stringify(this.pairs.map((p) => p.relativePath)));

            try {
                await wire.call('setStagedPaths', allPaths);
            } catch (e) {
                this.uploading = false;
                console.error('Failed to report staged file paths to the server:', e);
                return;
            }

            wire.uploadMultiple(
                'stagedFiles',
                allFiles,
                () => {
                    this.uploading = false;
                    this.uploadProgress = 100;
                    if (this.resetAfterUpload) {
                        this.pairs = [];
                    }
                },
                () => {
                    this.uploading = false;
                    this.pairs = [];
                    this.uploadError = 'Upload failed. Each file must be 300 MB or smaller - try again or upload fewer files at once.';
                },
                (event) => {
                    this.uploadProgress = event.detail.progress;
                }
            );
        },
    };
}
