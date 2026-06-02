<?php

namespace App\Http\Controllers;

use App\Http\Requests\BankTransRequest;
use App\Repositories\All\BankTrans\BankTransInterface;
use App\Services\Accounting\PostingsService;

class BankTransController extends Controller
{
    protected BankTransInterface $repo;
    protected ?PostingsService $postings;

    public function __construct(BankTransInterface $repo, PostingsService $postings = null)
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
    public function store(BankTransRequest $request)
    {
        $record = $this->repo->create($request->validated());

        // GL + bank lines are posted via POST /api/banking/payment|deposit|transfer|journal (FA-style).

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
    public function update(BankTransRequest $request, string $id)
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
