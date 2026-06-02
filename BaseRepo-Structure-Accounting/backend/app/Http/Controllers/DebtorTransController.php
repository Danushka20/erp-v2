<?php

namespace App\Http\Controllers;

use App\Http\Requests\DebtorTransRequest;
use App\Repositories\All\DebtorTrans\DebtorTransInterface;
use App\Services\Accounting\PostingsService;

class DebtorTransController extends Controller
{
    protected DebtorTransInterface $repo;
    protected ?PostingsService $postings;

    public function __construct(DebtorTransInterface $repo, PostingsService $postings = null)
    {
        $this->repo = $repo;
        $this->postings = $postings;
    }
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return response()->json($this->repo->all());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(DebtorTransRequest $request)
    {
        $record = $this->repo->create($request->validated());

        // Optional: create basic GL lines for the invoice using the PostingsService.
        // This is safe to enable; PostingsService reads sys_prefs to map control accounts.
        try {
            if ($this->postings) {
                // choose invoice vs credit note based on sign/intent
                $amount = $record->ov_amount ?? 0;
                if ($amount >= 0) {
                    $this->postings->postDebtorInvoice($record);
                } else {
                    $this->postings->postDebtorCreditNote($record);
                }
            }
        } catch (\Throwable $e) {
            // Do not break the API if posting fails; log and continue.
            logger()->error('PostingsService error: ' . $e->getMessage());
        }

        return response()->json($record);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $record = $this->repo->find($id);
        return response()->json($record);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(DebtorTransRequest $request, string $id)
    {
        $this->repo->update($id, $request->validated());
        return response()->json(['message' => 'Updated successfully']);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $this->repo->delete($id);
        return response()->json(['message' => 'Deleted successfully']);
    }
}
