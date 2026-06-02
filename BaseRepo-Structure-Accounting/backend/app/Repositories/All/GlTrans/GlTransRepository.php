<?php

namespace App\Repositories\All\GlTrans;

use App\Models\GlTrans;
use App\Repositories\Base\BaseRepository;
use App\Support\GlBalanceQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class GlTransRepository extends BaseRepository implements GlTransInterface
{
    public function __construct(GlTrans $model)
    {
        parent::__construct($model);
    }

    /**
     * FrontAccounting-style GL inquiry from gl_trans + chart_master + trans_types.
     */
    public function search(array $filters)
    {
        if (! Schema::hasTable('gl_trans')) {
            return collect();
        }

        $dateCol = 'gl.'.GlBalanceQuery::glDateColumn();
        $hasDebitCredit = Schema::hasColumn('gl_trans', 'debit') && Schema::hasColumn('gl_trans', 'credit');
        $hasAmount = Schema::hasColumn('gl_trans', 'amount');

        $debitExpr = $hasDebitCredit
            ? 'COALESCE(gl.debit, 0)'
            : ($hasAmount ? 'CASE WHEN gl.amount > 0 THEN gl.amount ELSE 0 END' : '0');
        $creditExpr = $hasDebitCredit
            ? 'COALESCE(gl.credit, 0)'
            : ($hasAmount ? 'CASE WHEN gl.amount < 0 THEN ABS(gl.amount) ELSE 0 END' : '0');

        $query = DB::table('gl_trans as gl')
            ->leftJoin('chart_master as cm', 'gl.account', '=', 'cm.account_code')
            ->leftJoin('trans_types as tt', function ($join) {
                $join->on(DB::raw('CAST(gl.type AS UNSIGNED)'), '=', 'tt.trans_type');
            })
            ->select(
                'gl.id',
                'gl.type_no as number',
                DB::raw('COALESCE(tt.description, CAST(gl.type AS CHAR)) as type'),
                'gl.reference',
                DB::raw("{$dateCol} as date"),
                DB::raw("CONCAT(COALESCE(cm.account_code, gl.account, ''), ' - ', COALESCE(cm.account_name, '')) as account"),
                DB::raw('COALESCE(gl.dimension, "") as dimension'),
                DB::raw("'' as personItem"),
                DB::raw("{$debitExpr} as debit"),
                DB::raw("{$creditExpr} as credit"),
                DB::raw('COALESCE(gl.memo, "") as memo')
            );

        $account = $filters['selectedAccount'] ?? $filters['account'] ?? '';
        if ($account !== '' && $account !== 'All') {
            $query->where('gl.account', $account);
        }

        $from = $filters['fromDate'] ?? $filters['startDate'] ?? '';
        $to = $filters['toDate'] ?? $filters['endDate'] ?? '';
        if ($from) {
            $query->where($dateCol, '>=', $from);
        }
        if ($to) {
            $query->where($dateCol, '<=', $to);
        }

        GlBalanceQuery::applyDimension($query, $filters['dimension'] ?? null, 'gl');

        $memo = $filters['memo'] ?? '';
        if ($memo !== '' && Schema::hasColumn('gl_trans', 'memo')) {
            $query->where('gl.memo', 'like', '%'.$memo.'%');
        }

        $amountMin = $filters['amountMin'] ?? '';
        $amountMax = $filters['amountMax'] ?? '';
        if ($amountMin !== '' || $amountMax !== '') {
            $lineAmount = $hasDebitCredit
                ? '(COALESCE(gl.debit,0) + COALESCE(gl.credit,0))'
                : ($hasAmount ? 'ABS(gl.amount)' : '0');
            if ($amountMin !== '') {
                $query->whereRaw("{$lineAmount} >= ?", [(float) $amountMin]);
            }
            if ($amountMax !== '') {
                $query->whereRaw("{$lineAmount} <= ?", [(float) $amountMax]);
            }
        }

        return $query->orderByDesc($dateCol)->orderByDesc('gl.id')->get();
    }
}
