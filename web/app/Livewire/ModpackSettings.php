<?php

namespace App\Livewire;

use App\Models\Modpack;
use App\Services\FtpAccountService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;
use RuntimeException;

/**
 * Edit a modpack's details (name, description, Minecraft version, picture) and delete it.
 * The slug never changes: players' mod configs point at it.
 * Deleting keeps blobs (they are shared, content-addressed).
 */
#[Layout('layouts.app')]
class ModpackSettings extends Component
{
    use WithFileUploads;

    public Modpack $modpack;

    public string $name = '';

    public string $description = '';

    public string $mcVersion = '';

    public $coverImage = null;

    public bool $removeCover = false;

    public function mount(string $slug): void
    {
        $this->modpack = Modpack::where('slug', $slug)->firstOrFail();

        Gate::authorize('update', $this->modpack);
        $this->name = $this->modpack->name;
        $this->description = (string) $this->modpack->description;
        $this->mcVersion = (string) $this->modpack->mc_version;
    }

    public function save(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'mcVersion' => ['required', 'string', 'max:20'],
            'coverImage' => ['nullable', 'image', 'max:5120'],
        ], [
            'name.required' => 'Your modpack needs a name.',
            'mcVersion.required' => 'Pick a Minecraft version.',
            'coverImage.image' => 'The picture must be an image (PNG, JPG...).',
            'coverImage.max' => 'The picture is too big (5 MB max).',
        ]);

        $data = [
            'name' => $this->name,
            'description' => $this->description !== '' ? $this->description : null,
            'mc_version' => $this->mcVersion,
        ];

        if ($this->coverImage) {
            $this->deleteCoverFile();
            $data['cover_image'] = $this->coverImage->store('modpack-covers', 'public');
        } elseif ($this->removeCover) {
            $this->deleteCoverFile();
            $data['cover_image'] = null;
        }

        $this->modpack->update($data);
        $this->coverImage = null;
        $this->removeCover = false;

        session()->flash('status', 'Saved! Your changes are live.');
    }

    public function delete()
    {
        Gate::authorize('delete', $this->modpack);

        $this->deleteCoverFile();

        if ($account = $this->modpack->ftpAccount) {
            try {
                app(FtpAccountService::class)->revoke($account);
            } catch (RuntimeException $e) {
                // The pack is going away anyway; surface the leftover login in
                // the logs instead of blocking the delete.
                report($e);
            }
        }

        $name = $this->modpack->name;
        $this->modpack->delete();

        session()->flash('status', "\"{$name}\" was deleted.");

        return $this->redirectRoute('dashboard', navigate: true);
    }

    protected function deleteCoverFile(): void
    {
        if ($this->modpack->cover_image) {
            Storage::disk('public')->delete($this->modpack->cover_image);
        }
    }

    public function render()
    {
        return view('livewire.modpack-settings');
    }
}
