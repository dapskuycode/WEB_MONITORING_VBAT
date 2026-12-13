<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LmsMaterialCompletionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LmsMaterialCompletionController extends Controller
{
    public function content(Request $request, int $id, LmsMaterialCompletionService $service): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $service->content($request->user(), $id)])->header('Cache-Control', 'private, no-store');
    }

    public function complete(Request $request, int $id, LmsMaterialCompletionService $service): JsonResponse
    {
        $data = $request->validate(['step' => 'required|in:reached_end,confirm', 'source_hash' => 'required|string|max:64']);

        return response()->json(['success' => true, 'data' => $service->mark($request->user(), $id, $data['step'], $data['source_hash'])])->header('Cache-Control', 'private, no-store');
    }
}
