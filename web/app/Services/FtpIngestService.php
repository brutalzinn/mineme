<?php

namespace App\Services;

use App\Jobs\ProcessModpackCommit;
use App\Models\CommitJob;
use App\Models\FtpAccount;
use App\Support\ModpackPath;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Turns everything a creator dropped into their SFTP inbox into a single
 * commit, through the same ProcessModpackCommit -> CommitService path the web
 * file manager uses. Uploads are moved into a private staging directory
 * first, so the queue worker can read them after the inbox has been emptied.
 */
class FtpIngestService
{
    /** Junk some SFTP clients write next to real files. */
    public const IGNORED_FILENAMES = ['.DS_Store', 'Thumbs.db', 'desktop.ini'];

    /**
     * @return CommitJob|null null when the inbox holds no new files
     */
    public function ingest(FtpAccount $account, string $message = 'Uploaded via SFTP'): ?CommitJob
    {
        $inbox = $this->inboxPath($account->username);

        if (! File::isDirectory($inbox)) {
            return null;
        }

        [$files, $error] = $this->collectFiles($inbox);

        if ($files === []) {
            $account->update(['last_error' => $error]);

            return null;
        }

        $staging = storage_path('app/mineme-ftp-staging/'.Str::uuid());
        $filesToPut = [];

        foreach ($files as $path => $absolutePath) {
            $target = $staging.'/'.$path;
            File::ensureDirectoryExists(dirname($target));
            // The inbox is a separate volume in Docker; rename() across
            // filesystems warns when it cannot keep the SFTP user's ownership.
            File::copy($absolutePath, $target);
            File::delete($absolutePath);
            $filesToPut[$path] = $target;
        }

        $this->removeEmptyDirectories($inbox);

        $commitJob = CommitJob::create([
            'modpack_id' => $account->modpack_id,
            'status' => 'pending',
        ]);

        ProcessModpackCommit::dispatch(
            $account->modpack_id,
            $filesToPut,
            [],
            $message,
            $commitJob->id,
        );

        $account->update([
            'last_ingested_at' => now(),
            'last_error' => $error,
        ]);

        return $commitJob;
    }

    /**
     * Read the inbox, deleting junk files and reporting unsafe paths. Unsafe
     * paths are left in place so the creator can rename them.
     *
     * @return array{0: array<string, string>, 1: ?string} relative path => absolute path (sorted), error summary
     */
    private function collectFiles(string $inbox): array
    {
        $files = [];
        $errors = [];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($inbox, RecursiveDirectoryIterator::SKIP_DOTS),
        );

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            if (in_array($file->getFilename(), self::IGNORED_FILENAMES, true)) {
                File::delete($file->getPathname());

                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($inbox) + 1));

            try {
                $files[ModpackPath::normalize($relative)] = $file->getPathname();
            } catch (InvalidArgumentException $e) {
                $errors[] = $e->getMessage();
            }
        }

        ksort($files);

        return [$files, $errors === [] ? null : implode(' ', array_unique($errors))];
    }

    private function inboxPath(string $username): string
    {
        return rtrim((string) config('ftp.inbox_root'), '/').'/'.$username;
    }

    /**
     * SFTP clients create the folder tree they upload; clean up the empty
     * leftovers so the next sync starts from a clean inbox.
     */
    private function removeEmptyDirectories(string $root): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        /** @var SplFileInfo $entry */
        foreach ($iterator as $entry) {
            if ($entry->isDir() && count(File::files($entry->getPathname())) === 0 && count(File::directories($entry->getPathname())) === 0) {
                File::deleteDirectory($entry->getPathname());
            }
        }
    }
}
