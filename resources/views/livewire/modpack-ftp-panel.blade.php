<div data-testid="ftp-panel">
    <p class="mc-hint mb-4">
        Large packs are easier to push over SFTP than through a browser. Upload into this modpack's
        inbox and MineMe publishes everything as its own version within a minute, separate from
        unsaved changes in this editor.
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
        @if ($this->ftpAccount)
            <div class="mc-panel-flat mb-4 space-y-2" data-testid="ftp-account" x-data="{ show: false }">
                <p class="text-sm">
                    <span class="text-stone-500 font-bold">Username</span>
                    <span class="font-mono break-all">{{ $this->ftpAccount->username }}</span>
                </p>
                <p class="text-sm flex flex-wrap items-center gap-2" data-testid="ftp-password">
                    <span class="text-stone-500 font-bold">Password</span>
                    <span class="font-mono break-all" x-show="show" x-cloak>{{ $this->ftpAccount->password }}</span>
                    <span class="font-mono" x-show="!show">••••••••••••</span>
                    <button type="button" class="mc-link text-xs" x-on:click="show = !show" x-text="show ? 'Hide' : 'Show'"></button>
                    <button type="button" class="mc-link text-xs" x-on:click="navigator.clipboard?.writeText(@js($this->ftpAccount->password))">Copy</button>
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
                <button type="button" wire:click="rotateFtpPassword" wire:confirm="Revoke the current SFTP password and generate a new one? The old one stops working immediately." wire:loading.attr="disabled"
                    class="mc-btn mc-btn-red" data-testid="ftp-rotate">
                    🔑 Revoke &amp; regenerate password
                </button>
            </div>
        @endif

        @if ($statusMessage)
            <div class="mc-alert mc-alert-success mt-3" data-testid="ftp-status">
                <span aria-hidden="true">✅</span>
                <span>{{ $statusMessage }}</span>
            </div>
        @endif

        <x-input-error :messages="$errors->get('ftp')" class="mt-3" />
    @endunless
</div>
