<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StockQuantityController extends Controller
{
    /** GET /api/inventory/qoh?stock_id=&loc_code= */
    public function show(Request $request): JsonResponse
    {
        $stockId = $request->query('stock_id');
        $locCode = $request->query('loc_code');

        if (! $stockId || ! Schema::hasTable('stock_moves')) {
            return response()->json(['stock_id' => $stockId, 'loc_code' => $locCode, 'qty' => 0]);
        }

        $query = DB::table('stock_moves')->where('stock_id', $stockId);
        if ($locCode) {
            $query->where('loc_code', $locCode);
        }

        $qty = (float) $query->sum('qty');

        return response()->json([
            'stock_id' => $stockId,
            'loc_code' => $locCode,
            'qty' => round($qty, 4),
        ]);
    }
}
