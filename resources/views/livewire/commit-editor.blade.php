<div class="py-12">
    <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
            <div class="p-6 text-gray-900">

                <h2 class="font-semibold text-xl text-gray-800 leading-tight mb-6">
                    Edit {{ $modpack->name }}
                </h2>

                @if ($commitJobId)
                    {{-- Publishing in progress: poll the commit job status --}}
                    <div wire:poll.2s="checkCommitJobStatus" data-testid="publishing-panel">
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

                    <h3 class="font-semibold mb-2">Current files</h3>

                    @if (count($currentFiles) === 0)
                        <p class="text-sm text-gray-500 mb-6">This modpack has no files yet - add some below.</p>
                    @else
                        <ul class="mb-6 text-sm divide-y border rounded" data-testid="current-files-list">
                            @foreach ($currentFiles as $path => $info)
                                @php($marked = in_array($path, $pathsMarkedForDeletion, true))
                                <li class="flex items-center justify-between px-3 py-2 {{ $marked ? 'bg-red-50' : '' }}" data-testid="current-file-row" data-path="{{ $path }}">
                                    <span class="font-mono {{ $marked ? 'line-through text-red-500' : 'text-gray-700' }}">
                                        {{ $path }}
                                    </span>
                                    <span class="flex items-center gap-3">
                                        <span class="text-gray-400 text-xs">{{ $info['size'] }} bytes</span>
                                        <button
                                            type="button"
                                            wire:click="toggleDelete({{ \Illuminate\Support\Js::from($path) }})"
                                            class="text-xs underline {{ $marked ? 'text-indigo-600' : 'text-red-600' }}"
                                            data-testid="toggle-delete-button"
                                        >
                                            {{ $marked ? 'Undo' : 'Delete' }}
                                        </button>
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    <h3 class="font-semibold mb-2">Add or replace files</h3>
                    <p class="text-xs text-gray-500 mb-2">
                        Uploading a path that already exists above replaces its content (a "modify"). A new path is added.
                    </p>
                    @include('livewire.partials.file-drop-zone', [
                        'dropHelpText' => "Drag a folder here to add new files or replace existing ones (e.g. drop an updated <code>mods/</code> folder to update several mods at once).",
                    ])

                    <div class="mt-6">
                        <x-input-label for="message" value="Commit message (optional)" />
                        <x-text-input wire:model="message" id="message" type="text" class="mt-1 block w-full" placeholder="e.g. Update mods, drop old config" />
                    </div>

                    <x-input-error :messages="$errors->get('publish')" class="mt-4" />

                    @if (count($pathsMarkedForDeletion) > 0)
                        <p class="text-sm text-red-600 mt-4" data-testid="pending-deletions-summary">
                            {{ count($pathsMarkedForDeletion) }} file(s) marked for deletion.
                        </p>
                    @endif

                    <div class="mt-6 flex justify-between items-center">
                        <a href="{{ route('modpacks.show', $modpack->slug) }}" class="text-sm text-gray-600 underline">
                            Cancel
                        </a>

                        <button
                            type="button"
                            wire:click="publish"
                            wire:loading.attr="disabled"
                            wire:target="publish"
                            class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 disabled:opacity-50"
                            data-testid="publish-button"
                        >
                            <span wire:loading.remove wire:target="publish">Publish changes</span>
                            <span wire:loading wire:target="publish">Publishing&hellip;</span>
                        </button>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
