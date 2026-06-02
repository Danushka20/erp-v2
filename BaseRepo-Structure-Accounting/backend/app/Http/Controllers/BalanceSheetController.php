<?php

namespace App\Http\Controllers;

use App\Repositories\All\BalanceSheet\BalanceSheetInterface;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class BalanceSheetController extends Controller
{
    private BalanceSheetInterface $balanceSheetRepository;

    public function __construct(BalanceSheetInterface $balanceSheetRepository)
    {
        $this->balanceSheetRepository = $balanceSheetRepository;
    }

    /**
     * Search balance sheet data
     */
    public function search(Request $request): JsonResponse
    {
        try {
            $filters = $request->only(['asAtDate', 'dimension']);
            $results = $this->balanceSheetRepository->search($filters);

            return response()->json($results);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Failed to load balance sheet data: '.$e->getMessage(),
            ], 500);
        }
    }
}
