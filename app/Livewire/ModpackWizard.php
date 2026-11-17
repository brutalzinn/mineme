<?php

namespace App\Livewire;

use App\Jobs\ProcessModpackCommit;
use App\Models\CommitJob;
use App\Models\Modpack;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Creator-facing modpack publishing wizard.
 *
 * Steps: name -> cover image (optional) -> mc_version -> loader_type ->
 * files (folder drag-and-drop) -> review/publish.
 *
 * The "files" step is fed by custom JS in the Blade view (see
 * resources/views/livewire/modpack-wizard.blade.php) that walks dropped
 * folder entries via the HTML5 DataTransferItem API and uploads the
 * resulting File objects through Livewire's uploadMultiple() JS API into
 * $stagedFiles, while separately reporting the matching relative paths into
 * $stagedFilePaths (paired by array index - see setStagedPaths()).
 *
 * Publishing creates the Modpack row synchronously, stages the uploaded
 * files out of Livewire's temp storage into a plain local staging
 * directory, and dispatches ProcessModpackCommit to actually build the
 * commit asynchronously (database queue driver - no Redis).
 */
#[Layout('layouts.app')]
class ModpackWizard extends Component
{
    use WithFileUploads;

    public int $step = 1;

    public string $name = '';

    /** @var TemporaryUploadedFile|null */
    public $coverImage = null;

    public string $mcVersion = '1.20.1';

    public string $loaderType = 'forge';

    /** @var TemporaryUploadedFile[] */
    public array $stagedFiles = [];

    /**
     * Relative destination paths for $stagedFiles, paired by array index.
     * Populated client-side by the folder-drop JS via setStagedPaths().
     *
     * @var string[]
     */
    public array $stagedFilePaths = [];

    public bool $publishing = false;

    public ?int $commitJobId = null;

    public ?string $publishError = null;

    public function rulesForStep(int $step): array
    {
        return match ($step) {
            1 => ['name' => ['required', 'string', 'max:255']],
            2 => ['coverImage' => ['nullable', 'image', 'max:5120']],
            3 => ['mcVersion' => ['required', 'string', 'max:20']],
            4 => ['loaderType' => ['required', Rule::in(['forge', 'fabric'])]],
            default => [],
        };
    }

    public function nextStep(): void
    {
        $this->resetErrorBag();

        $rules = $this->rulesForStep($this->step);

        if ($rules !== []) {
            $this->validate($rules);
        }

        if ($this->step === 5 && ! $this->filesStepIsValid()) {
            return;
        }

        $this->step = min($this->step + 1, 6);
    }

    public function previousStep(): void
    {
        $this->resetErrorBag();
        $this->step = max($this->step - 1, 1);
    }

    /**
     * Called from the drop-zone JS once it has finished walking the dropped
     * entries and knows the relative destination path for every file it is
     * about to upload. Must be called with an array the same length as (and
     * in the same order as) the files handed to uploadMultiple('stagedFiles', ...).
     *
     * @param  string[]  $paths
     */
    public function setStagedPaths(array $paths): void
    {
        $this->stagedFilePaths = $paths;
    }

    /**
     * Clear everything staged for the files step, so the creator can retry
     * a drop from scratch.
     */
    public function clearStagedFiles(): void
    {
        $this->stagedFiles = [];
        $this->stagedFilePaths = [];
        $this->resetErrorBag('stagedFiles');
    }

    protected function filesStepIsValid(): bool
    {
        if (count($this->stagedFiles) !== count($this->stagedFilePaths)) {
            $this->addError('stagedFiles', 'Upload did not finish correctly - file count does not match path count. Try dropping again.');

            return false;
        }

        return true;
    }

    public function publish(): void
    {
        $this->resetErrorBag();

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'coverImage' => ['nullable', 'image', 'max:5120'],
            'mcVersion' => ['required', 'string', 'max:20'],
            'loaderType' => ['required', Rule::in(['forge', 'fabric'])],
        ]);

        if (! $this->filesStepIsValid()) {
            $this->step = 5;

            return;
        }

        $this->publishing = true;

        $slug = $this->generateUniqueSlug($this->name);

        $coverImagePath = $this->coverImage?->store('modpack-covers', 'public');

        $modpack = Modpack::create([
            'user_id' => Auth::id(),
            'name' => $this->name,
            'slug' => $slug,
            'cover_image' => $coverImagePath,
            'loader_type' => $this->loaderType,
            'mc_version' => $this->mcVersion,
        ]);

        // Files are optional: an empty pack can be filled later from the editor (or FTP).
        if (empty($this->stagedFiles)) {
            $this->redirect(route('modpacks.show', $modpack->slug));

            return;
        }

        $filesToPut = $this->stageUploadsForJob($modpack);

        $commitJob = CommitJob::create([
            'modpack_id' => $modpack->id,
            'status' => 'pending',
        ]);

        ProcessModpackCommit::dispatch(
            $modpack->id,
            $filesToPut,
            [],
            'Initial publish via wizard',
            $commitJob->id,
        );

        $this->commitJobId = $commitJob->id;
    }

    /**
     * Move every staged upload out of Livewire's temporary upload storage
     * into a plain local staging directory the queue worker can read from
     * independently of Livewire's own temp-file lifecycle/cleanup.
     *
     * @return array<string, string> relativePath => absolute local staged path
     */
    protected function stageUploadsForJob(Modpack $modpack): array
    {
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

    protected function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'modpack';
        $slug = $base;
        $suffix = 2;

        while (Modpack::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    /**
     * Polled every couple of seconds while a publish is in progress (see the
     * wire:poll in the view). Redirects to the modpack's show page once the
     * async commit job finishes, or surfaces the error if it failed.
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
            $modpack = $commitJob->modpack;
            $this->redirect(route('modpacks.show', $modpack->slug));

            return;
        }

        if ($commitJob->status === 'failed') {
            $this->publishing = false;
            $this->publishError = $commitJob->error_message ?? 'Something went wrong while publishing.';
        }
    }

    public function render()
    {
        return view('livewire.modpack-wizard');
    }
}
