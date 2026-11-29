<?php

use App\Http\Controllers\ChunkedUploadController;
use App\Http\Controllers\ModpackController;
use App\Livewire\Admin\UserForm;
use App\Livewire\Admin\UserIndex;
use App\Livewire\CommitEditor;
use App\Livewire\ModpackSettings;
use App\Livewire\ModpackWizard;
use App\Models\Modpack;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome');

Route::view('dashboard', 'dashboard')
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

Route::get('modpacks/create', ModpackWizard::class)
    ->middleware(['auth', 'verified', 'can:create,'.Modpack::class])
    ->name('modpacks.create');

Route::get('modpacks/{slug}/edit', CommitEditor::class)
    ->middleware(['auth', 'verified'])
    ->name('modpacks.edit');

Route::get('modpacks/{slug}/settings', ModpackSettings::class)
    ->middleware(['auth', 'verified'])
    ->name('modpacks.settings');

Route::post('modpacks/{slug}/rollback/{commit}', [ModpackController::class, 'rollback'])
    ->middleware(['auth', 'verified'])
    ->name('modpacks.rollback');

Route::get('modpacks/{slug}', [ModpackController::class, 'show'])
    ->middleware(['auth', 'verified'])
    ->name('modpacks.show');

Route::middleware(['auth', 'verified'])->prefix('uploads')->name('uploads.')->group(function () {
    Route::post('/', [ChunkedUploadController::class, 'start'])->name('start');
    Route::put('{uploadId}/chunks/{index}', [ChunkedUploadController::class, 'chunk'])->whereNumber('index')->name('chunk');
    Route::post('{uploadId}/complete', [ChunkedUploadController::class, 'complete'])->name('complete');
});

Route::middleware(['auth', 'verified', 'permission:users.manage'])->prefix('admin/users')->name('admin.users.')->group(function () {
    Route::get('/', UserIndex::class)->name('index');
    Route::get('create', UserForm::class)->name('create');
    Route::get('{user}/edit', UserForm::class)->name('edit');
});

require __DIR__.'/auth.php';
