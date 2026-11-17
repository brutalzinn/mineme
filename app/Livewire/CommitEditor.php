<?php

namespace App\Livewire;

use App\Jobs\ProcessModpackCommit;
use App\Models\CommitFile;
use App\Models\CommitJob;
use App\Models\FileBlob;
use App\Models\Modpack;
use App\Support\ModpackPath;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use ZipArchive;

/**
 * cPanel-style file manager for an existing modpack.
 *
 * The owner browses a folder tree, then creates and deletes folders, renames,
 * moves and deletes files, uploads into the current folder, extracts .zip
 * archives in place, and edits text files in the browser. Every change goes
 * to an in-memory working tree ($tree) and nothing is persisted until
 * publish(). Publish diffs the tree against the head snapshot and dispatches
 * one ProcessModpackCommit, which calls CommitService.
 *
 * A tree entry is either still backed by an existing blob (unchanged or
 * moved: 'staged' is null) or by a file in this session's staging dir
 * (an upload, an extracted zip entry or edited text).
 */
#[Layout('layouts.app')]
class CommitEditor extends Component
{
    use WithFileUploads;

    public const TEXT_EXTENSIONS = ['toml', 'json', 'json5', 'cfg', 'txt', 'properties', 'snbt', 'yml', 'yaml', 'ini', 'conf', 'js', 'md', 'mcmeta', 'lang', 'csv', 'xml'];

    public const MAX_EDITABLE_BYTES = 1024 * 1024;

    public const MAX_ZIP_ENTRIES = 5000;

    public const MAX_ZIP_UNCOMPRESSED_BYTES = 1024 * 1024 * 1024;

    public Modpack $modpack;

    /**
     * The head commit's snapshot: path => hash.
     *
     * @var array<string, string>
     */
    #[Locked]
    public array $headSnapshot = [];

    /**
     * The working tree being edited.
     *
     * @var array<string, array{hash: string, size: int, staged: ?string}>
     */
    #[Locked]
    public array $tree = [];

    /**
     * Folders the user created that hold no files yet. Commits only store
     * files, so these disappear on publish unless something is put in them.
     *
     * @var string[]
     */
    #[Locked]
    public array $extraFolders = [];

    #[Locked]
    public string $stagingId = '';

    /** The folder currently open in the file list ('' is the pack root). */
    public string $currentPath = '';

    /** @var TemporaryUploadedFile[] */
    public array $stagedFiles = [];

    /**
     * Destination paths for $stagedFiles, paired by index, relative to the
     * folder that was open when the upload started. Set by the drop-zone JS.
     *
     * @var string[]
     */
    public array $stagedFilePaths = [];

    public ?string $editingPath = null;

    public string $editorContent = '';

    public ?string $notice = null;

    public string $message = '';

    public ?int $commitJobId = null;

    public ?string $publishError = null;

    public function mount(string $slug): void
    {
        $modpack = Modpack::where('slug', $slug)->firstOrFail();

        abort_unless($modpack->user_id === Auth::id(), 403);

        $this->modpack = $modpack;
        $this->stagingId = (string) Str::uuid();
        $this->loadHead();
    }

    protected function loadHead(): void
    {
        $this->headSnapshot = [];
        $this->tree = [];
        $this->extraFolders = [];

        if (! $this->modpack->head_commit_id) {
            return;
        }

        $files = CommitFile::where('commit_id', $this->modpack->head_commit_id)
            ->with('blob')
            ->orderBy('file_path')
            ->get();

        foreach ($files as $file) {
            $this->headSnapshot[$file->file_path] = $file->file_hash;
            $this->tree[$file->file_path] = [
                'hash' => $file->file_hash,
                'size' => $file->blob?->size_bytes ?? 0,
                'staged' => null,
            ];
        }
    }

    public function openFolder(string $path): void
    {
        $this->clearMessages();

        if ($path === '') {
            $this->currentPath = '';

            return;
        }

        $path = $this->guard(fn () => ModpackPath::normalize($path));

        if ($path !== null && in_array($path, $this->allFolders(), true)) {
            $this->currentPath = $path;
        }
    }

    public function createFolder(string $name): void
    {
        $this->clearMessages();

        $path = $this->guard(fn () => ModpackPath::join($this->currentPath, ModpackPath::name($name)));

        if ($path === null) {
            return;
        }

        if (isset($this->tree[$path]) || in_array($path, $this->allFolders(), true)) {
            $this->addError('fileManager', "'{$path}' already exists.");

            return;
        }

        $this->extraFolders[] = $path;
        sort($this->extraFolders);
    }

