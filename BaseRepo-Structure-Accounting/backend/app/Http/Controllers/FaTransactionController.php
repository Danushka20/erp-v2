<?php

namespace App\Http\Controllers;

use App\Services\FixedAssets\FaTransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FaTransactionController extends Controller
{
    public function __construct(
        private FaTransactionService $faTransactions
    ) {}

    public function purchase(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'supplier_id' => 'required|integer',
            'reference' => 'nullable|string|max:60',
            'supp_reference' => 'nullable|string|max:60',
            'trans_date' => 'nullable|date',
            'due_date' => 'nullable|date',
            'lines' => 'required|array|min:1',
            'lines.*.stock_id' => 'required|string',
            'lines.*.quantity' => 'required|numeric|min:0.0001',
            'lines.*.price' => 'required|numeric|min:0',
        ]);

        try {
            return response()->json($this->faTransactions->purchase(
                $request->only(['supplier_id', 'reference', 'supp_reference', 'trans_date', 'due_date']),
                $validated['lines']
            ));
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function sale(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'debtor_no' => 'required|integer',
            'branch_code' => 'nullable|integer',
            'reference' => 'nullable|string|max:60',
            'tran_date' => 'nullable|date',
            'due_date' => 'nullable|date',
            'dimension_id' => 'nullable|integer',
            'lines' => 'required|array|min:1',
            'lines.*.stock_id' => 'required|string',
            'lines.*.quantity' => 'required|numeric|min:0.0001',
            'lines.*.price' => 'required|numeric|min:0',
        ]);

        try {
            return response()->json($this->faTransactions->sale(
                $request->only(['debtor_no', 'branch_code', 'reference', 'tran_date', 'due_date', 'dimension_id']),
                $validated['lines']
            ));
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
