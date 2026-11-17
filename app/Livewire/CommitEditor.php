<?php

namespace App\Livewire;

use App\Jobs\ProcessModpackCommit;
use App\Models\CommitFile;
use App\Models\CommitJob;
use App\Models\Modpack;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Lets a modpack owner edit an existing modpack's files: delete files from
 * the current head snapshot, and add/replace files at any path (reusing
 * the same folder-drop upload widget as the creation wizard - see
 * resources/views/livewire/partials/file-drop-zone.blade.php). Publishing
 * dispatches the same ProcessModpackCommit/CommitService path the wizard
 * uses, with filesToPut (adds/modifies) and pathsToDelete.
 */
#[Layout('layouts.app')]
class CommitEditor extends Component
{
    use WithFileUploads;

    public Modpack $modpack;

    /**
     * The head commit's current file tree, for display: path => ['hash' => ..., 'size' => ...].
     *
     * @var array<string, array{hash: string, size: int}>
     */
    public array $currentFiles = [];

    /**
     * Paths from $currentFiles marked for deletion. Purely client/server
     * state until publish() - toggling a path again undoes it.
     *
     * @var string[]
     */
    public array $pathsMarkedForDeletion = [];

    /** @var TemporaryUploadedFile[] */
    public array $stagedFiles = [];

    /**
     * Relative destination paths for $stagedFiles, paired by array index.
     * A path that already exists in $currentFiles is a modify; a new path
     * is an add. Populated client-side by the shared drop-zone JS.
     *
     * @var string[]
     */
    public array $stagedFilePaths = [];

    public string $message = '';

    public ?int $commitJobId = null;

    public ?string $publishError = null;

    public function mount(string $slug): void
    {
        $modpack = Modpack::where('slug', $slug)->firstOrFail();

        abort_unless($modpack->user_id === Auth::id(), 403);

        $this->modpack = $modpack;
        $this->loadCurrentFiles();
    }

    protected function loadCurrentFiles(): void
    {
        if (! $this->modpack->head_commit_id) {
            $this->currentFiles = [];

            return;
        }

        $this->currentFiles = CommitFile::where('commit_id', $this->modpack->head_commit_id)
            ->with('blob')
            ->orderBy('file_path')
            ->get()
            ->mapWithKeys(fn (CommitFile $f) => [
                $f->file_path => [
                    'hash' => $f->file_hash,
                    'size' => $f->blob?->size_bytes ?? 0,
                ],
            ])
            ->all();
    }

    /**
     * Mark a current file for deletion, or undo that mark if called again
     * on the same path. Nothing is persisted until publish().
     */
    public function toggleDelete(string $path): void
    {
        if (in_array($path, $this->pathsMarkedForDeletion, true)) {
            $this->pathsMarkedForDeletion = array_values(
                array_diff($this->pathsMarkedForDeletion, [$path])
            );
        } else {
            $this->pathsMarkedForDeletion[] = $path;
        }
    }

    /**
     * Called from the shared drop-zone JS once it knows the relative
     * destination path for every file about to be uploaded via
     * uploadMultiple('stagedFiles', ...). Must be the same length as, and
     * in the same order as, those files.
     *
     * @param  string[]  $paths
     */
    public function setStagedPaths(array $paths): void
    {
        $this->stagedFilePaths = $paths;
    }

    public function clearStagedFiles(): void
    {
        $this->stagedFiles = [];
        $this->stagedFilePaths = [];
        $this->resetErrorBag('stagedFiles');
    }

    public function publish(): void
    {
        $this->resetErrorBag();

        if (count($this->stagedFiles) !== count($this->stagedFilePaths)) {
            $this->addError('stagedFiles', 'Upload did not finish correctly - file count does not match path count. Try again.');

            return;
        }

        if (empty($this->stagedFiles) && empty($this->pathsMarkedForDeletion)) {
            $this->addError('publish', 'Nothing to publish - add, replace, or delete at least one file first.');

            return;
        }

        $filesToPut = $this->stageUploadsForJob();

        $commitJob = CommitJob::create([
            'modpack_id' => $this->modpack->id,
            'status' => 'pending',
        ]);

        ProcessModpackCommit::dispatch(
            $this->modpack->id,
            $filesToPut,
            array_values($this->pathsMarkedForDeletion),
            $this->message !== '' ? $this->message : 'Edited via modpack editor',
            $commitJob->id,
        );

        $this->commitJobId = $commitJob->id;
    }

    /**
     * @return array<string, string> relativePath => absolute local staged path
     */
    protected function stageUploadsForJob(): array
    {
        if (empty($this->stagedFiles)) {
            return [];
        }

        $stagingDir = storage_path('app/mineme-staging/'.(string) Str::uuid());
        File::ensureDirectoryExists($stagingDir);

        $filesToPut = [];

        foreach ($this->stagedFiles as $index => $uploadedFile) {
            $relativePath = $this->stagedFilePaths[$index];
            $destination = $stagingDir.'/'.$relativePath;

            File::ensureDirectoryExists(dirname($destination));
            File::copy($uploadedFile->getRealPath(), $destination);

            $filesToPut[$relativePath] = $destination;
        }

        return $filesToPut;
    }

    /**
     * Polled every couple of seconds while a publish is in progress. Redirects
     * to the modpack's show page once the async commit job finishes, or
     * surfaces the error (including a NoChangesToCommitException message,
     * which is already a friendly sentence) if it failed.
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

    public function render()
    {
        return view('livewire.commit-editor');
    }
}