    /**
     * Delete a file, or a folder and everything under it.
     */
    public function deleteEntry(string $path): void
    {
        $this->clearMessages();

        if (isset($this->tree[$path])) {
            unset($this->tree[$path]);

            return;
        }

        $prefix = $path.'/';

        foreach (array_keys($this->tree) as $filePath) {
            if (str_starts_with($filePath, $prefix)) {
                unset($this->tree[$filePath]);
            }
        }

        $this->extraFolders = array_values(array_filter(
            $this->extraFolders,
            fn (string $folder) => $folder !== $path && ! str_starts_with($folder, $prefix),
        ));

        if ($this->currentPath === $path || str_starts_with($this->currentPath, $prefix)) {
            $this->currentPath = ModpackPath::parent($path);
        }
    }

    public function renameEntry(string $path, string $newName): void
    {
        $this->clearMessages();

        $target = $this->guard(fn () => ModpackPath::join(ModpackPath::parent($path), ModpackPath::name($newName)));

        if ($target !== null) {
            $this->relocate($path, $target);
        }
    }

    /**
     * Move a file or folder into another folder ('' or '/' for the root).
     */
    public function moveEntry(string $path, string $destinationFolder): void
    {
        $this->clearMessages();

        $destinationFolder = trim($destinationFolder, ' /');

        $target = $this->guard(fn () => ModpackPath::join($destinationFolder, ModpackPath::basename($path)));

        if ($target !== null) {
            $this->relocate($path, $target);
        }
    }

    protected function relocate(string $from, string $to): void
    {
        if ($from === $to) {
            return;
        }

        if (isset($this->tree[$to]) || in_array($to, $this->allFolders(), true)) {
            $this->addError('fileManager', "'{$to}' already exists.");

            return;
        }

        if (isset($this->tree[$from])) {
            $this->tree[$to] = $this->tree[$from];
            unset($this->tree[$from]);
            ksort($this->tree);

            return;
        }

        if (! in_array($from, $this->allFolders(), true)) {
            $this->addError('fileManager', "'{$from}' does not exist.");

            return;
        }

        if (str_starts_with($to.'/', $from.'/')) {
            $this->addError('fileManager', 'A folder cannot be moved inside itself.');

            return;
        }

        $fromPrefix = $from.'/';
        $newTree = [];

        foreach ($this->tree as $filePath => $entry) {
            $newPath = str_starts_with($filePath, $fromPrefix) ? $to.'/'.substr($filePath, strlen($fromPrefix)) : $filePath;
            $newTree[$newPath] = $entry;
        }

        ksort($newTree);
        $this->tree = $newTree;

        $this->extraFolders = array_values(array_map(
            fn (string $folder) => match (true) {
                $folder === $from => $to,
                str_starts_with($folder, $fromPrefix) => $to.'/'.substr($folder, strlen($fromPrefix)),
                default => $folder,
            },
            $this->extraFolders,
        ));

        if ($this->currentPath === $from || str_starts_with($this->currentPath, $fromPrefix)) {
            $this->currentPath = $to.substr($this->currentPath, strlen($from));
        }
    }

    /**
     * Called by the drop-zone JS before uploadMultiple('stagedFiles', ...).
     *
     * @param  string[]  $paths
     */
    public function setStagedPaths(array $paths): void
    {
        $this->stagedFilePaths = array_map(
            fn ($path) => $this->currentPath === '' ? (string) $path : $this->currentPath.'/'.$path,
            $paths,
        );
    }

    public function clearStagedFiles(): void
    {
        $this->stagedFiles = [];
        $this->stagedFilePaths = [];
        $this->resetErrorBag('stagedFiles');
    }

    /**
     * Livewire hook: once an upload finishes, copy every file into this
     * session's staging dir and put it in the working tree.
     */
    public function updatedStagedFiles(): void
    {
        $this->clearMessages();

        if (count($this->stagedFiles) !== count($this->stagedFilePaths)) {
            $this->addError('stagedFiles', 'Upload did not finish correctly - file count does not match path count. Try again.');
            $this->clearStagedFiles();

            return;
        }

        $rejected = [];

        foreach ($this->stagedFiles as $index => $uploadedFile) {
            try {
                $path = ModpackPath::normalize($this->stagedFilePaths[$index]);
            } catch (InvalidArgumentException) {
                $rejected[] = $this->stagedFilePaths[$index];

                continue;
            }

            $this->putStagedFile($path, $uploadedFile->getRealPath());
        }

        $this->stagedFiles = [];
        $this->stagedFilePaths = [];

        if ($rejected !== []) {
            $this->addError('stagedFiles', 'Skipped invalid paths: '.implode(', ', $rejected));
        }
    }

