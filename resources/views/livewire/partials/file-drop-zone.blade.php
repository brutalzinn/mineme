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
        <div class="mt-4" data-testid="upload-progress">
            <div class="h-2 bg-gray-200 rounded">
                <div class="h-2 bg-indigo-500 rounded transition-all" :style="`width: ${uploadProgress}%`"></div>
            </div>
            <ul class="mt-2 text-sm text-gray-700 max-h-48 overflow-y-auto" data-testid="staged-file-list">
                <template x-for="pair in pairs" :key="pair.relativePath">
                    <li class="flex justify-between gap-2 font-mono">
                        <span class="truncate" x-text="pair.relativePath"></span>
                        <span class="shrink-0"
                              :class="pair.status === 'failed' ? 'text-red-600' : (pair.status === 'done' ? 'text-green-600' : 'text-gray-500')"
                              :title="pair.error"
                              x-text="pair.status === 'failed' ? 'failed' : (pair.status === 'done' ? 'done' : filePercent(pair) + '%')"></span>
                    </li>
                </template>
            </ul>
            <button type="button" x-show="hasFailed && !uploading" @click="retryFailed()" class="mt-2 text-xs text-indigo-600 underline">
                Retry failed
            </button>
        </div>
    </template>

    @unless ($resetAfterUpload)
    <div class="mt-2 text-sm text-gray-600" data-testid="staged-count">
        Staged files on server: {{ count($stagedUploads) }}
    </div>

    @if (count($stagedUploads) > 0)
        <button type="button" wire:click="clearStagedFiles" @click="pairs = []" class="mt-2 text-xs text-red-600 underline">
            Clear staged files
        </button>
    @endif
    @endunless

    <p x-show="uploadError" x-text="uploadError" x-cloak class="mt-2 text-sm text-red-600" data-testid="upload-error"></p>

    <x-input-error :messages="$errors->get('stagedFiles')" class="mt-2" />
</div>
