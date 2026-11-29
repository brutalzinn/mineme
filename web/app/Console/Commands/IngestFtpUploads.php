<?php

namespace App\Console\Commands;

use App\Models\FtpAccount;
use App\Services\FtpIngestService;
use Illuminate\Console\Command;
use Throwable;

class IngestFtpUploads extends Command
{
    protected $signature = 'mineme:ingest-ftp';

    protected $description = 'Turn files uploaded over SFTP into modpack commits';

    public function handle(FtpIngestService $ingest): int
    {
        $commitCount = 0;

        FtpAccount::query()
            ->where('enabled', true)
            ->with('modpack')
            ->each(function (FtpAccount $account) use ($ingest, &$commitCount): void {
                try {
                    if ($ingest->ingest($account) !== null) {
                        $commitCount++;
                    }
                } catch (Throwable $e) {
                    // One broken account must not stop the others from publishing.
                    $account->update(['last_error' => $e->getMessage()]);
                    report($e);
                }
            });

        $this->info("Queued {$commitCount} commit(s) from SFTP uploads.");

        return self::SUCCESS;
    }
}