    /**
     * Extract a .zip from the working tree into the folder it sits in, then
     * remove the archive. Entry contents are streamed into staging (never
     * extractTo), so names like "../../x" or "/etc/x" can't write outside it.
     */
    public function extractZip(string $path): void
    {
        $this->clearMessages();

        if (! isset($this->tree[$path]) || strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'zip') {
            $this->addError('fileManager', 'Only .zip files in this pack can be extracted.');

            return;
        }

        $zip = new ZipArchive;

        if ($zip->open($this->localPathFor($this->tree[$path])) !== true) {
            $this->addError('fileManager', "'{$path}' is not a valid zip archive.");

            return;
        }

        if ($zip->numFiles > self::MAX_ZIP_ENTRIES) {
            $zip->close();
            $this->addError('fileManager', 'The archive has too many entries (max '.self::MAX_ZIP_ENTRIES.').');

            return;
        }

        $totalBytes = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $totalBytes += (int) ($zip->statIndex($i)['size'] ?? 0);
        }

        if ($totalBytes > self::MAX_ZIP_UNCOMPRESSED_BYTES) {
            $zip->close();
            $this->addError('fileManager', 'The archive is too large once extracted.');

            return;
        }

        $folder = ModpackPath::parent($path);
        $extracted = 0;
        $skipped = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = (string) $zip->getNameIndex($i);

            try {
                $target = ModpackPath::join($folder, ModpackPath::normalize($entryName));
            } catch (InvalidArgumentException) {
                $skipped[] = $entryName;

                continue;
            }

            if (str_ends_with($entryName, '/')) {
                if (! in_array($target, $this->allFolders(), true)) {
                    $this->extraFolders[] = $target;
                }

                continue;
            }

            $stream = $zip->getStream($entryName);

            if ($stream === false) {
                $skipped[] = $entryName;

                continue;
            }

            $stagedName = (string) Str::uuid();
            $destination = $this->stagingDir().'/'.$stagedName;
            File::ensureDirectoryExists($this->stagingDir());
            $out = fopen($destination, 'w');
            stream_copy_to_stream($stream, $out);
            fclose($out);
            fclose($stream);

