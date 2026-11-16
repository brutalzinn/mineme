<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\UnknownCommitException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ModpackDiffRequest;
use App\Models\Modpack;
use App\Services\ModpackDiffService;
use Illuminate\Http\JsonResponse;

class ModpackDiffController extends Controller
{
    /**
     * GET /api/modpacks/{slug}/diff?current_commit={hash}
     */
    public function __invoke(ModpackDiffRequest $request, string $slug, ModpackDiffService $diffService): JsonResponse
    {
        $modpack = Modpack::where('slug', $slug)->firstOrFail();

        $currentCommit = $request->query('current_commit');

        try {
            $result = $diffService->resolve($modpack, $currentCommit);
        } catch (UnknownCommitException) {
            return response()->json([
                'error' => 'unknown_commit',
                'action' => 'reset',
            ], 409);
        }

        return response()->json([
            'modpack' => [
                'slug' => $modpack->slug,
                'mc_version' => $modpack->mc_version,
                'loader_type' => $modpack->loader_type,
            ],
            'from_commit' => $result['from_commit'],
            'to_commit' => $result['to_commit'],
            'add' => $result['add'],
            'modify' => $result['modify'],
            'delete' => $result['delete'],
        ]);
    }
}
