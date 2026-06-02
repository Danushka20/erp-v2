<?php

namespace App\Repositories\All\BalanceSheet;

use App\Models\ChartMaster;
use App\Repositories\Base\BaseRepository;
use App\Support\GlBalanceQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BalanceSheetRepository extends BaseRepository implements BalanceSheetInterface
{
    public function __construct(ChartMaster $model)
    {
        parent::__construct($model);
    }

    public function search(array $filters)
    {
        if (! Schema::hasTable('gl_trans') || ! Schema::hasColumn('gl_trans', 'account')) {
            return collect();
        }

        $asAtDate = $filters['asAtDate'] ?? '';
        $signed = GlBalanceQuery::signedSumExpr('gt');

        $balanceSub = DB::table('chart_master as cm')
            ->leftJoin('gl_trans as gt', 'cm.account_code', '=', 'gt.account');
        GlBalanceQuery::applyGlDateOnOrBefore($balanceSub, $asAtDate ?: null);
        GlBalanceQuery::applyDimension($balanceSub, $filters['dimension'] ?? null);
        $balanceSub = $balanceSub
            ->groupBy('cm.account_code')
            ->selectRaw("cm.account_code, {$signed} as signed_balance");

        $query = DB::table('chart_master as cm')
            ->leftJoin('chart_types', 'cm.account_type', '=', 'chart_types.id')
            ->leftJoin('chart_class', 'chart_types.class_id', '=', 'chart_class.cid')
            ->leftJoinSub($balanceSub, 'balance', 'cm.account_code', '=', 'balance.account_code')
            ->select(
                'cm.account_code as code',
                'cm.account_name as description',
                'cm.account_type',
                'chart_class.class_name as class',
                'chart_types.name as type',
                DB::raw('COALESCE(balance.signed_balance, 0) as amount')
            )
            ->whereIn('cm.account_type', ['1', '2', '3', '4', '5', '6', '7'])
            ->whereRaw('ABS(COALESCE(balance.signed_balance, 0)) > 0.001');

        return $query->orderBy('cm.account_type')->orderBy('cm.account_code')->get();
    }
}
