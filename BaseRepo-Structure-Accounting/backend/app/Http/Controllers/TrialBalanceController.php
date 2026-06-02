<?php

namespace App\Http\Controllers;

use App\Repositories\All\TrialBalance\TrialBalanceInterface;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class TrialBalanceController extends Controller
{
    private TrialBalanceInterface $trialBalanceRepository;

    public function __construct(TrialBalanceInterface $trialBalanceRepository)
    {
        $this->trialBalanceRepository = $trialBalanceRepository;
    }

    /**
     * Search trial balance by filters
     */
    public function search(Request $request): JsonResponse
    {
        $filters = $request->only(['fromDate', 'toDate', 'dimension', 'noZeroValues', 'onlyBalance', 'groupTotalsOnly']);
        $results = $this->trialBalanceRepository->search($filters);

        return response()->json($results);
    }
}
