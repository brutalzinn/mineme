<?php

namespace App\Jobs;

use App\Models\CommitJob;
use App\Models\Modpack;
use App\Services\CommitService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Runs an already-staged commit through CommitService on the queue (database
 * driver), so the wizard's publish action doesn't block on blob ingestion.
 *
 * All the actual commit-creation logic (snapshot resolution, blob ingestion,
 * diffing, transaction) lives in CommitService — this job is just the async
 * wrapper that tracks progress via a commit_jobs row.
 */
class ProcessModpackCommit implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @param  array<string, string>  $filesToPut  relativePath => locally staged file path (adds/modifies)
     * @param  array<int, string>  $pathsToDelete  relative paths to remove
     * @param  string  $message  commit message
     * @param  int  $commitJobId  id of the commit_jobs row tracking this run
     */
    public function __construct(
        public int $modpackId,
        public array $filesToPut,
        public array $pathsToDelete,
        public string $message,
        public int $commitJobId,
    ) {}

    /**
     * Execute the job.
     */
    public function handle(CommitService $commitService): void
    {
        $commitJob = CommitJob::find($this->commitJobId);

        if (! $commitJob) {
            // The tracking row is gone; nothing to report progress to, and
            // nothing identifies this run to the UI anymore. Bail quietly.
            return;
        }

        $commitJob->update(['status' => 'processing']);

        try {
            $modpack = Modpack::findOrFail($this->modpackId);

            $commit = $commitService->createCommit(
                $modpack,
                $this->filesToPut,
                $this->pathsToDelete,
                $this->message,
            );

            $this->deleteFtpStagingFiles();

            $commitJob->update([
                'status' => 'done',
                'resulting_commit_id' => $commit->id,
            ]);
        } catch (Throwable $e) {
            $commitJob->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * SFTP ingests copy uploads into a private staging directory before they
     * are committed. Once the blobs exist the staging copies are garbage.
     */
    private function deleteFtpStagingFiles(): void
    {
        $stagingRoot = storage_path('app/mineme-ftp-staging').DIRECTORY_SEPARATOR;

        foreach ($this->filesToPut as $localPath) {
            if (str_starts_with($localPath, $stagingRoot)) {
                @unlink($localPath);
            }
        }
    }
}
