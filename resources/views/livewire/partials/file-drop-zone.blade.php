{{--
    Shared folder-preserving drag-and-drop / folder-picker / file-picker
    upload widget, used by both the creator wizard (new modpack) and the
    commit editor (add/replace files on an existing modpack). This is the
    ONE place this JS lives - don't copy it elsewhere, @include this partial
    instead so there is exactly one implementation of the entry-walking
    logic to maintain.

    Expects (optional):
    - $dropHelpText: string - instructional copy shown above the drop zone.
    - $resetAfterUpload: bool - the host ingests each upload immediately
      (file manager), so the widget forgets files after each batch and the
      staged list/counter is hidden.

    Files are uploaded in chunks (resources/js/modpack-file-drop.js ->
    ChunkedUploadController), so PHP/nginx body limits don't apply.

    Expects on the host Livewire component:
    - public function attachUploads(ChunkedUploadStore $store, array $tokens, string $basePath = ''): void
    - unless $resetAfterUpload: public array $stagedUploads (path => token)
      and public function clearStagedFiles(): void
--}}
@php($resetAfterUpload ??= false)
@php($dropHelpText ??= "Drag your modpack's root folder here (the one containing <code>mods/</code>, <code>config/</code>, etc.). The dropped folder's own name is stripped - everything inside it becomes the pack's file tree (e.g. dropping a folder that contains <code>mods/foo.jar</code> stages it at <code>mods/foo.jar</code>).")

<div
    x-data="modpackFileDrop()"
    x-init="init(@this, {{ $resetAfterUpload ? 'true' : 'false' }})"
    data-testid="files-step"
>
    <p class="mc-hint mb-2">
        {!! $dropHelpText !!}
    </p>

    <div
        @dragover.prevent="dragging = true"
        @dragleave.prevent="dragging = false"
        @drop.prevent="dragging = false; handleDrop($event)"
        :class="dragging ? 'mc-dropzone-active' : ''"
        class="mc-dropzone"
        data-testid="drop-zone"
    >
        <p class="font-bold text-stone-700" x-show="!uploading">📦 Drop a folder here</p>
        <p class="font-bold text-stone-700" x-show="uploading" x-cloak>
            Uploading&hellip; <span x-text="uploadProgress"></span>%
        </p>

        <div class="mt-4 text-sm text-stone-500">or</div>

        <label class="mt-2 inline-block mc-link cursor-pointer">
            choose a folder
            <input type="file" webkitdirectory directory multiple class="hidden" @change="handleFolderPick($event)">
        </label>

        <div class="mt-1 text-sm text-stone-500">
            or
            <label class="mc-link cursor-pointer">
                choose individual files
                <input type="file" multiple class="hidden" @change="handleFilePick($event)">
            </label>
            (no folder structure - lands at the pack root)
        </div>
    </div>

    <template x-if="pairs.length > 0">
        <div class="mt-4" data-testid="upload-progress">
            <div class="mc-progress">
                <div class="mc-progress-bar" :style="`width: ${uploadProgress}%`"></div>
            </div>
            <ul class="mt-2 text-sm text-stone-700 max-h-48 overflow-y-auto mc-panel-flat" data-testid="staged-file-list">
                <template x-for="pair in pairs" :key="pair.relativePath">
                    <li class="flex justify-between gap-2 font-mono">
                        <span class="truncate" x-text="pair.relativePath"></span>
                        <span class="shrink-0"
                              :class="pair.status === 'failed' ? 'text-red-700 font-bold' : (pair.status === 'done' ? 'text-green-700 font-bold' : 'text-stone-500')"
                              :title="pair.error"
                              x-text="pair.status === 'failed' ? 'failed' : (pair.status === 'done' ? 'done' : filePercent(pair) + '%')"></span>
                    </li>
                </template>
            </ul>
            <button type="button" x-show="hasFailed && !uploading" @click="retryFailed()" class="mc-link mt-2 text-xs">
                Retry failed
            </button>
        </div>
    </template>

    @unless ($resetAfterUpload)
    <div class="mt-2 text-sm text-stone-700 font-bold" data-testid="staged-count">
        Staged files on server: {{ count($stagedUploads) }}
    </div>

    @if (count($stagedUploads) > 0)
        <button type="button" wire:click="clearStagedFiles" @click="pairs = []" class="mt-2 text-xs font-bold text-red-700 underline">
            Clear staged files
        </button>
    @endif
    @endunless

    <p x-show="uploadError" x-text="uploadError" x-cloak class="mt-2 text-sm font-bold text-red-700" data-testid="upload-error"></p>

    <x-input-error :messages="$errors->get('stagedFiles')" class="mt-2" />
</div>
