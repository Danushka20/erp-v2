<?php

namespace App\Repositories\All\FixedAssetsInquiry;

use App\Models\StockMaster;
use App\Repositories\Base\BaseRepository;
use App\Services\FixedAssets\FaDepreciationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FixedAssetsInquiryRepository extends BaseRepository implements FixedAssetsInquiryInterface
{
    public function __construct(StockMaster $model)
    {
        parent::__construct($model);
    }

    public function search(array $filters): Collection
    {
        if (! Schema::hasTable('stock_master')) {
            return collect();
        }

        $showInactive = (bool) ($filters['showInactive'] ?? false);
        $faFlag = FaDepreciationService::FA_MB_FLAG;

        $depSub = Schema::hasTable('fa_depreciation_lines')
            ? DB::table('fa_depreciation_lines')
                ->select('stock_id', DB::raw('SUM(amount) as total_dep'))
                ->groupBy('stock_id')
            : null;

        $query = DB::table('stock_master as sm')
            ->leftJoin('stock_fa_class as fc', 'sm.fa_class_id', '=', 'fc.fa_class_id')
            ->leftJoin('item_units as iu', 'sm.units', '=', 'iu.id')
            ->where('sm.mb_flag', $faFlag);

        if ($depSub) {
            $query->leftJoinSub($depSub, 'dep', 'sm.stock_id', '=', 'dep.stock_id');
        }

        if (! $showInactive) {
            $query->where('sm.inactive', 0);
        }

        $initialExpr = Schema::hasColumn('stock_master', 'purchase_cost')
            ? 'COALESCE(sm.purchase_cost, sm.material_cost, 0)'
            : 'COALESCE(sm.material_cost, 0)';

        $depExpr = $depSub ? 'COALESCE(dep.total_dep, 0)' : '0';

        return $query
            ->select(
                'sm.stock_id as id',
                DB::raw('COALESCE(fc.description, sm.fa_class_id, "") as class'),
                DB::raw('COALESCE(iu.abbr, iu.name, "") as uom'),
                'sm.description',
                DB::raw('COALESCE(fc.depreciation_rate, sm.depreciation_rate, 0) as rate'),
                DB::raw("CASE sm.depreciation_method WHEN 'S' THEN 'Straight Line' WHEN 'D' THEN 'Declining Balance' ELSE COALESCE(sm.depreciation_method, '') END as method"),
                DB::raw('CASE WHEN sm.inactive = 1 THEN "Inactive" ELSE "Active" END as status'),
                DB::raw('COALESCE(sm.depreciation_start, sm.depreciation_date) as purchased'),
                DB::raw("{$initialExpr} as initial"),
                DB::raw("{$depExpr} as depreciations"),
                DB::raw("GREATEST({$initialExpr} - {$depExpr}, 0) as current"),
                DB::raw("'-' as liquidation")
            )
            ->orderBy('sm.stock_id')
            ->get();
    }

    public function searchMovements(array $filters): Collection
    {
        if (! Schema::hasTable('stock_moves') || ! Schema::hasTable('stock_master')) {
            return collect();
        }

        $faFlag = FaDepreciationService::FA_MB_FLAG;
        $stockId = $filters['stockId'] ?? $filters['stock_id'] ?? '';
        $location = $filters['location'] ?? '';
        $fromDate = $filters['fromDate'] ?? '';
        $toDate = $filters['toDate'] ?? '';

        $query = DB::table('stock_moves as smv')
            ->join('stock_master as sm', 'smv.stock_id', '=', 'sm.stock_id')
            ->leftJoin('trans_types as tt', 'smv.type', '=', 'tt.trans_type')
            ->where('sm.mb_flag', $faFlag)
            ->select(
                'smv.id',
                DB::raw('COALESCE(tt.description, CAST(smv.type AS CHAR)) as type'),
                'smv.trans_no as number',
                'smv.reference',
                'smv.tran_date as date',
                'smv.loc_code',
                'smv.qty',
                'smv.stock_id',
                DB::raw('COALESCE(smv.memo, "") as detail')
            )
            ->orderBy('smv.tran_date')
            ->orderBy('smv.id');

        if ($stockId !== '') {
            $query->where('smv.stock_id', $stockId);
        }
        if ($location !== '') {
            $query->where('smv.loc_code', $location);
        }
        if ($fromDate) {
            $query->where('smv.tran_date', '>=', $fromDate);
        }
        if ($toDate) {
            $query->where('smv.tran_date', '<=', $toDate);
        }

        $rows = $query->get();
        $running = 0;

        return $rows->map(function ($row) use (&$running) {
            $qty = (float) $row->qty;
            $running += $qty;

            return [
                'id' => $row->id,
                'type' => $row->type,
                'number' => $row->number,
                'reference' => $row->reference,
                'date' => $row->date,
                'loc_code' => $row->loc_code,
                'detail' => $row->detail,
                'quantityIn' => $qty > 0 ? round($qty, 2) : 0,
                'quantityOut' => $qty < 0 ? round(abs($qty), 2) : 0,
                'quantityOnHand' => round($running, 2),
                'stock_id' => $row->stock_id,
            ];
        });
    }
}
