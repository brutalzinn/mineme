<?php

namespace App\Livewire;

use App\Jobs\ProcessModpackCommit;
use App\Models\CommitJob;
use App\Models\Modpack;
use App\Services\ChunkedUploadStore;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Creator-facing modpack publishing wizard.
 *
 * Steps: name -> cover image (optional) -> mc_version -> loader_type ->
 * files (folder drag-and-drop) -> review/publish.
 *
 * The "files" step is fed by the shared drop zone
 * (resources/js/modpack-file-drop.js), which uploads every file in chunks
 * through ChunkedUploadController and then hands the resulting claim tokens
 * to attachUploads(). They are kept in $stagedUploads (path => token).
 *
 * Publishing creates the Modpack row synchronously, moves the assembled
 * uploads into a per-publish staging directory, and dispatches ProcessModpackCommit to actually build the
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

    /**
     * Completed chunked uploads: relative path => ChunkedUploadStore token.
     *
     * @var array<string, string>
     */
    #[Locked]
    public array $stagedUploads = [];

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
     * Called by the drop zone with the tokens of uploads that finished.
     * Later uploads to the same path replace earlier ones.
     *
     * @param  string[]  $tokens
     */
    public function attachUploads(ChunkedUploadStore $store, array $tokens): void
    {
        $this->resetErrorBag('stagedFiles');

        foreach ($tokens as $token) {
            $upload = $store->find((int) Auth::id(), (string) $token);

            if ($upload === null) {
                $this->addError('stagedFiles', 'An upload expired or is unknown - drop it again.');

                continue;
            }

            $this->stagedUploads[$upload['path']] = (string) $token;
        }

        ksort($this->stagedUploads);
    }

    /**
     * Clear everything staged for the files step, so the creator can retry
     * a drop from scratch.
     */
    public function clearStagedFiles(ChunkedUploadStore $store): void
    {
        foreach ($this->stagedUploads as $token) {
            $store->forget($token);
        }

        $this->stagedUploads = [];
        $this->resetErrorBag('stagedFiles');
    }

    protected function filesStepIsValid(): bool
    {
        $store = app(ChunkedUploadStore::class);

        foreach ($this->stagedUploads as $path => $token) {
            if ($store->find((int) Auth::id(), $token) === null) {
                unset($this->stagedUploads[$path]);
                $this->addError('stagedFiles', "Upload of [{$path}] expired - drop it again.");
            }
        }

        return ! $this->getErrorBag()->has('stagedFiles');
    }

    public function publish(): void
    {
        Gate::authorize('create', Modpack::class);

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
        if ($this->stagedUploads === []) {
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
     * Move every completed upload into a per-publish staging directory the
     * queue worker reads from.
     *
     * @return array<string, string> relativePath => absolute local staged path
     */
    protected function stageUploadsForJob(Modpack $modpack): array
    {
        $store = app(ChunkedUploadStore::class);
        $stagingDir = storage_path('app/mineme-staging/'.(string) Str::uuid());
        File::ensureDirectoryExists($stagingDir);

        $filesToPut = [];

        foreach ($this->stagedUploads as $relativePath => $token) {
            $upload = $store->find((int) Auth::id(), $token);

            if ($upload === null) {
                continue;
            }

            $destination = $stagingDir.'/'.$relativePath;

            File::ensureDirectoryExists(dirname($destination));
            File::move($upload['absolutePath'], $destination);
            $store->forget($token);

            $filesToPut[$relativePath] = $destination;
        }

        $this->stagedUploads = [];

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
