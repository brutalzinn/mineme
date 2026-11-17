<div class="py-12">
    <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
            <div class="p-6 text-gray-900">

                <h2 class="font-semibold text-xl text-gray-800 leading-tight mb-6">Create Modpack</h2>

                {{-- Step indicator --}}
                <ol class="flex items-center mb-8 text-xs text-gray-500" aria-label="Wizard progress">
                    @foreach (['Name', 'Cover', 'MC Version', 'Loader', 'Files', 'Review'] as $i => $label)
                        <li class="flex-1 text-center {{ $step === $i + 1 ? 'font-bold text-gray-900' : '' }}" data-step-label="{{ $label }}">
                            {{ $i + 1 }}. {{ $label }}
                        </li>
                    @endforeach
                </ol>

                @if ($commitJobId)
                    {{-- Publishing in progress: poll the commit job status --}}
                    <div wire:poll.2s="checkCommitJobStatus" data-testid="publishing-panel">
                        @if ($publishError)
                            <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded mb-4" data-testid="publish-error">
                                <strong>Publish failed:</strong> {{ $publishError }}
                            </div>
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

                    {{-- Step 1: Name --}}
                    @if ($step === 1)
                        <div>
                            <x-input-label for="name" value="Modpack name" />
                            <x-text-input wire:model="name" id="name" type="text" class="mt-1 block w-full" placeholder="e.g. Cozy Survival Pack" />
                            <x-input-error :messages="$errors->get('name')" class="mt-2" />
                        </div>
                    @endif

                    {{-- Step 2: Cover image (optional) --}}
                    @if ($step === 2)
                        <div>
                            <x-input-label for="coverImage" value="Cover image (optional)" />
                            <input wire:model="coverImage" id="coverImage" type="file" accept="image/*" class="mt-1 block w-full text-sm" />
                            <div wire:loading wire:target="coverImage" class="text-xs text-gray-500 mt-1">Uploading cover image&hellip;</div>
                            @if ($coverImage)
                                <img src="{{ $coverImage->temporaryUrl() }}" class="mt-2 h-24 rounded" alt="Cover preview">
                            @endif
                            <x-input-error :messages="$errors->get('coverImage')" class="mt-2" />
                        </div>
                    @endif

                    {{-- Step 3: MC version --}}
                    @if ($step === 3)
                        <div>
                            <x-input-label for="mcVersion" value="Minecraft version" />
                            <x-text-input wire:model="mcVersion" id="mcVersion" type="text" class="mt-1 block w-full" placeholder="1.20.1" />
                            <x-input-error :messages="$errors->get('mcVersion')" class="mt-2" />
                        </div>
                    @endif

                    {{-- Step 4: Loader type --}}
                    @if ($step === 4)
                        <div>
                            <x-input-label value="Loader" />
                            <div class="mt-2 flex gap-6">
                                <label class="flex items-center gap-2">
                                    <input type="radio" wire:model="loaderType" value="forge">
                                    Forge
                                </label>
                                <label class="flex items-center gap-2">
                                    <input type="radio" wire:model="loaderType" value="fabric">
                                    Fabric
                                </label>
                            </div>
                            <x-input-error :messages="$errors->get('loaderType')" class="mt-2" />
                        </div>
                    @endif

                    {{-- Step 5: Files (folder drag-and-drop) --}}
                    @if ($step === 5)
                        <x-input-label value="Modpack files" />
                        @include('livewire.partials.file-drop-zone')
                    @endif

                    {{-- Step 6: Review / publish --}}
                    @if ($step === 6)
                        <div data-testid="review-step">
                            <h3 class="font-semibold mb-2">Review</h3>
                            <dl class="text-sm grid grid-cols-2 gap-2 mb-4">
                                <dt class="text-gray-500">Name</dt>
                                <dd>{{ $name }}</dd>
                                <dt class="text-gray-500">MC version</dt>
                                <dd>{{ $mcVersion }}</dd>
                                <dt class="text-gray-500">Loader</dt>
                                <dd>{{ $loaderType }}</dd>
                                <dt class="text-gray-500">Files staged</dt>
                                <dd>{{ count($stagedUploads) }}</dd>
                            </dl>

                            <button
                                type="button"
                                wire:click="publish"
                                wire:loading.attr="disabled"
                                wire:target="publish"
                                class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 disabled:opacity-50"
                                data-testid="publish-button"
                            >
                                <span wire:loading.remove wire:target="publish">Publish modpack</span>
                                <span wire:loading wire:target="publish">Publishing&hellip;</span>
                            </button>
                        </div>
                    @endif

                    {{-- Navigation --}}
                    <div class="mt-8 flex justify-between">
                        <button
                            type="button"
                            wire:click="previousStep"
                            @if ($step === 1) disabled @endif
                            class="px-4 py-2 text-sm text-gray-600 disabled:opacity-30"
                        >
                            Back
                        </button>

                        @if ($step < 6)
                            <button
                                type="button"
                                wire:click="nextStep"
                                class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700"
                                data-testid="next-step-button"
                            >
                                Next
                            </button>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
