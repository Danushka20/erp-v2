<?php

namespace App\Http\Controllers;

use App\Http\Requests\FaDepreciationPreviewRequest;
use App\Http\Requests\FaDepreciationProcessRequest;
use App\Services\FixedAssets\FaDepreciationService;
use Illuminate\Http\JsonResponse;

class FaDepreciationController extends Controller
{
    public function __construct(private FaDepreciationService $service)
    {
    }

    public function preview(FaDepreciationPreviewRequest $request): JsonResponse
    {
        $data = $this->service->preview($request->validated('period_date'));

        return response()->json($data);
    }

    public function process(FaDepreciationProcessRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $result = $this->service->process(
            $validated['period_date'],
            $validated['reference'] ?? null,
            $validated['stock_ids'] ?? null
        );

        $status = empty($result['batch']) ? 422 : 201;

        return response()->json($result, $status);
    }

    public function batches(): JsonResponse
    {
        $batches = \App\Models\FaDepreciationBatch::query()
            ->orderByDesc('period_date')
            ->limit(50)
            ->get();

        return response()->json($batches);
    }
}
