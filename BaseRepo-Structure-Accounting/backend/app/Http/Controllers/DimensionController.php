<?php

namespace App\Http\Controllers;

use App\Http\Requests\DimensionRequest;
use App\Repositories\All\Dimension\DimensionInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DimensionController extends Controller
{
    private DimensionInterface $dimensionRepository;

    public function __construct(DimensionInterface $dimensionRepository)
    {
        $this->dimensionRepository = $dimensionRepository;
    }

    public function index(): JsonResponse
    {
        return response()->json($this->dimensionRepository->all());
    }

    public function search(Request $request): JsonResponse
    {
        $filters = $request->only([
            'reference',
            'type',
            'fromDate',
            'toDate',
            'onlyOpen',
            'onlyOverdue',
            'outstandingOnly',
        ]);

        return response()->json($this->dimensionRepository->search($filters));
    }

    public function store(DimensionRequest $request): JsonResponse
    {
        $dimension = $this->dimensionRepository->create($request->validated());
        return response()->json($dimension, 201);
    }

    public function show(string $id): JsonResponse
    {
        $dimension = $this->dimensionRepository->find($id);
        if (!$dimension) {
            return response()->json(['message' => 'Dimension not found'], 404);
        }

        return response()->json($dimension);
    }

    public function update(DimensionRequest $request, string $id): JsonResponse
    {
        $updated = $this->dimensionRepository->update($id, $request->validated());
        if (!$updated) {
            return response()->json(['message' => 'Dimension not found'], 404);
        }

        return response()->json(['message' => 'Dimension updated successfully']);
    }

    public function destroy(string $id): JsonResponse
    {
        $deleted = $this->dimensionRepository->delete($id);
        if (!$deleted) {
            return response()->json(['message' => 'Dimension not found'], 404);
        }

        return response()->json(['message' => 'Dimension deleted successfully']);
    }
}
