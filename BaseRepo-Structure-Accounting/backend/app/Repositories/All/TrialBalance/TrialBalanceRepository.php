<?php

namespace App\Repositories\All\TrialBalance;

use App\Models\ChartMaster;
use App\Repositories\Base\BaseRepository;
use App\Support\GlBalanceQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TrialBalanceRepository extends BaseRepository implements TrialBalanceInterface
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
        $noZeroValues = $filters['noZeroValues'] ?? false;
        $onlyBalance = $filters['onlyBalance'] ?? false;

        $debitExpr = GlBalanceQuery::debitSumExpr('gt');
        $creditExpr = GlBalanceQuery::creditSumExpr('gt');

        $dimension = $filters['dimension'] ?? null;

        $bfSub = DB::table('chart_master as cm')
            ->leftJoin('gl_trans as gt', 'cm.account_code', '=', 'gt.account');
        if ($fromDate) {
            GlBalanceQuery::applyGlDateBefore($bfSub, $fromDate);
        }
        GlBalanceQuery::applyDimension($bfSub, $dimension);
        $bfSub = $bfSub
            ->groupBy('cm.account_code')
            ->selectRaw("cm.account_code, {$debitExpr} as bf_debit, {$creditExpr} as bf_credit");

        $periodSub = DB::table('chart_master as cm')
            ->leftJoin('gl_trans as gt', 'cm.account_code', '=', 'gt.account');
        GlBalanceQuery::applyGlDateRange($periodSub, $fromDate ?: null, $toDate ?: null);
        GlBalanceQuery::applyDimension($periodSub, $dimension);
        $periodSub = $periodSub
            ->groupBy('cm.account_code')
            ->selectRaw("cm.account_code, {$debitExpr} as period_debit, {$creditExpr} as period_credit");

        $query = DB::table('chart_master as cm')
            ->leftJoinSub($bfSub, 'bf', 'cm.account_code', '=', 'bf.account_code')
            ->leftJoinSub($periodSub, 'period', 'cm.account_code', '=', 'period.account_code')
            ->select(
                'cm.account_code as account',
                'cm.account_name as accountName',
                'cm.account_type as accountType',
                DB::raw('COALESCE(bf.bf_debit, 0) as broughtForwardDebit'),
                DB::raw('COALESCE(bf.bf_credit, 0) as broughtForwardCredit'),
                DB::raw('COALESCE(period.period_debit, 0) as thisPeriodDebit'),
                DB::raw('COALESCE(period.period_credit, 0) as thisPeriodCredit'),
                DB::raw('COALESCE(bf.bf_debit, 0) + COALESCE(period.period_debit, 0) as balanceDebit'),
                DB::raw('COALESCE(bf.bf_credit, 0) + COALESCE(period.period_credit, 0) as balanceCredit')
            );

        // HAVING must use SELECT aliases; MySQL rejects bf.bf_debit from joined subqueries here.
        if ($noZeroValues) {
            $query->havingRaw(
                '(broughtForwardDebit + thisPeriodDebit + broughtForwardCredit + thisPeriodCredit) > 0.001'
            );
        }

        if ($onlyBalance) {
            $query->havingRaw(
                'ABS((broughtForwardDebit + thisPeriodDebit) - (broughtForwardCredit + thisPeriodCredit)) > 0.001'
            );
        }

        return $query->orderBy('cm.account_code')->get();
    }
}
