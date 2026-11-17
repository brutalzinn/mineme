@php
    use App\Livewire\CommitEditor;
    use App\Support\ModpackPath;
    use Illuminate\Support\Js;

    $hasChanges = array_sum($changeCounts) > 0;
@endphp

<div class="py-8">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        <h1 class="mc-title text-2xl text-white mb-6" style="text-shadow:3px 3px 0 #000">
            File manager · {{ $modpack->name }}
        </h1>

        @if ($commitJobId)
            <div class="mc-panel" wire:poll.2s="checkCommitJobStatus" data-testid="publishing-panel">
                @if ($publishError)
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded mb-4" data-testid="publish-error">
                        <strong>Publish failed:</strong> {{ $publishError }}
                    </div>
                    <button type="button" wire:click="$set('commitJobId', null)" class="text-sm text-indigo-600 underline">
                        Back to editing
                    </button>
                @else
                    <div class="flex items-center gap-3 text-gray-700" data-testid="publish-processing">
                        <svg class="animate-spin h-5 w-5" viewBox="0 0 24 24" fill="none">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                        </svg>
                        <span>Processing your commit in the background&hellip; this page will refresh automatically.</span>
                    </div>
                @endif
            </div>
        @else
            <div class="mc-panel !p-0 flex flex-col md:flex-row min-h-[28rem]">
                {{-- Folder tree --}}
                <nav class="md:w-64 shrink-0 border-b-4 md:border-b-0 md:border-r-4 border-stone-800 p-3 text-sm overflow-x-auto" data-testid="folder-tree">
                    <button type="button" wire:click="openFolder('')"
                        class="block w-full text-left px-2 py-1 font-mono {{ $currentPath === '' ? 'bg-green-200 font-bold' : 'hover:bg-stone-200' }}"
                        data-testid="tree-folder" data-path="">
                        📦 /
                    </button>
                    @foreach ($folders as $folder)
                        @php($depth = substr_count($folder, '/') + 1)
                        <button type="button" wire:click="openFolder({{ Js::from($folder) }})"
                            class="block w-full text-left px-2 py-1 font-mono truncate {{ $currentPath === $folder ? 'bg-green-200 font-bold' : 'hover:bg-stone-200' }}"
                            style="padding-left: {{ 0.5 + $depth * 0.9 }}rem"
                            data-testid="tree-folder" data-path="{{ $folder }}">
                            📁 {{ ModpackPath::basename($folder) }}
                        </button>
                    @endforeach
                </nav>

                {{-- File list --}}
                <section class="flex-1 p-4 min-w-0">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <div class="font-mono text-sm break-all" data-testid="breadcrumb">
                            <button type="button" wire:click="openFolder('')" class="underline">root</button>
                            @php($crumb = '')
                            @foreach ($currentPath === '' ? [] : explode('/', $currentPath) as $segment)
                                @php($crumb = $crumb === '' ? $segment : $crumb.'/'.$segment)
                                / <button type="button" wire:click="openFolder({{ Js::from($crumb) }})" class="underline">{{ $segment }}</button>
                            @endforeach
                        </div>
                        <button type="button"
                            x-on:click="let name = prompt('New folder name'); if (name) { $wire.createFolder(name) }"
                            class="text-sm px-3 py-1 border-2 border-stone-800 bg-white hover:bg-stone-100"
                            data-testid="new-folder-button">
                            📁 New folder
                        </button>
                    </div>

                    @if ($notice)
                        <div class="bg-green-50 border border-green-300 text-green-800 px-3 py-2 text-sm mb-3" data-testid="file-manager-notice">{{ $notice }}</div>
                    @endif
                    <x-input-error :messages="$errors->get('fileManager')" class="mb-3" data-testid="file-manager-error" />

                    <table class="w-full text-sm" data-testid="current-files-list">
                        <thead>
                            <tr class="text-left text-stone-500 border-b-2 border-stone-300">
                                <th class="py-1">Name</th>
                                <th class="py-1 w-24 text-right">Size</th>
                                <th class="py-1 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @if ($currentPath !== '')
                                <tr class="border-b border-stone-200">
                                    <td colspan="3" class="py-1">
                                        <button type="button" wire:click="openFolder({{ Js::from(ModpackPath::parent($currentPath)) }})" class="font-mono hover:underline">⬆ ..</button>
                                    </td>
                                </tr>
                            @endif

                            @foreach ($entries['folders'] as $folder)
                                <tr class="border-b border-stone-200" data-testid="folder-row" data-path="{{ $folder }}">
                                    <td class="py-1 font-mono">
                                        <button type="button" wire:click="openFolder({{ Js::from($folder) }})" class="hover:underline">📁 {{ ModpackPath::basename($folder) }}</button>
                                    </td>
                                    <td></td>
                                    <td class="py-1 text-right whitespace-nowrap space-x-2 text-xs">
                                        @include('livewire.partials.file-manager-actions', ['path' => $folder])
                                    </td>
                                </tr>
                            @endforeach

                            @foreach ($entries['files'] as $path => $entry)
                                <tr class="border-b border-stone-200" data-testid="current-file-row" data-path="{{ $path }}">
                                    <td class="py-1 font-mono break-all">
                                        📄 {{ ModpackPath::basename($path) }}
                                        @if ($entry['status'] === 'new')
                                            <span class="ml-1 text-xs px-1 bg-green-200 text-green-900" data-testid="status-badge">new</span>
                                        @elseif ($entry['status'] === 'modified')
                                            <span class="ml-1 text-xs px-1 bg-amber-200 text-amber-900" data-testid="status-badge">modified</span>
                                        @endif
                                    </td>
                                    <td class="py-1 text-right text-stone-500 whitespace-nowrap">{{ Illuminate\Support\Number::fileSize($entry['size']) }}</td>
                                    <td class="py-1 text-right whitespace-nowrap space-x-2 text-xs">
                                        @if (CommitEditor::isEditable($path))
                                            <button type="button" wire:click="openEditor({{ Js::from($path) }})" class="text-sky-700 underline" data-testid="edit-button">Edit</button>
                                        @endif
                                        @if (str_ends_with(strtolower($path), '.zip'))
                                            <button type="button" wire:click="extractZip({{ Js::from($path) }})" class="text-sky-700 underline" data-testid="extract-button">Extract</button>
                                        @endif
                                        @include('livewire.partials.file-manager-actions', ['path' => $path])
                                    </td>
                                </tr>
                            @endforeach

                            @if ($entries['folders'] === [] && $entries['files'] === [])
                                <tr><td colspan="3" class="py-4 text-center text-stone-500">This folder is empty - upload files below.</td></tr>
                            @endif
                        </tbody>
                    </table>

                    <div class="mt-6">
                        <h3 class="font-semibold mb-1 text-sm">Upload into <span class="font-mono">/{{ $currentPath }}</span></h3>
                        @include('livewire.partials.file-drop-zone', [
                            'resetAfterUpload' => true,
                            'dropHelpText' => 'Files land in the open folder. Uploading a path that already exists replaces it. A dropped folder\'s own name is stripped and its contents land here. Upload a <code>.zip</code> and click Extract to unpack it in place.',
                        ])
                    </div>
                </section>
            </div>

            {{-- Pending changes + publish --}}
            <div class="mc-panel mt-6">
                <p class="text-sm mb-3" data-testid="pending-changes-summary">
                    @if ($hasChanges)
                        Pending changes:
                        <span class="text-green-700 font-bold">{{ $changeCounts['add'] }} added</span>,
                        <span class="text-amber-700 font-bold">{{ $changeCounts['modify'] }} modified</span>,
                        <span class="text-red-700 font-bold">{{ $changeCounts['delete'] }} deleted</span>.
                        <button type="button" wire:click="resetChanges" wire:confirm="Discard all pending changes?" class="ml-2 underline text-stone-600" data-testid="reset-changes-button">Discard all</button>
                    @else
                        No pending changes.
                    @endif
                </p>

                <x-input-label for="message" value="Commit message (optional)" />
                <x-text-input wire:model="message" id="message" type="text" class="mt-1 block w-full" placeholder="e.g. Update mods, drop old config" />

                <x-input-error :messages="$errors->get('publish')" class="mt-4" />

                <div class="mt-4 flex justify-between items-center">
                    <a href="{{ route('modpacks.show', $modpack->slug) }}" class="text-sm text-gray-600 underline">Cancel</a>
                    <button type="button" wire:click="publish" wire:loading.attr="disabled" wire:target="publish"
                        class="mc-btn mc-btn-green disabled:opacity-50" data-testid="publish-button">
                        <span wire:loading.remove wire:target="publish">Publish changes</span>
                        <span wire:loading wire:target="publish">Publishing&hellip;</span>
                    </button>
                </div>
            </div>

            {{-- Text editor modal --}}
            @if ($editingPath !== null)
                <div class="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4" data-testid="text-editor">
                    <div class="mc-panel w-full max-w-4xl flex flex-col max-h-[90vh]">
                        <div class="flex justify-between items-center mb-2">
                            <h3 class="font-mono font-bold break-all">{{ $editingPath }}</h3>
                            <button type="button" wire:click="closeEditor" class="text-xl leading-none" aria-label="Close">✕</button>
                        </div>
                        <textarea wire:model="editorContent" spellcheck="false"
                            class="flex-1 min-h-[50vh] w-full font-mono text-sm border-2 border-stone-700 p-2"
                            data-testid="editor-textarea"></textarea>
                        <x-input-error :messages="$errors->get('editorContent')" class="mt-2" />
                        <div class="mt-3 flex justify-end gap-2">
                            <button type="button" wire:click="closeEditor" class="px-4 py-2 border-2 border-stone-800 bg-white">Cancel</button>
                            <button type="button" wire:click="saveEditor" class="mc-btn mc-btn-green !py-2" data-testid="editor-save-button">Save</button>
                        </div>
                    </div>
                </div>
            @endif
        @endif
    </div>
</div>