            $this->putStagedEntry($target, $stagedName);
            $extracted++;
        }

        $zip->close();

        unset($this->tree[$path]);
        sort($this->extraFolders);

        $this->notice = "Extracted {$extracted} file(s) from {$path}.";

        if ($skipped !== []) {
            $this->notice .= ' Skipped unsafe entries: '.implode(', ', $skipped);
        }
    }

    public static function isEditable(string $path): bool
    {
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::TEXT_EXTENSIONS, true);
    }

    public function openEditor(string $path): void
    {
        $this->clearMessages();

        if (! isset($this->tree[$path]) || ! self::isEditable($path)) {
            $this->addError('fileManager', 'This file cannot be edited in the browser.');

            return;
        }

        if ($this->tree[$path]['size'] > self::MAX_EDITABLE_BYTES) {
            $this->addError('fileManager', 'This file is too large to edit in the browser.');

            return;
        }

        $content = @file_get_contents($this->localPathFor($this->tree[$path]));

        if ($content === false || ! mb_check_encoding($content, 'UTF-8')) {
            $this->addError('fileManager', 'This file could not be read as text.');

            return;
        }

        $this->editingPath = $path;
        $this->editorContent = $content;
    }

    public function saveEditor(): void
    {
        if ($this->editingPath === null || ! isset($this->tree[$this->editingPath])) {
            $this->closeEditor();

            return;
        }

        if (strlen($this->editorContent) > self::MAX_EDITABLE_BYTES) {
            $this->addError('editorContent', 'The file is too large.');

            return;
        }

        $stagedName = (string) Str::uuid();
        File::ensureDirectoryExists($this->stagingDir());
        File::put($this->stagingDir().'/'.$stagedName, $this->editorContent);

        $this->putStagedEntry($this->editingPath, $stagedName);
        $this->closeEditor();
    }

    public function closeEditor(): void
    {
        $this->editingPath = null;
        $this->editorContent = '';
        $this->resetErrorBag('editorContent');
    }

    public function resetChanges(): void
    {
        $this->clearMessages();
        $this->closeEditor();
        $this->currentPath = '';
        $this->loadHead();
    }

    /**
     * @return array{add: string[], modify: string[], delete: string[]}
     */
    public function pendingChanges(): array
    {
        $changes = ['add' => [], 'modify' => [], 'delete' => []];

        foreach ($this->tree as $path => $entry) {
            if (! isset($this->headSnapshot[$path])) {
                $changes['add'][] = $path;
            } elseif ($this->headSnapshot[$path] !== $entry['hash']) {
                $changes['modify'][] = $path;
            }
        }

        foreach (array_keys($this->headSnapshot) as $path) {
            if (! isset($this->tree[$path])) {
                $changes['delete'][] = $path;
            }
        }

        return $changes;
    }

    public function publish(): void
    {
        $this->resetErrorBag();

        $changes = $this->pendingChanges();

        if ($changes['add'] === [] && $changes['modify'] === [] && $changes['delete'] === []) {
            $this->addError('publish', 'Nothing to publish - add, replace, or delete at least one file first.');

            return;
        }

        $filesToPut = [];

        foreach ([...$changes['add'], ...$changes['modify']] as $path) {
            $filesToPut[$path] = $this->localPathFor($this->tree[$path]);
        }

        $commitJob = CommitJob::create([
            'modpack_id' => $this->modpack->id,
            'status' => 'pending',
        ]);

        ProcessModpackCommit::dispatch(
            $this->modpack->id,
            $filesToPut,
            $changes['delete'],
            $this->message !== '' ? $this->message : 'Edited via modpack editor',
            $commitJob->id,
        );

        $this->commitJobId = $commitJob->id;
    }

    /**
     * Polled while a publish is in progress. Redirects to the modpack page
     * once the job is done, or shows its error if it failed.
     */
    public function checkCommitJobStatus(): void
    {
        if (! $this->commitJobId) {
            return;
        }

        $commitJob = CommitJob::find($this->commitJobId);

        if (! $commitJob) {
            return;
        }

        if ($commitJob->status === 'done') {
            $this->redirect(route('modpacks.show', $this->modpack->slug));

            return;
        }

        if ($commitJob->status === 'failed') {
            $this->publishError = $commitJob->error_message ?? 'Something went wrong while publishing.';
        }
    }

    /**
     * Every folder implied by the tree's file paths plus the empty ones.
     *
     * @return string[]
     */
    public function allFolders(): array
    {
        $folders = [];

        foreach ([...array_keys($this->tree), ...array_map(fn ($f) => $f.'/x', $this->extraFolders)] as $path) {
            $parent = ModpackPath::parent($path);

            while ($parent !== '') {
                $folders[$parent] = true;
                $parent = ModpackPath::parent($parent);
            }
        }

        $folders = array_keys($folders);
        sort($folders);

        return $folders;
    }

    /**
     * Subfolders and files directly inside the current folder.
     *
     * @return array{folders: string[], files: array<string, array{hash: string, size: int, staged: ?string, status: string}>}
     */
    protected function currentEntries(): array
    {
        $changes = $this->pendingChanges();
        $prefix = $this->currentPath === '' ? '' : $this->currentPath.'/';

        $folders = array_values(array_filter(
            $this->allFolders(),
            fn (string $folder) => ModpackPath::parent($folder) === $this->currentPath,
        ));

        $files = [];

        foreach ($this->tree as $path => $entry) {
            if (str_starts_with($path, $prefix) && ModpackPath::parent($path) === $this->currentPath) {
                $entry['status'] = match (true) {
                    in_array($path, $changes['add'], true) => 'new',
                    in_array($path, $changes['modify'], true) => 'modified',
                    default => 'unchanged',
                };
                $files[$path] = $entry;
            }
        }

        return ['folders' => $folders, 'files' => $files];
    }

    protected function putStagedFile(string $path, string $sourcePath): void
    {
        $stagedName = (string) Str::uuid();
        File::ensureDirectoryExists($this->stagingDir());
        File::copy($sourcePath, $this->stagingDir().'/'.$stagedName);

        $this->putStagedEntry($path, $stagedName);
    }

    protected function putStagedEntry(string $path, string $stagedName): void
    {
        $localPath = $this->stagingDir().'/'.$stagedName;

        $this->tree[$path] = [
            'hash' => (string) sha1_file($localPath),
            'size' => (int) filesize($localPath),
            'staged' => $stagedName,
        ];

        ksort($this->tree);
    }

    /**
     * @param  array{hash: string, size: int, staged: ?string}  $entry
     */
    protected function localPathFor(array $entry): string
    {
        if ($entry['staged'] !== null) {
            return $this->stagingDir().'/'.$entry['staged'];
        }

        $storagePath = FileBlob::whereKey($entry['hash'])->value('storage_path')
            ?? 'blobs/'.substr($entry['hash'], 0, 2).'/'.substr($entry['hash'], 2, 4).'/'.$entry['hash'];

        return Storage::disk('public')->path($storagePath);
    }

    protected function stagingDir(): string
    {
        return storage_path('app/mineme-staging/'.$this->stagingId);
    }

    /**
     * Run a path operation, turning an invalid path into a file manager error.
     *
     * @param  callable(): string  $operation
     */
    protected function guard(callable $operation): ?string
    {
        try {
            return $operation();
        } catch (InvalidArgumentException $e) {
            $this->addError('fileManager', $e->getMessage());

            return null;
        }
    }

    protected function clearMessages(): void
    {
        $this->notice = null;
        $this->resetErrorBag(['fileManager', 'stagedFiles']);
    }

    public function render(): View
    {
        $changes = $this->pendingChanges();

        return view('livewire.commit-editor', [
            'folders' => $this->allFolders(),
            'entries' => $this->currentEntries(),
            'changeCounts' => array_map('count', $changes),
        ]);
    }
}
