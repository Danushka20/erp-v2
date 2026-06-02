<?php

namespace App\Http\Controllers;

use App\Repositories\All\GlTrans\GlTransInterface;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class GlTransController extends Controller
{
    private GlTransInterface $glTransRepository;

    public function __construct(GlTransInterface $glTransRepository)
    {
        $this->glTransRepository = $glTransRepository;
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return response()->json([]);
    }

    /**
     * Search GL transactions with filters
     */
    public function search(Request $request): JsonResponse
    {
        $filters = $request->only(['selectedAccount', 'fromDate', 'toDate', 'dimension', 'memo', 'amountMin', 'amountMax']);
        $results = $this->glTransRepository->search($filters);

        return response()->json($results);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
