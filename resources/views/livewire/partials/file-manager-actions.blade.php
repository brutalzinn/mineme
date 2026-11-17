{{-- Rename / move / delete row actions for a file or folder in the CommitEditor file manager. Expects $path. --}}
@php($jsPath = \Illuminate\Support\Js::from($path))
<button type="button"
    x-on:click="let name = prompt('Rename to', {{ \Illuminate\Support\Js::from(\App\Support\ModpackPath::basename($path)) }}); if (name) { $wire.renameEntry({{ $jsPath }}, name) }"
    class="mc-link" data-testid="rename-button">Rename</button>
<button type="button"
    x-on:click="let folder = prompt('Move to folder (empty or / for the root)', {{ \Illuminate\Support\Js::from(\App\Support\ModpackPath::parent($path)) }}); if (folder !== null) { $wire.moveEntry({{ $jsPath }}, folder) }"
    class="mc-link" data-testid="move-button">Move</button>
<button type="button"
    wire:click="deleteEntry({{ $jsPath }})"
    wire:confirm="Delete {{ $path }}?"
    class="font-bold text-red-700 underline underline-offset-2" data-testid="toggle-delete-button">Delete</button>
