<?php

namespace App\Http\Controllers;

use App\Http\Requests\StartChunkedUploadRequest;
use App\Services\ChunkedUploadStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * JSON endpoints behind the drop zone's chunked uploader
 * (resources/js/modpack-file-drop.js). See ChunkedUploadStore.
 */
class ChunkedUploadController extends Controller
{
    public function __construct(protected ChunkedUploadStore $store) {}

    public function start(StartChunkedUploadRequest $request): JsonResponse
    {
        try {
            $uploadId = $this->store->start(
                $request->user()->id,
                $request->string('path')->toString(),
                $request->integer('size'),
                $request->integer('chunk_count'),
            );
        } catch (InvalidArgumentException $e) {
            return $this->invalid($e);
        }

        return response()->json([
            'upload_id' => $uploadId,
            'chunk_size' => ChunkedUploadStore::CHUNK_SIZE,
        ], 201);
    }

    public function chunk(Request $request, string $uploadId, int $index): JsonResponse
    {
        try {
            $found = $this->store->putChunk(
                $request->user()->id,
                $uploadId,
                $index,
                $request->getContent(),
                $request->header('X-Chunk-Sha1'),
            );
        } catch (InvalidArgumentException $e) {
            return $this->invalid($e);
        }

        abort_unless($found, 404);

        return response()->json(['received' => $index]);
    }

    public function complete(Request $request, string $uploadId): JsonResponse
    {
        try {
            $result = $this->store->complete($request->user()->id, $uploadId, $request->input('sha1'));
        } catch (InvalidArgumentException $e) {
            return $this->invalid($e);
        }

        abort_if($result === null, 404);

        return response()->json($result);
    }

    protected function invalid(InvalidArgumentException $e): JsonResponse
    {
        return response()->json(['message' => $e->getMessage()], 422);
    }
}
