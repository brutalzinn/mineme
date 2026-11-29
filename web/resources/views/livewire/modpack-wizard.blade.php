<div class="py-10">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="mc-panel">
            <h1 class="mc-title text-2xl mb-6">➕ Create Modpack</h1>

            {{-- Step indicator --}}
            <ol class="flex items-stretch gap-1 mb-8" aria-label="Wizard progress">
                @foreach (['Name', 'Cover', 'MC Version', 'Loader', 'Files', 'Review'] as $i => $label)
                    <li class="flex-1 border-2 border-stone-800 px-1 py-2 text-center text-xs {{ $step === $i + 1 ? 'bg-amber-300 font-bold' : ($step > $i + 1 ? 'bg-green-200 text-green-900' : 'bg-stone-200 text-stone-600') }}"
                        data-step-label="{{ $label }}"
                        @if ($step === $i + 1) aria-current="step" @endif>
                        {{ $i + 1 }}. {{ $label }}
                    </li>
                @endforeach
            </ol>

            @if ($commitJobId)
                {{-- Publishing in progress: poll the commit job status --}}
                <div wire:poll.2s="checkCommitJobStatus" data-testid="publishing-panel" class="mc-panel-flat">
                    @if ($publishError)
                        <div class="mc-alert mc-alert-error" data-testid="publish-error">
                            <span aria-hidden="true">⛔</span>
                            <span><strong>Publish failed:</strong> {{ $publishError }}</span>
                        </div>
                    @else
                        <div class="flex items-center gap-3 text-stone-700" data-testid="publish-processing">
                            <svg class="mc-spin h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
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
                        <input wire:model="coverImage" id="coverImage" type="file" accept="image/*" class="mt-1 block w-full mc-input text-sm file:mr-3 file:border-0 file:bg-stone-700 file:px-3 file:py-1 file:text-white" />
                        <div wire:loading wire:target="coverImage" class="mc-hint mt-1">Uploading cover image&hellip;</div>
                        @if ($coverImage)
                            <img src="{{ $coverImage->temporaryUrl() }}" class="mt-2 h-24 mc-pixel" alt="Cover preview">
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
                        <div class="mt-2 flex flex-wrap gap-6">
                            <label class="flex items-center gap-2 font-bold cursor-pointer">
                                <input type="radio" wire:model="loaderType" value="forge" class="mc-checkbox">
                                ⚒️ Forge
                            </label>
                            <label class="flex items-center gap-2 font-bold cursor-pointer">
                                <input type="radio" wire:model="loaderType" value="fabric" class="mc-checkbox">
                                🧵 Fabric
                            </label>
                        </div>
                        <x-input-error :messages="$errors->get('loaderType')" class="mt-2" />
                    </div>
                @endif

                {{-- Step 5: Files (folder drag-and-drop) --}}
                @if ($step === 5)
                    <div>
                        <x-input-label value="Modpack files" />
                        @include('livewire.partials.file-drop-zone')
                    </div>
                @endif

                {{-- Step 6: Review / publish --}}
                @if ($step === 6)
                    <div data-testid="review-step">
                        <h3 class="mc-title-sm mb-3">Review</h3>
                        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-5 text-sm">
                            <div class="mc-panel-flat flex items-center justify-between gap-2">
                                <dt class="text-stone-500 font-bold">Name</dt>
                                <dd class="font-bold truncate">{{ $name }}</dd>
                            </div>
                            <div class="mc-panel-flat flex items-center justify-between gap-2">
                                <dt class="text-stone-500 font-bold">MC version</dt>
                                <dd><span class="mc-badge mc-badge-blue">{{ $mcVersion }}</span></dd>
                            </div>
                            <div class="mc-panel-flat flex items-center justify-between gap-2">
                                <dt class="text-stone-500 font-bold">Loader</dt>
                                <dd><span class="mc-badge mc-badge-stone">{{ ucfirst($loaderType) }}</span></dd>
                            </div>
                            <div class="mc-panel-flat flex items-center justify-between gap-2">
                                <dt class="text-stone-500 font-bold">Files staged</dt>
                                <dd class="font-bold">{{ count($stagedUploads) }}</dd>
                            </div>
                        </dl>

                        <button
                            type="button"
                            wire:click="publish"
                            wire:loading.attr="disabled"
                            wire:target="publish"
                            class="mc-btn mc-btn-green"
                            data-testid="publish-button"
                        >
                            <span wire:loading.remove wire:target="publish">🚀 Publish modpack</span>
                            <span wire:loading wire:target="publish">Publishing&hellip;</span>
                        </button>
                    </div>
                @endif

                {{-- Navigation --}}
                <div class="mt-8 flex flex-wrap items-center justify-between gap-3">
                    <button
                        type="button"
                        wire:click="previousStep"
                        @if ($step === 1) disabled @endif
                        class="mc-btn mc-btn-stone mc-btn-sm"
                    >
                        ⬅ Back
                    </button>

                    @if ($step < 6)
                        <button
                            type="button"
                            wire:click="nextStep"
                            class="mc-btn mc-btn-green"
                            data-testid="next-step-button"
                        >
                            Next ➡
                        </button>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>
