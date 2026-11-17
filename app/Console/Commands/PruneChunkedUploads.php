<?php

namespace App\Console\Commands;

use App\Services\ChunkedUploadStore;
use Illuminate\Console\Command;

class PruneChunkedUploads extends Command
{
    protected $signature = 'app:prune-chunked-uploads {--hours=24 : Remove uploads untouched for this many hours}';

    protected $description = 'Delete abandoned chunked uploads and unclaimed assembled files';

    public function handle(ChunkedUploadStore $store): int
    {
        $removed = $store->pruneOlderThan(now()->subHours((int) $this->option('hours')));

        $this->info("Removed {$removed} stale upload(s).");

        return self::SUCCESS;
    }
}
