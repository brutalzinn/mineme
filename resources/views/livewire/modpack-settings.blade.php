<div class="py-10" x-data="{ confirmDelete: false }">
    <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <a href="{{ route('dashboard') }}" wire:navigate class="mc-btn mc-btn-stone mc-btn-sm">⬅ Back</a>

        <x-flash class="mb-0" />

        <form wire:submit="save" class="mc-panel space-y-5">
            <h1 class="mc-title text-2xl">Edit {{ $modpack->name }}</h1>

            <div>
                <label for="name" class="block font-bold mb-1">Name</label>
                <input id="name" type="text" wire:model="name" class="mc-input">
                <x-input-error :messages="$errors->get('name')" class="mt-1" />
            </div>

            <div>
                <label for="description" class="block font-bold mb-1">Description <span class="font-normal text-stone-500">(optional)</span></label>
                <textarea id="description" rows="3" wire:model="description" class="mc-input"></textarea>
                <x-input-error :messages="$errors->get('description')" class="mt-1" />
            </div>

            <div>
                <label for="mcVersion" class="block font-bold mb-1">Minecraft version</label>
                <input id="mcVersion" type="text" wire:model="mcVersion" class="mc-input">
                <x-input-error :messages="$errors->get('mcVersion')" class="mt-1" />
            </div>

            <div>
                <span class="block font-bold mb-1">Picture</span>
                <div class="flex items-center gap-4">
                    @if ($coverImage)
                        <img src="{{ $coverImage->temporaryUrl() }}" alt="" class="w-20 h-20 object-cover mc-pixel">
                    @elseif ($modpack->cover_image && ! $removeCover)
                        <img src="{{ Storage::disk('public')->url($modpack->cover_image) }}" alt="" class="w-20 h-20 object-cover mc-pixel">
                    @else
                        <div class="w-20 h-20 mc-slot flex items-center justify-center text-3xl">📦</div>
                    @endif
                    <div class="space-y-2">
                        <label class="mc-btn mc-btn-blue mc-btn-sm">
                            🖼️ Choose picture
                            <input type="file" wire:model="coverImage" accept="image/*" class="hidden">
                        </label>
                        @if ($modpack->cover_image && ! $coverImage)
                            <label class="flex items-center gap-2 text-sm font-bold cursor-pointer"><input type="checkbox" wire:model.live="removeCover" class="mc-checkbox"> Remove picture</label>
                        @endif
                    </div>
                </div>
                <x-input-error :messages="$errors->get('coverImage')" class="mt-1" />
            </div>

            <p class="mc-hint">Players connect with the code <code class="font-mono bg-stone-200 px-1 border border-stone-400">{{ $modpack->slug }}</code>. It never changes.</p>

            <button type="submit" class="mc-btn mc-btn-green w-full text-lg" wire:loading.attr="disabled">💾 Save</button>
        </form>

        <div class="mc-panel" data-testid="ftp-panel">
            <h2 class="mc-title text-xl mb-2">📡 SFTP uploads</h2>
            <p class="mc-hint mb-4">
                Large packs are easier to push over SFTP than through a browser. Upload into this modpack's
                inbox and MineMe publishes everything as one version within a minute.
            </p>

            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4 text-sm">
                <div class="mc-panel-flat">
                    <dt class="text-stone-500 font-bold">Host</dt>
                    <dd class="font-mono break-all">{{ config('ftp.host') }}</dd>
                </div>
                <div class="mc-panel-flat">
                    <dt class="text-stone-500 font-bold">Port</dt>
                    <dd class="font-mono">{{ config('ftp.port') }}</dd>
                </div>
            </dl>

            @unless ($this->ftpAvailable)
                <div class="mc-alert mc-alert-warning" data-testid="ftp-unavailable">
                    <span aria-hidden="true">⚠️</span>
                    <span>SFTP is not configured on this server. Ask the admin to enable it.</span>
                </div>
            @else
                @if (session('ftp_password'))
                    <div class="mc-alert mc-alert-success mb-4" data-testid="ftp-password">
                        <span aria-hidden="true">🔑</span>
                        <span>
                            <strong>Your new SFTP password</strong>
                            <span class="block font-mono text-base break-all">{{ session('ftp_password') }}</span>
                            <span class="block text-sm">Copy it now — it is only shown once. Use "Rotate password" if you lose it.</span>
                        </span>
                    </div>
                @endif

                @if ($this->ftpAccount)
                    <div class="mc-panel-flat mb-4 space-y-2" data-testid="ftp-account">
                        <p class="text-sm">
                            <span class="text-stone-500 font-bold">Username</span>
                            <span class="font-mono break-all">{{ $this->ftpAccount->username }}</span>
                        </p>
                        <p class="text-sm">
                            <span class="text-stone-500 font-bold">Last upload</span>
                            <span>{{ $this->ftpAccount->last_ingested_at?->diffForHumans() ?? 'nothing yet' }}</span>
                        </p>
                        @if ($this->ftpAccount->last_error)
                            <div class="mc-alert mc-alert-error text-sm">
                                <span aria-hidden="true">⛔</span>
                                <span>{{ $this->ftpAccount->last_error }}</span>
                            </div>
                        @endif
                    </div>

                    <div class="flex flex-wrap gap-3">
                        <button type="button" wire:click="publishFtpUploads" wire:loading.attr="disabled" wire:target="publishFtpUploads"
                            class="mc-btn mc-btn-green" data-testid="ftp-publish">
                            <span wire:loading.remove wire:target="publishFtpUploads">🚀 Publish pending uploads now</span>
                            <span wire:loading wire:target="publishFtpUploads">Publishing&hellip;</span>
                        </button>
                        <button type="button" wire:click="rotateFtpPassword" wire:confirm="Rotate the SFTP password? The old one stops working immediately." wire:loading.attr="disabled"
                            class="mc-btn mc-btn-stone" data-testid="ftp-rotate">
                            🔑 Rotate password
                        </button>
                        <button type="button" wire:click="revokeFtpAccount" wire:confirm="Revoke SFTP access? The login stops working immediately." wire:loading.attr="disabled"
                            class="mc-btn mc-btn-red" data-testid="ftp-revoke">
                            🗑️ Revoke access
                        </button>
                    </div>
                @else
                    <button type="button" wire:click="createFtpAccount" wire:loading.attr="disabled" wire:target="createFtpAccount"
                        class="mc-btn mc-btn-green" data-testid="ftp-create">
                        <span wire:loading.remove wire:target="createFtpAccount">📡 Create SFTP login</span>
                        <span wire:loading wire:target="createFtpAccount">Creating&hellip;</span>
                    </button>
                @endif

                <x-input-error :messages="$errors->get('ftp')" class="mt-3" />
            @endunless
        </div>

        <div class="mc-panel mc-panel-danger" data-testid="danger-zone">
            <h2 class="mc-title text-xl text-red-700 mb-2">Danger zone</h2>
            <p class="mb-4">Deleting removes this modpack and all its versions. You can't undo it.</p>

            <button type="button" x-show="!confirmDelete" x-on:click="confirmDelete = true" class="mc-btn mc-btn-red" data-testid="delete-start">🗑️ Delete modpack</button>

            <div x-show="confirmDelete" x-cloak class="space-y-3">
                <p class="font-bold text-lg">Are you sure you want to delete "{{ $modpack->name }}"?</p>
                <div class="flex flex-wrap gap-3">
                    <button type="button" wire:click="delete" class="mc-btn mc-btn-red" data-testid="delete-confirm">Yes, delete it</button>
                    <button type="button" x-on:click="confirmDelete = false" class="mc-btn mc-btn-stone">No, keep it</button>
                </div>
            </div>
        </div>
    </div>
</div>
