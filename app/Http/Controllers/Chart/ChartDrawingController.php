<?php

namespace App\Http\Controllers\Chart;

use App\Http\Controllers\Controller;
use App\Services\Chart\DrawingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChartDrawingController extends Controller
{
    public function index(Request $request, DrawingService $service): JsonResponse
    {
        $data = $request->validate([
            'instrument' => ['required', 'string', 'max:40'],
        ]);

        return response()->json([
            'drawings' => $service->list($request->user(), $data['instrument']),
        ]);
    }

    public function store(Request $request, DrawingService $service): JsonResponse
    {
        $drawing = $service->create(
            $request->user(),
            $request->only(['instrument_key', 'tool', 'points', 'settings', 'timeframe', 'source', 'group_id', 'label']),
        );

        return response()->json(['drawing' => $drawing], 201);
    }

    public function batchStore(Request $request, DrawingService $service): JsonResponse
    {
        $drawings = $service->createBatch(
            $request->user(),
            $request->only(['instrument_key', 'drawings', 'source', 'group_id', 'label']),
        );

        return response()->json(['drawings' => $drawings], 201);
    }

    public function batchDestroy(Request $request, DrawingService $service): JsonResponse
    {
        $deleted = $service->deleteBatch($request->user(), $request->only(['ids']));

        return response()->json(['deleted' => $deleted]);
    }

    public function update(Request $request, int $drawing, DrawingService $service): JsonResponse
    {
        $payload = $service->update(
            $request->user(),
            $drawing,
            $request->only(['points', 'settings', 'timeframe', 'source', 'group_id', 'label']),
        );

        return response()->json(['drawing' => $payload]);
    }

    public function destroy(Request $request, int $drawing, DrawingService $service): JsonResponse
    {
        $service->delete($request->user(), $drawing);

        return response()->json(['deleted' => true]);
    }
}
