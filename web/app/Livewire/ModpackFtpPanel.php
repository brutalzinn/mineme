<?php

namespace App\Livewire;

use App\Models\FtpAccount;
use App\Models\Modpack;
use App\Services\FtpAccountService;
use App\Services\FtpIngestService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use RuntimeException;

/**
 * A modpack's optional SFTP login, shown inside the file editor as an
 * alternative way to change the pack's files (large uploads).
 */
class ModpackFtpPanel extends Component
{
    #[Locked]
    public Modpack $modpack;

    #[Locked]
    public ?string $statusMessage = null;

    public function mount(Modpack $modpack): void
    {
        Gate::authorize('update', $modpack);

        $this->modpack = $modpack;

        $this->ensureAccount();
    }

    /**
     * Every modpack gets its SFTP login automatically the first time the
     * panel is shown, so creators never have to set it up themselves.
     */
    private function ensureAccount(): void
    {
        if (! $this->ftpAvailable || $this->ftpAccount) {
            return;
        }

        try {
            app(FtpAccountService::class)->provision($this->modpack);
        } catch (RuntimeException $e) {
            $this->addError('ftp', $e->getMessage());

            return;
        }

        unset($this->ftpAccount);
    }

    /**
     * The modpack's SFTP login, if one has been created.
     */
    #[Computed]
    public function ftpAccount(): ?FtpAccount
    {
        return $this->modpack->ftpAccount()->first();
    }

    /**
     * Whether this server can offer SFTP at all (SFTPGo configured).
     */
    #[Computed]
    public function ftpAvailable(): bool
    {
        return app(FtpAccountService::class)->available();
    }

    /**
     * Revoke the current password by generating a new one. The old one stops
     * working immediately.
     */
    public function rotateFtpPassword(): void
    {
        Gate::authorize('update', $this->modpack);

        $this->ensureAccount();
        $account = $this->ftpAccount;

        if (! $account) {
            return;
        }

        try {
            app(FtpAccountService::class)->rotate($account);
        } catch (RuntimeException $e) {
            $this->addError('ftp', $e->getMessage());

            return;
        }

        unset($this->ftpAccount);

        $this->statusMessage = 'New password generated. The old one no longer works; update your SFTP client.';
    }

    public function publishFtpUploads(): void
    {
        Gate::authorize('update', $this->modpack);

        $this->ensureAccount();
        $account = $this->ftpAccount;

        if (! $account) {
            return;
        }

        $job = app(FtpIngestService::class)->ingest($account);

        unset($this->ftpAccount);

        if ($job) {
            $this->dispatch('ftp-publish-queued');
            $this->statusMessage = 'Your SFTP uploads are being published as a new version. Reload the editor once it finishes to see the files.';
        } else {
            $this->statusMessage = 'No new files in the SFTP inbox.';
        }
    }

    public function render(): View
    {
        return view('livewire.modpack-ftp-panel');
    }
}
