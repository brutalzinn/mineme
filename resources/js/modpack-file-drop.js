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
        pairs: [], // {file, relativePath, size, uploadedBytes, status, ...} - see upload()

        resetAfterUpload: false,

        /**
         * @param resetAfterUpload when true (file manager), every upload is a
         *   separate batch: the server ingests it straight away, so finished
         *   files are dropped from the list after each batch.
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

        /**
         * Chunked, parallel upload of a batch of {file, relativePath} pairs.
         *
         * Each file goes through ChunkedUploadController: start -> PUT each
         * CHUNK_SIZE slice (with a per-chunk SHA1 when crypto.subtle is
         * available, i.e. HTTPS or localhost) -> complete, which assembles
         * and verifies the file server-side and returns a claim token.
         * FILE_CONCURRENCY files upload at once; a failed chunk is retried
         * CHUNK_RETRIES times with backoff, and a file that still fails can
         * be resumed with retryFailed() from the chunk that failed.
         * Finished tokens are handed to the host via attachUploads().
         */
        async upload(newPairs) {
            if (newPairs.length === 0) {
                return;
            }

            if (this.resetAfterUpload) {
                this.pairs = [];
            }

            const entries = newPairs.map((pair) => ({
                file: pair.file,
                relativePath: pair.relativePath,
                size: pair.file.size,
                uploadedBytes: 0,
                status: 'queued', // queued | uploading | done | failed
                uploadId: null,
                nextChunk: 0,
                token: null,
                error: '',
            }));

            this.pairs = this.pairs.concat(entries);
            await this.runBatch(entries);
        },

        async retryFailed() {
            const failed = this.pairs.filter((entry) => entry.status === 'failed');
            failed.forEach((entry) => { entry.status = 'queued'; entry.error = ''; });
            await this.runBatch(failed);
        },

        async runBatch(entries) {
            // Captured now: in the file manager the creator may open another
            // folder while a long upload runs.
            const basePath = wire.get('currentPath') ?? '';

            this.uploading = true;
            this.uploadError = '';
            this.updateOverallProgress();

            const queue = entries.slice();
            const worker = async () => {
                while (queue.length > 0) {
                    await this.uploadOne(queue.shift());
                }
            };
            await Promise.all(Array.from({ length: Math.min(FILE_CONCURRENCY, entries.length) }, worker));

            const tokens = entries.filter((e) => e.status === 'done').map((e) => e.token);
            const failedCount = entries.filter((e) => e.status === 'failed').length;

            try {
                if (tokens.length > 0) {
                    await wire.call('attachUploads', JSON.parse(JSON.stringify(tokens)), basePath);
                }
            } catch (e) {
                console.error('Failed to attach uploads:', e);
                this.uploadError = 'Files uploaded but the page could not register them - try again.';
            }

            if (failedCount > 0) {
                this.uploadError = `${failedCount} file(s) failed to upload. Use "Retry failed" to resume them.`;
            }

            if (this.resetAfterUpload) {
                this.pairs = this.pairs.filter((entry) => entry.status === 'failed');
            }

            this.uploading = false;
            this.updateOverallProgress();
        },

        async uploadOne(entry) {
            entry.status = 'uploading';
            const chunkCount = Math.max(1, Math.ceil(entry.size / CHUNK_SIZE));

            try {
                if (!entry.uploadId) {
                    const started = await request('POST', '/uploads', JSON.stringify({
                        path: entry.relativePath,
                        size: entry.size,
                        chunk_count: chunkCount,
                    }), { 'Content-Type': 'application/json' });
                    entry.uploadId = started.upload_id;
                    entry.nextChunk = 0;
                }

                for (let index = entry.nextChunk; index < chunkCount; index++) {
                    const blob = entry.file.slice(index * CHUNK_SIZE, Math.min(entry.size, (index + 1) * CHUNK_SIZE));
                    const body = await blob.arrayBuffer();
                    const headers = { 'Content-Type': 'application/octet-stream' };
                    const sha1 = await sha1Hex(body);
                    if (sha1) headers['X-Chunk-Sha1'] = sha1;

                    await withRetries(() => request('PUT', `/uploads/${entry.uploadId}/chunks/${index}`, body, headers));

                    entry.nextChunk = index + 1;
                    entry.uploadedBytes = Math.min(entry.size, (index + 1) * CHUNK_SIZE);
                    this.updateOverallProgress();
                }

                const completed = await withRetries(() => request('POST', `/uploads/${entry.uploadId}/complete`, '{}', { 'Content-Type': 'application/json' }));
                entry.token = completed.token;
                entry.uploadedBytes = entry.size;
                entry.status = 'done';
            } catch (e) {
                entry.status = 'failed';
                entry.error = e.message || 'Upload failed';
                // An upload the server no longer knows (or rejected as a
                // whole) restarts from scratch on retry.
                if (e.status === 404 || e.status === 422) {
                    entry.uploadId = null;
                    entry.uploadedBytes = 0;
                }
            }

            this.updateOverallProgress();
        },

        updateOverallProgress() {
            const total = this.pairs.reduce((sum, e) => sum + e.size, 0);
            const done = this.pairs.reduce((sum, e) => sum + e.uploadedBytes, 0);
            this.uploadProgress = total === 0 ? 100 : Math.floor((done / total) * 100);
        },

        filePercent(entry) {
            return entry.size === 0 ? 100 : Math.floor((entry.uploadedBytes / entry.size) * 100);
        },

        get hasFailed() {
            return this.pairs.some((entry) => entry.status === 'failed');
        },
    };
}

const CHUNK_SIZE = 5 * 1024 * 1024; // must match ChunkedUploadStore::CHUNK_SIZE
const FILE_CONCURRENCY = 3;
const CHUNK_RETRIES = 3;

class UploadHttpError extends Error {
    constructor(message, status) {
        super(message);
        this.status = status;
    }
}

async function request(method, url, body, headers = {}) {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
    const response = await fetch(url, {
        method,
        body,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest', ...headers },
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        throw new UploadHttpError(data.message || `HTTP ${response.status}`, response.status);
    }
    return data;
}

/**
 * Retry network errors and 5xx/429/422-checksum responses with backoff.
 * 404 (unknown upload) and other 4xx are not retried.
 */
async function withRetries(fn) {
    let lastError;
    for (let attempt = 0; attempt <= CHUNK_RETRIES; attempt++) {
        try {
            return await fn();
        } catch (e) {
            lastError = e;
            const retryable = !e.status || e.status >= 500 || e.status === 429 || /checksum/i.test(e.message);
            if (!retryable) throw e;
            await new Promise((resolve) => setTimeout(resolve, 500 * 2 ** attempt));
        }
    }
    throw lastError;
}

/** SHA1 hex of a buffer, or null when SubtleCrypto is unavailable (plain HTTP). */
async function sha1Hex(buffer) {
    if (!window.crypto?.subtle) return null;
    const digest = await window.crypto.subtle.digest('SHA-1', buffer);
    return Array.from(new Uint8Array(digest)).map((b) => b.toString(16).padStart(2, '0')).join('');
}
