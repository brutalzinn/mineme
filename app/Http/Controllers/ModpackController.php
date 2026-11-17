<?php

namespace App\Http\Controllers;

use App\Models\Modpack;
use Illuminate\Contracts\View\View;

class ModpackController extends Controller
{
    /**
     * Minimal modpack show page: just enough to visually confirm a publish
     * worked - lists the head commit's files (path + size).
     */
    public function show(string $slug): View
    {
        $modpack = Modpack::where('slug', $slug)->firstOrFail();

        $files = [];

        if ($modpack->head_commit_id) {
            $files = $modpack->headCommit
                ->files()
                ->with('blob')
                ->orderBy('file_path')
                ->get();
        }

        $commits = $modpack->commits()
            ->withCount([
                'files as added_count' => fn ($q) => $q->where('change_type', 'added'),
                'files as modified_count' => fn ($q) => $q->where('change_type', 'modified'),
            ])
            ->orderByDesc('created_at')
            ->get();

        return view('modpacks.show', [
            'modpack' => $modpack,
            'files' => $files,
            'commits' => $commits,
        ]);
    }
}
