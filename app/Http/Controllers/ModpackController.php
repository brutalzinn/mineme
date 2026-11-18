<?php

namespace App\Http\Controllers;

use App\Exceptions\NoChangesToCommitException;
use App\Models\Modpack;
use App\Services\CommitService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class ModpackController extends Controller
{
    /**
     * Minimal modpack show page: just enough to visually confirm a publish
     * worked - lists the head commit's files (path + size).
     */
    public function show(string $slug): View
    {
        $modpack = Modpack::where('slug', $slug)->firstOrFail();

        Gate::authorize('view', $modpack);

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
            ->get();

        $commits = $modpack->orderHistory($commits);

        return view('modpacks.show', [
            'modpack' => $modpack,
            'files' => $files,
            'commits' => $commits,
        ]);
    }

    /**
     * Restore the pack to an earlier commit's tree by creating a new head
     * commit (history is never rewritten). Players sync to it on next launch.
     */
    public function rollback(string $slug, string $commit, CommitService $commitService): RedirectResponse
    {
        $modpack = Modpack::where('slug', $slug)->firstOrFail();

        Gate::authorize('update', $modpack);

        try {
            $newCommit = $commitService->rollbackTo($modpack, $commit);
        } catch (NoChangesToCommitException) {
            return redirect()->route('modpacks.show', $slug)
                ->with('status', 'The pack already matches version '.$commit.'.');
        }

        return redirect()->route('modpacks.show', $slug)
            ->with('status', 'Rolled back to '.$commit.' (new version '.$newCommit->id.').');
    }
}
