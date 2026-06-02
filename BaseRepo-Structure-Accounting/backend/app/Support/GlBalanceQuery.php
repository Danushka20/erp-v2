<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * FrontAccounting-aligned GL balance helpers (chart_master.account_code + gl_trans.account).
 */
class GlBalanceQuery
{
    public static function glDateColumn(): string
    {
        if (! Schema::hasTable('gl_trans')) {
            return 'tran_date';
        }
        if (Schema::hasColumn('gl_trans', 'tran_date')) {
            return 'tran_date';
        }

        return 'date';
    }

    public static function debitSumExpr(string $alias = 'gt'): string
    {
        $a = $alias;
        if (Schema::hasColumn('gl_trans', 'debit') && Schema::hasColumn('gl_trans', 'credit')) {
            if (Schema::hasColumn('gl_trans', 'amount')) {
                return "COALESCE(SUM(CASE WHEN {$a}.debit > 0 THEN {$a}.debit WHEN {$a}.amount > 0 THEN {$a}.amount ELSE 0 END), 0)";
            }

            return "COALESCE(SUM({$a}.debit), 0)";
        }
        if (Schema::hasColumn('gl_trans', 'amount')) {
            return "COALESCE(SUM(CASE WHEN {$a}.amount > 0 THEN {$a}.amount ELSE 0 END), 0)";
        }

        return '0';
    }

    public static function creditSumExpr(string $alias = 'gt'): string
    {
        $a = $alias;
        if (Schema::hasColumn('gl_trans', 'debit') && Schema::hasColumn('gl_trans', 'credit')) {
            if (Schema::hasColumn('gl_trans', 'amount')) {
                return "COALESCE(SUM(CASE WHEN {$a}.credit > 0 THEN {$a}.credit WHEN {$a}.amount < 0 THEN ABS({$a}.amount) ELSE 0 END), 0)";
            }

            return "COALESCE(SUM({$a}.credit), 0)";
        }
        if (Schema::hasColumn('gl_trans', 'amount')) {
            return "COALESCE(SUM(CASE WHEN {$a}.amount < 0 THEN ABS({$a}.amount) ELSE 0 END), 0)";
        }

        return '0';
    }

    public static function signedSumExpr(string $alias = 'gt'): string
    {
        $a = $alias;
        if (Schema::hasColumn('gl_trans', 'debit') && Schema::hasColumn('gl_trans', 'credit')) {
            return "COALESCE(SUM({$a}.debit - {$a}.credit), 0)";
        }
        if (Schema::hasColumn('gl_trans', 'amount')) {
            return "COALESCE(SUM({$a}.amount), 0)";
        }

        return '0';
    }

    public static function joinGlToChart(Builder $query, string $chartAlias = 'cm', string $glAlias = 'gt'): Builder
    {
        return $query->leftJoin('gl_trans as '.$glAlias, $chartAlias.'.account_code', '=', $glAlias.'.account');
    }

    public static function applyGlDateBefore(Builder $query, string $beforeDate, string $glAlias = 'gt'): Builder
    {
        $col = $glAlias.'.'.self::glDateColumn();

        return $query->where(function ($q) use ($col, $beforeDate) {
            $q->where($col, '<', $beforeDate)->orWhereNull($col);
        });
    }

    public static function applyGlDateRange(Builder $query, ?string $from, ?string $to, string $glAlias = 'gt'): Builder
    {
        $col = $glAlias.'.'.self::glDateColumn();
        if ($from) {
            $query->where($col, '>=', $from);
        }
        if ($to) {
            $query->where($col, '<=', $to);
        }

        return $query;
    }

    public static function applyGlDateOnOrBefore(Builder $query, ?string $asAt, string $glAlias = 'gt'): Builder
    {
        if (! $asAt) {
            return $query;
        }
        $col = $glAlias.'.'.self::glDateColumn();

        return $query->where(function ($q) use ($col, $asAt) {
            $q->where($col, '<=', $asAt)->orWhereNull($col);
        });
    }

    public static function applyDimension(Builder $query, $dimension, string $glAlias = 'gt'): Builder
    {
        if ($dimension === null || $dimension === '' || ! Schema::hasTable('gl_trans')) {
            return $query;
        }

        $col = Schema::hasColumn('gl_trans', 'dimension_id')
            ? $glAlias.'.dimension_id'
            : (Schema::hasColumn('gl_trans', 'dimension') ? $glAlias.'.dimension' : null);

        if ($col === null) {
            return $query;
        }

        return $query->where($col, $dimension);
    }
}
