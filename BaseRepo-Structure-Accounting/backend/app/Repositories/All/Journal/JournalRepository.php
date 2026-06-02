<?php

namespace App\Repositories\All\Journal;

use App\Models\Journal;
use App\Repositories\Base\BaseRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class JournalRepository extends BaseRepository implements JournalInterface
{
    public function __construct(Journal $model)
    {
        parent::__construct($model);
    }

    /**
     * Journal inquiry grouped by transaction (FrontAccounting-style) from gl_trans.
     */
    public function search(array $filters): Collection
    {
        if (! Schema::hasTable('gl_trans')) {
            return collect();
        }

        $fromDate = $filters['fromDate'] ?? '';
        $toDate = $filters['toDate'] ?? '';
        $reference = $filters['reference'] ?? '';
        $type = $filters['type'] ?? '';
        $memo = $filters['memo'] ?? '';
        $userId = $filters['userId'] ?? '';
        $isPosted = $filters['isPosted'] ?? null;

        $dateCol = Schema::hasColumn('gl_trans', 'tran_date') ? 'gl.tran_date' : 'gl.date';
        $amountExpr = Schema::hasColumn('gl_trans', 'amount')
            ? 'gl.amount'
            : '(COALESCE(gl.debit,0) - COALESCE(gl.credit,0))';

        $query = DB::table('gl_trans as gl')
            ->leftJoin('audit_trail as a', function ($join) {
                $join->on(DB::raw('CAST(gl.type AS UNSIGNED)'), '=', 'a.type')
                    ->on('gl.type_no', '=', 'a.trans_no');
            });

        if (Schema::hasTable('comments')) {
            $query->leftJoin('comments as com', function ($join) {
                $join->on(DB::raw('CAST(gl.type AS UNSIGNED)'), '=', 'com.type')
                    ->on('gl.type_no', '=', 'com.id');
            });
        }

        if (Schema::hasTable('user_managements')) {
            $query->leftJoin('user_managements as u', 'a.user', '=', 'u.id');
        }

        if (Schema::hasTable('debtor_trans')) {
            $query->leftJoin('debtor_trans as dt', function ($join) {
                $join->on('dt.trans_type', '=', DB::raw('CAST(gl.type AS UNSIGNED)'))
                    ->on('gl.type_no', '=', 'dt.trans_no');
            });
        }

        if (Schema::hasTable('supp_trans')) {
            $query->leftJoin('supp_trans as st', function ($join) {
                $join->on('st.trans_type', '=', DB::raw('CAST(gl.type AS UNSIGNED)'))
                    ->on('gl.type_no', '=', 'st.trans_no');
            });
        }

        if (Schema::hasTable('bank_trans')) {
            $query->leftJoin('bank_trans as bt', function ($join) {
                $join->on('bt.type', '=', DB::raw('CAST(gl.type AS UNSIGNED)'))
                    ->on('bt.trans_no', '=', 'gl.type_no');
            });
        }

        $memoSelect = Schema::hasTable('comments')
            ? 'COALESCE(MAX(com.memo_), MAX(gl.memo), "")'
            : 'COALESCE(MAX(gl.memo), "")';

        $userSelect = Schema::hasTable('user_managements')
            ? 'COALESCE(MAX(u.id), 0)'
            : '0';

        $query->select(
            DB::raw('COALESCE(MAX(a.gl_seq), 0) as gl_seq'),
            DB::raw("MAX({$dateCol}) as tran_date"),
            DB::raw('CAST(gl.type AS CHAR) as trans_type'),
            'gl.type_no as trans_no',
            DB::raw('COALESCE(MAX(gl.reference), MAX(dt.reference), MAX(st.reference), MAX(bt.ref), "") as reference'),
            DB::raw('COALESCE(MAX(st.supp_reference), "") as supp_reference'),
            DB::raw("SUM(CASE WHEN {$amountExpr} > 0 THEN {$amountExpr} ELSE 0 END) as amount"),
            DB::raw("{$memoSelect} as memo"),
            DB::raw("{$userSelect} as user_id")
        )
            ->whereRaw("ABS({$amountExpr}) > 0.00001");

        if ($fromDate) {
            $query->whereDate($dateCol, '>=', $fromDate);
        }
        if ($toDate) {
            $query->whereDate($dateCol, '<=', $toDate);
        }
        if ($reference !== '') {
            $query->where(function ($q) use ($reference) {
                $q->where('gl.reference', 'like', '%'.$reference.'%')
                    ->orWhere('dt.reference', 'like', '%'.$reference.'%')
                    ->orWhere('st.reference', 'like', '%'.$reference.'%')
                    ->orWhere('bt.ref', 'like', '%'.$reference.'%');
            });
        }
        if ($memo !== '' && Schema::hasTable('comments')) {
            $query->where('com.memo_', 'like', '%'.$memo.'%');
        }
        if ($type !== '') {
            $query->where('gl.type', $type);
        }
        if ($userId !== '' && Schema::hasTable('user_managements')) {
            $query->where('u.id', $userId);
        }

        // isPosted: false = unposted only; true = posted only; null = all
        if ($isPosted === false) {
            $query->where(function ($q) {
                $q->whereNull('a.gl_seq')->orWhere('a.gl_seq', '=', 0);
            });
        } elseif ($isPosted === true) {
            $query->where('a.gl_seq', '>', 0);
        }

        return $query
            ->groupBy('gl.type', 'gl.type_no')
            ->orderByDesc(DB::raw("MAX({$dateCol})"))
            ->orderByDesc('gl.type_no')
            ->get();
    }
}
