<?php

namespace App\Http\Controllers;

use App\Services\Banking\BankingTransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BankingTransactionController extends Controller
{
    public function __construct(private BankingTransactionService $service)
    {
    }

    public function payment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bank_account_id' => 'required|integer',
            'trans_date' => 'required|date',
            'reference' => 'nullable|string|max:60',
            'memo' => 'nullable|string',
            'lines' => 'required|array|min:1',
            'lines.*.account_code' => 'nullable|string',
            'lines.*.amount' => 'required|numeric|min:0.01',
        ]);

        return response()->json($this->service->postPayment($validated), 201);
    }

    public function deposit(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bank_account_id' => 'required|integer',
            'trans_date' => 'required|date',
            'reference' => 'nullable|string|max:60',
            'memo' => 'nullable|string',
            'lines' => 'required|array|min:1',
            'lines.*.account_code' => 'nullable|string',
            'lines.*.amount' => 'required|numeric|min:0.01',
        ]);

        return response()->json($this->service->postDeposit($validated), 201);
    }

    public function transfer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from_account_id' => 'required|integer',
            'to_account_id' => 'required|integer',
            'amount' => 'required|numeric|min:0.01',
            'trans_date' => 'required|date',
            'reference' => 'nullable|string|max:60',
            'bank_charge' => 'nullable|numeric|min:0',
            'memo' => 'nullable|string',
        ]);

        return response()->json($this->service->postTransfer($validated), 201);
    }

    public function journal(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tran_date' => 'required|date',
            'reference' => 'nullable|string|max:60',
            'currency' => 'nullable|string|max:10',
            'source_ref' => 'nullable|string|max:60',
            'event_date' => 'nullable|date',
            'doc_date' => 'nullable|date',
            'lines' => 'required|array|min:2',
            'lines.*.account_code' => 'nullable|string',
            'lines.*.debit' => 'nullable|numeric|min:0',
            'lines.*.credit' => 'nullable|numeric|min:0',
        ]);

        return response()->json($this->service->postJournal($validated), 201);
    }

    public function unreconciled(int $bankAccountId): JsonResponse
    {
        return response()->json($this->service->getUnreconciled($bankAccountId));
    }

    public function reconcile(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bank_account_id' => 'required|integer',
            'reconcile_date' => 'required|date',
            'ending_balance' => 'required|numeric',
            'transaction_ids' => 'nullable|array',
            'transaction_ids.*' => 'integer',
        ]);

        return response()->json($this->service->postReconcile($validated));
    }
}
