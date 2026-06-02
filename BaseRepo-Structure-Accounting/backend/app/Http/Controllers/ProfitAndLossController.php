<?php

namespace App\Http\Controllers;

use App\Repositories\All\ProfitAndLoss\ProfitAndLossInterface;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class ProfitAndLossController extends Controller
{
    private ProfitAndLossInterface $profitAndLossRepository;

    public function __construct(ProfitAndLossInterface $profitAndLossRepository)
    {
        $this->profitAndLossRepository = $profitAndLossRepository;
    }

    /**
     * Search profit and loss data
     */
    public function search(Request $request): JsonResponse
    {
        try {
            $filters = $request->only(['fromDate', 'toDate', 'compareTo', 'dimension']);
            $results = $this->profitAndLossRepository->search($filters);

            return response()->json($results);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Failed to load profit and loss data: '.$e->getMessage(),
            ], 500);
        }
    }
}
