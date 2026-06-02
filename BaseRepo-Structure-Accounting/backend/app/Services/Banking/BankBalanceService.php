<?php

namespace App\Services\Banking;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FrontAccounting-style bank book balance.
 *
 * book = ending_reconcile_balance + SUM(bank_trans after last_reconciled_date)
 * If never reconciled: SUM(all bank_trans), or ending_reconcile_balance if no movements.
 */
class BankBalanceService
{
    public function getBalance(int $bankAccountId, ?string $asAtDate = null): float
    {
        if (! Schema::hasTable('bank_accounts')) {
            return 0;
        }

        $account = DB::table('bank_accounts')->where('id', $bankAccountId)->first();
        if (! $account) {
            return 0;
        }

        $base = (float) ($account->ending_reconcile_balance ?? 0);
        $lastReconciled = $this->reconcileDateString($account->last_reconciled_date);

        if (! Schema::hasTable('bank_trans')) {
            return round($base, 2);
        }

        $movementsQuery = DB::table('bank_trans')->where('bank_act', $bankAccountId);
        if ($lastReconciled) {
            $movementsQuery->where('trans_date', '>', $lastReconciled);
        }
        if ($asAtDate) {
            $movementsQuery->where('trans_date', '<=', $asAtDate);
        }
        $movements = (float) $movementsQuery->sum('amount');

        if ($lastReconciled) {
            return round($base + $movements, 2);
        }

        $allQuery = DB::table('bank_trans')->where('bank_act', $bankAccountId);
        if ($asAtDate) {
            $allQuery->where('trans_date', '<=', $asAtDate);
        }
        $allMovements = (float) $allQuery->sum('amount');

        if ($this->hasAnyTransactions($bankAccountId, $asAtDate)) {
            return round($allMovements, 2);
        }

        return round($base, 2);
    }

    public function getBalanceBeforeDate(int $bankAccountId, string $beforeDate): float
    {
        if (! Schema::hasTable('bank_accounts')) {
            return 0;
        }

        $account = DB::table('bank_accounts')->where('id', $bankAccountId)->first();
        if (! $account) {
            return 0;
        }

        $base = (float) ($account->ending_reconcile_balance ?? 0);
        $lastReconciled = $this->reconcileDateString($account->last_reconciled_date);

        if (! Schema::hasTable('bank_trans')) {
            return round($base, 2);
        }

        $movementsQuery = DB::table('bank_trans')
            ->where('bank_act', $bankAccountId)
            ->where('trans_date', '<', $beforeDate);

        if ($lastReconciled) {
            $movementsQuery->where('trans_date', '>', $lastReconciled);
            $movements = (float) $movementsQuery->sum('amount');

            return round($base + $movements, 2);
        }

        $movements = (float) $movementsQuery->sum('amount');
        if ($this->hasTransactionsBefore($bankAccountId, $beforeDate)) {
            return round($movements, 2);
        }

        return round($base, 2);
    }

    public function getTotalBalance(?string $asAtDate = null): float
    {
        if (! Schema::hasTable('bank_accounts')) {
            return 0;
        }

        $total = 0;
        foreach (DB::table('bank_accounts')->where('inactive', 0)->pluck('id') as $id) {
            $total += $this->getBalance((int) $id, $asAtDate);
        }

        return round($total, 2);
    }

    public function getAllBalances(?string $asAtDate = null): array
    {
        if (! Schema::hasTable('bank_accounts')) {
            return [];
        }

        return DB::table('bank_accounts')
            ->where('inactive', 0)
            ->orderBy('bank_account_name')
            ->get()
            ->map(function ($account) use ($asAtDate) {
                $id = (int) $account->id;

                return [
                    'id' => $id,
                    'bank_account_name' => $account->bank_account_name,
                    'bank_name' => $account->bank_name,
                    'bank_account_number' => $account->bank_account_number,
                    'account_gl_code' => $account->account_gl_code,
                    'bank_curr_code' => $account->bank_curr_code,
                    'book_balance' => $this->getBalance($id, $asAtDate),
                    'ending_reconcile_balance' => (float) ($account->ending_reconcile_balance ?? 0),
                    'last_reconciled_date' => $account->last_reconciled_date,
                ];
            })
            ->all();
    }

    public function getGlBalance(string $accountGlCode, ?string $asAtDate = null): ?float
    {
        if (! Schema::hasTable('gl_trans') || ! Schema::hasColumn('gl_trans', 'account')) {
            return null;
        }

        $query = DB::table('gl_trans')->where('account', $accountGlCode);
        $dateCol = \App\Support\GlBalanceQuery::glDateColumn();
        if ($asAtDate) {
            $query->where($dateCol, '<=', $asAtDate);
        }

        if (Schema::hasColumn('gl_trans', 'debit') && Schema::hasColumn('gl_trans', 'credit')) {
            $row = $query->selectRaw('COALESCE(SUM(debit),0) - COALESCE(SUM(credit),0) as balance')->first();

            return $row ? round((float) $row->balance, 2) : 0;
        }

        if (Schema::hasColumn('gl_trans', 'amount')) {
            return round((float) $query->sum('amount'), 2);
        }

        return null;
    }

    private function reconcileDateString(mixed $value): ?string
    {
        if (! $value) {
            return null;
        }

        return Carbon::parse($value)->format('Y-m-d');
    }

    private function hasAnyTransactions(int $bankAccountId, ?string $asAtDate): bool
    {
        $q = DB::table('bank_trans')->where('bank_act', $bankAccountId);
        if ($asAtDate) {
            $q->where('trans_date', '<=', $asAtDate);
        }

        return $q->exists();
    }

    private function hasTransactionsBefore(int $bankAccountId, string $beforeDate): bool
    {
        return DB::table('bank_trans')
            ->where('bank_act', $bankAccountId)
            ->where('trans_date', '<', $beforeDate)
            ->exists();
    }
}
