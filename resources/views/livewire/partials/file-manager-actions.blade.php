{{-- Rename / move / delete row actions for a file or folder in the CommitEditor file manager. Expects $path. --}}
@php($jsPath = \Illuminate\Support\Js::from($path))
<button type="button"
    x-on:click="let name = prompt('Rename to', {{ \Illuminate\Support\Js::from(\App\Support\ModpackPath::basename($path)) }}); if (name) { $wire.renameEntry({{ $jsPath }}, name) }"
    class="text-sky-700 underline" data-testid="rename-button">Rename</button>
<button type="button"
    x-on:click="let folder = prompt('Move to folder (empty or / for the root)', {{ \Illuminate\Support\Js::from(\App\Support\ModpackPath::parent($path)) }}); if (folder !== null) { $wire.moveEntry({{ $jsPath }}, folder) }"
    class="text-sky-700 underline" data-testid="move-button">Move</button>
<button type="button"
    wire:click="deleteEntry({{ $jsPath }})"
    wire:confirm="Delete {{ $path }}?"
    class="text-red-600 underline" data-testid="toggle-delete-button">Delete</button>
