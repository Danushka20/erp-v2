<?php

namespace App\Repositories\All\ProfitAndLoss;

use App\Models\ChartMaster;
use App\Repositories\Base\BaseRepository;
use App\Support\GlBalanceQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ProfitAndLossRepository extends BaseRepository implements ProfitAndLossInterface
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

        $fromDate = $filters['fromDate'] ?? '';
        $toDate = $filters['toDate'] ?? '';
        $compareTo = $filters['compareTo'] ?? 'Accumulated';

        if ($fromDate === '' || $toDate === '') {
            return collect();
        }

        $signed = GlBalanceQuery::signedSumExpr('gt');

        $periodSub = DB::table('chart_master as cm')
            ->leftJoin('gl_trans as gt', 'cm.account_code', '=', 'gt.account');
        GlBalanceQuery::applyGlDateRange($periodSub, $fromDate ?: null, $toDate ?: null);
        GlBalanceQuery::applyDimension($periodSub, $filters['dimension'] ?? null);
        $periodSub = $periodSub
            ->groupBy('cm.account_code')
            ->selectRaw("cm.account_code, {$signed} as period_amount");

        $compareSub = $this->buildComparisonSubquery($compareTo, $fromDate, $toDate, $filters['dimension'] ?? null);

        $query = DB::table('chart_master as cm')
            ->leftJoin('chart_types', 'cm.account_type', '=', 'chart_types.id')
            ->leftJoinSub($periodSub, 'period', 'cm.account_code', '=', 'period.account_code')
            ->leftJoinSub($compareSub, 'compare', 'cm.account_code', '=', 'compare.account_code')
            ->select(
                'cm.account_code',
                'cm.account_name as groupAccountName',
                'cm.account_type',
                'chart_types.name as type',
                DB::raw('COALESCE(period.period_amount, 0) as period'),
                DB::raw('COALESCE(compare.compare_amount, 0) as compareValue'),
                DB::raw('CASE
                    WHEN ABS(COALESCE(compare.compare_amount, 0)) < 0.001 THEN "0.00%"
                    ELSE CONCAT(ROUND((COALESCE(period.period_amount, 0) / compare.compare_amount) * 100, 2), "%")
                END as achievePercent')
            )
            ->whereIn('cm.account_type', ['8', '9', '10', '11', '12'])
            ->havingRaw('ABS(period) + ABS(compareValue) > 0.001');

        return $query->orderBy('cm.account_type')->orderBy('cm.account_code')->get();
    }

    private function buildComparisonSubquery(string $compareTo, string $fromDate, string $toDate, ?string $dimension = null)
    {
        $signed = GlBalanceQuery::signedSumExpr('gt');

        if ($compareTo === 'Period Y-1') {
            $fromDateYear = $fromDate ? date('Y-m-d', strtotime($fromDate.' -1 year')) : '';
            $toDateYear = $toDate ? date('Y-m-d', strtotime($toDate.' -1 year')) : '';

            $q = DB::table('chart_master as cm')
                ->leftJoin('gl_trans as gt', 'cm.account_code', '=', 'gt.account');
            GlBalanceQuery::applyGlDateRange($q, $fromDateYear ?: null, $toDateYear ?: null);
            GlBalanceQuery::applyDimension($q, $dimension);

            return $q->groupBy('cm.account_code')->selectRaw("cm.account_code, {$signed} as compare_amount");
        }

        if ($compareTo === 'Accumulated') {
            $q = DB::table('chart_master as cm')
                ->leftJoin('gl_trans as gt', 'cm.account_code', '=', 'gt.account');
            GlBalanceQuery::applyGlDateOnOrBefore($q, $toDate ?: null);
            GlBalanceQuery::applyDimension($q, $dimension);

            return $q->groupBy('cm.account_code')->selectRaw("cm.account_code, {$signed} as compare_amount");
        }

        return DB::table('chart_master')->selectRaw('account_code, 0 as compare_amount')->groupBy('account_code');
    }
}
