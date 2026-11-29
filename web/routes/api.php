<?php

use App\Http\Controllers\Api\ModpackDiffController;
use Illuminate\Support\Facades\Route;

Route::get('/modpacks/{slug}/diff', ModpackDiffController::class)->name('api.modpacks.diff');
