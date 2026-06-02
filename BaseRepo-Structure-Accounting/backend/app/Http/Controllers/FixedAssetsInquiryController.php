<?php

namespace App\Http\Controllers;

use App\Repositories\All\FixedAssetsInquiry\FixedAssetsInquiryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FixedAssetsInquiryController extends Controller
{
    public function __construct(private FixedAssetsInquiryInterface $repository)
    {
    }

    public function search(Request $request): JsonResponse
    {
        $filters = $request->only(['showInactive']);

        return response()->json($this->repository->search($filters));
    }

    public function movements(Request $request): JsonResponse
    {
        $filters = $request->only(['stockId', 'stock_id', 'location', 'fromDate', 'toDate']);

        return response()->json($this->repository->searchMovements($filters));
    }
}
