{{--
    Shared folder-preserving drag-and-drop / folder-picker / file-picker
    upload widget, used by both the creator wizard (new modpack) and the
    commit editor (add/replace files on an existing modpack). This is the
    ONE place this JS lives - don't copy it elsewhere, @include this partial
    instead so there is exactly one implementation of the entry-walking
    logic to maintain.

    Expects (optional):
    - $dropHelpText: string - instructional copy shown above the drop zone.

    Expects on the host Livewire component:
    - public array $stagedFiles (WithFileUploads)
    - public array $stagedFilePaths
    - public function setStagedPaths(array $paths): void
    - public function clearStagedFiles(): void
--}}
@php($dropHelpText ??= "Drag your modpack's root folder here (the one containing <code>mods/</code>, <code>config/</code>, etc.). The dropped folder's own name is stripped - everything inside it becomes the pack's file tree (e.g. dropping a folder that contains <code>mods/foo.jar</code> stages it at <code>mods/foo.jar</code>).")

<div
    x-data="modpackFileDrop()"
    x-init="init(@this)"
    data-testid="files-step"
>
    <p class="text-sm text-gray-500 mb-2">
        {!! $dropHelpText !!}
    </p>

    <div
        @dragover.prevent="dragging = true"
        @dragleave.prevent="dragging = false"
        @drop.prevent="dragging = false; handleDrop($event)"
        :class="dragging ? 'border-indigo-500 bg-indigo-50' : 'border-gray-300'"
        class="border-2 border-dashed rounded-lg p-10 text-center transition-colors"
        data-testid="drop-zone"
    >
        <p class="text-gray-600" x-show="!uploading">Drop a folder here</p>
        <p class="text-gray-600" x-show="uploading" x-cloak>
            Uploading&hellip; <span x-text="uploadProgress"></span>%
        </p>

        <div class="mt-4 text-sm text-gray-500">or</div>

        <label class="mt-2 inline-block text-sm text-indigo-600 underline cursor-pointer">
            choose a folder
            <input type="file" webkitdirectory directory multiple class="hidden" @change="handleFolderPick($event)">
        </label>

        <div class="mt-1 text-sm text-gray-500">
            or
            <label class="text-indigo-600 underline cursor-pointer">
                choose individual files
                <input type="file" multiple class="hidden" @change="handleFilePick($event)">
            </label>
            (no folder structure - lands at the pack root)
        </div>
    </div>

    <template x-if="pairs.length > 0">
        <ul class="mt-4 text-sm text-gray-700 max-h-48 overflow-y-auto" data-testid="staged-file-list">
            <template x-for="pair in pairs" :key="pair.relativePath">
                <li class="font-mono" x-text="pair.relativePath"></li>
            </template>
        </ul>
    </template>

    <div class="mt-2 text-sm text-gray-600" data-testid="staged-count">
        Staged files on server: {{ count($stagedFiles) }}
    </div>

    @if (count($stagedFiles) > 0)
        <button type="button" wire:click="clearStagedFiles" class="mt-2 text-xs text-red-600 underline">
            Clear staged files
        </button>
    @endif

    <x-input-error :messages="$errors->get('stagedFiles')" class="mt-2" />
</div>

<script>
function modpackFileDrop() {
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
        pairs: [], // {file, relativePath}

        init(wireComponent) {
            wire = wireComponent;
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
                },
                () => {
                    this.uploading = false;
                },
                (event) => {
                    this.uploadProgress = event.detail.progress;
                }
            );
        },
    };
}
</script>
