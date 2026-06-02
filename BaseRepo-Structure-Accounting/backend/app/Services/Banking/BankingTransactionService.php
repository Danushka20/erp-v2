<?php

namespace App\Services\Banking;

use App\Support\GlTransHelper;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FrontAccounting-style banking: bank_trans + balanced gl_trans per transaction.
 */
class BankingTransactionService
{
    public const TYPE_JOURNAL = 0;

    public const TYPE_PAYMENT = 1;

    public const TYPE_DEPOSIT = 2;

    public const TYPE_TRANSFER = 4;

    public function postPayment(array $data): array
    {
        return $this->postBankWithLines(
            self::TYPE_PAYMENT,
            $data,
            creditBank: true
        );
    }

    public function postDeposit(array $data): array
    {
        return $this->postBankWithLines(
            self::TYPE_DEPOSIT,
            $data,
            creditBank: false
        );
    }

    public function postTransfer(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $fromId = (int) ($data['from_account_id'] ?? 0);
            $toId = (int) ($data['to_account_id'] ?? 0);
            $amount = abs((float) ($data['amount'] ?? 0));
            $charge = abs((float) ($data['bank_charge'] ?? 0));
            $date = $data['trans_date'] ?? now()->toDateString();
            $reference = $data['reference'] ?? ('TRF-'.time());
            $memo = $data['memo'] ?? '';

            if ($fromId <= 0 || $toId <= 0 || $amount <= 0) {
                throw new \InvalidArgumentException('From account, to account, and amount are required.');
            }

            $transNo = $this->nextTransNo(self::TYPE_TRANSFER);

            $out = $this->insertBankTrans([
                'bank_act' => $fromId,
                'trans_no' => $transNo,
                'type' => self::TYPE_TRANSFER,
                'ref' => $reference,
                'trans_date' => $date,
                'amount' => -$amount,
            ]);

            $in = $this->insertBankTrans([
                'bank_act' => $toId,
                'trans_no' => $transNo,
                'type' => self::TYPE_TRANSFER,
                'ref' => $reference,
                'trans_date' => $date,
                'amount' => $amount,
            ]);

            $fromGl = $this->bankGlCode($fromId);
            $toGl = $this->bankGlCode($toId);
            $chargeGl = $this->pref('bank_charge_act') ?? $fromGl;

            if ($fromGl && $toGl) {
                $this->postGlLine(self::TYPE_TRANSFER, $transNo, $reference, $date, $toGl, $amount, 0, $memo ?: 'Transfer in');
                $this->postGlLine(self::TYPE_TRANSFER, $transNo, $reference, $date, $fromGl, 0, $amount, $memo ?: 'Transfer out');
                if ($charge > 0 && $chargeGl) {
                    $this->postGlLine(self::TYPE_TRANSFER, $transNo, $reference, $date, $chargeGl, $charge, 0, 'Bank charge');
                    $this->postGlLine(self::TYPE_TRANSFER, $transNo, $reference, $date, $fromGl, 0, $charge, 'Bank charge');
                }
            }

            return [
                'trans_no' => $transNo,
                'trans_type' => self::TYPE_TRANSFER,
                'reference' => $reference,
                'bank_trans' => [$out, $in],
            ];
        });
    }

    public function postJournal(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $lines = $data['lines'] ?? [];
            $date = $data['tran_date'] ?? now()->toDateString();
            $reference = $data['reference'] ?? ('JV-'.time());
            $currency = $data['currency'] ?? 'USD';
            $transNo = $this->nextTransNo(self::TYPE_JOURNAL);

            $totalDebit = 0;
            $glLines = [];
            foreach ($lines as $line) {
                $account = trim((string) ($line['account_code'] ?? $line['accountCode'] ?? ''));
                $debit = (float) ($line['debit'] ?? 0);
                $credit = (float) ($line['credit'] ?? 0);
                if (! $account || ($debit <= 0 && $credit <= 0)) {
                    continue;
                }
                $totalDebit += $debit;
                $glLines[] = $this->glLinePayload(
                    self::TYPE_JOURNAL,
                    $transNo,
                    $reference,
                    $date,
                    $account,
                    $debit,
                    $credit,
                    $line['memo'] ?? 'Journal entry',
                    $line['dimension'] ?? null
                );
            }

            if (count($glLines) < 2) {
                throw new \InvalidArgumentException('At least two journal lines are required.');
            }

            $this->insertJournalHeader([
                'type' => self::TYPE_JOURNAL,
                'trans_no' => $transNo,
                'tran_date' => $date,
                'reference' => $reference,
                'source_ref' => $data['source_ref'] ?? null,
                'event_date' => $data['event_date'] ?? $date,
                'doc_date' => $data['doc_date'] ?? $date,
                'currency' => $currency,
                'amount' => $totalDebit,
                'rate' => (float) ($data['rate'] ?? 1),
            ]);

            GlTransHelper::insertLines($glLines);

            return [
                'trans_no' => $transNo,
                'trans_type' => self::TYPE_JOURNAL,
                'reference' => $reference,
                'gl_lines' => count($glLines),
            ];
        });
    }

    public function getUnreconciled(int $bankAccountId): array
    {
        if (! Schema::hasTable('bank_trans')) {
            return ['transactions' => [], 'book_balance' => 0];
        }

        $balanceService = app(BankBalanceService::class);

        $rows = DB::table('bank_trans as bt')
            ->leftJoin('trans_types as tt', 'bt.type', '=', 'tt.trans_type')
            ->where('bt.bank_act', $bankAccountId)
            ->whereNull('bt.reconciled')
            ->orderBy('bt.trans_date')
            ->orderBy('bt.id')
            ->get([
                'bt.id',
                'bt.trans_no',
                'bt.type',
                DB::raw('COALESCE(tt.description, CAST(bt.type AS CHAR)) as type_name'),
                'bt.ref as reference',
                'bt.trans_date as date',
                'bt.amount',
            ]);

        $account = DB::table('bank_accounts')->where('id', $bankAccountId)->first();

        return [
            'bank_account_id' => $bankAccountId,
            'book_balance' => $balanceService->getBalance($bankAccountId),
            'ending_reconcile_balance' => (float) ($account->ending_reconcile_balance ?? 0),
            'last_reconciled_date' => $account->last_reconciled_date ?? null,
            'transactions' => $rows->map(function ($row) {
                $amt = (float) $row->amount;

                return [
                    'id' => $row->id,
                    'type' => $row->type_name,
                    'number' => $row->trans_no,
                    'reference' => $row->reference,
                    'date' => $row->date,
                    'debit' => $amt > 0 ? round($amt, 2) : 0,
                    'credit' => $amt < 0 ? round(abs($amt), 2) : 0,
                    'amount' => round($amt, 2),
                ];
            })->values()->all(),
        ];
    }

    public function postReconcile(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $bankId = (int) ($data['bank_account_id'] ?? 0);
            $reconcileDate = $data['reconcile_date'] ?? now()->toDateString();
            $endingBalance = (float) ($data['ending_balance'] ?? 0);
            $ids = $data['transaction_ids'] ?? [];

            if ($bankId <= 0) {
                throw new \InvalidArgumentException('Bank account is required.');
            }

            if (! empty($ids) && Schema::hasTable('bank_trans')) {
                DB::table('bank_trans')
                    ->where('bank_act', $bankId)
                    ->whereIn('id', $ids)
                    ->update(['reconciled' => $reconcileDate]);
            }

            DB::table('bank_accounts')->where('id', $bankId)->update([
                'ending_reconcile_balance' => $endingBalance,
                'last_reconciled_date' => $reconcileDate,
            ]);

            return [
                'bank_account_id' => $bankId,
                'reconcile_date' => $reconcileDate,
                'ending_balance' => $endingBalance,
                'reconciled_count' => count($ids),
                'book_balance' => app(BankBalanceService::class)->getBalance($bankId),
            ];
        });
    }

    private function postBankWithLines(int $transType, array $data, bool $creditBank): array
    {
        return DB::transaction(function () use ($transType, $data, $creditBank) {
            $bankId = (int) ($data['bank_account_id'] ?? $data['bank_act'] ?? 0);
            $lines = $data['lines'] ?? [];
            $date = $data['trans_date'] ?? now()->toDateString();
            $reference = $data['reference'] ?? ($transType === self::TYPE_PAYMENT ? 'PAY' : 'DEP').'-'.time();
            $memo = $data['memo'] ?? '';

            if ($bankId <= 0) {
                throw new \InvalidArgumentException('Bank account is required.');
            }

            $total = 0;
            foreach ($lines as $line) {
                $total += abs((float) ($line['amount'] ?? 0));
            }
            if ($total <= 0) {
                throw new \InvalidArgumentException('At least one line with amount is required.');
            }

            $transNo = $this->nextTransNo($transType);
            $bankGl = $this->bankGlCode($bankId);
            $bankAmount = $creditBank ? -$total : $total;

            $bankRow = $this->insertBankTrans([
                'bank_act' => $bankId,
                'trans_no' => $transNo,
                'type' => $transType,
                'ref' => $reference,
                'trans_date' => $date,
                'amount' => $bankAmount,
            ]);

            $glLines = [];
            foreach ($lines as $line) {
                $account = trim((string) ($line['account_code'] ?? $line['accountCode'] ?? $line['selectedAccountCode'] ?? ''));
                $amt = abs((float) ($line['amount'] ?? 0));
                if (! $account || $amt <= 0) {
                    continue;
                }
                if ($creditBank) {
                    $glLines[] = $this->glLinePayload($transType, $transNo, $reference, $date, $account, $amt, 0, $line['memo'] ?? $memo, $line['dimension'] ?? null);
                } else {
                    $glLines[] = $this->glLinePayload($transType, $transNo, $reference, $date, $account, 0, $amt, $line['memo'] ?? $memo, $line['dimension'] ?? null);
                }
            }

            if ($bankGl) {
                if ($creditBank) {
                    $glLines[] = $this->glLinePayload($transType, $transNo, $reference, $date, $bankGl, 0, $total, $memo ?: 'Bank payment');
                } else {
                    $glLines[] = $this->glLinePayload($transType, $transNo, $reference, $date, $bankGl, $total, 0, $memo ?: 'Bank deposit');
                }
            }

            if ($glLines !== []) {
                GlTransHelper::insertLines($glLines);
            }

            return [
                'trans_no' => $transNo,
                'trans_type' => $transType,
                'reference' => $reference,
                'bank_trans_id' => $bankRow['id'] ?? null,
                'amount' => $bankAmount,
                'gl_lines' => count($glLines),
                'book_balance' => app(BankBalanceService::class)->getBalance($bankId),
            ];
        });
    }

    private function postGlLine(
        int $type,
        int $typeNo,
        string $reference,
        string $date,
        string $account,
        float $debit,
        float $credit,
        string $memo
    ): void {
        GlTransHelper::insertLines([
            $this->glLinePayload($type, $typeNo, $reference, $date, $account, $debit, $credit, $memo),
        ]);
    }

    private function glLinePayload(
        int $type,
        int $typeNo,
        string $reference,
        string $date,
        string $account,
        float $debit,
        float $credit,
        string $memo,
        $dimension = null
    ): array {
        return [
            'type' => $type,
            'type_no' => $typeNo,
            'reference' => $reference,
            'date' => $date,
            'account' => $account,
            'debit' => $debit,
            'credit' => $credit,
            'memo' => $memo,
            'dimension' => $dimension,
        ];
    }

    private function insertBankTrans(array $row): array
    {
        $id = DB::table('bank_trans')->insertGetId([
            'bank_act' => $row['bank_act'],
            'trans_no' => $row['trans_no'],
            'type' => $row['type'],
            'ref' => $row['ref'] ?? '',
            'trans_date' => $row['trans_date'],
            'amount' => $row['amount'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['id' => $id, ...$row];
    }

    private function insertJournalHeader(array $row): void
    {
        if (! Schema::hasTable('journal')) {
            return;
        }

        DB::table('journal')->insert([
            'type' => $row['type'],
            'trans_no' => $row['trans_no'],
            'tran_date' => $row['tran_date'],
            'reference' => $row['reference'] ?? '',
            'source_ref' => $row['source_ref'] ?? '',
            'event_date' => $row['event_date'] ?? $row['tran_date'],
            'doc_date' => $row['doc_date'] ?? $row['tran_date'],
            'currency' => $row['currency'] ?? 'USD',
            'amount' => $row['amount'] ?? 0,
            'rate' => $row['rate'] ?? 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function nextTransNo(int $transType): int
    {
        $maxBank = Schema::hasTable('bank_trans')
            ? (int) DB::table('bank_trans')->where('type', $transType)->max('trans_no')
            : 0;
        $maxJournal = Schema::hasTable('journal')
            ? (int) DB::table('journal')->where('type', $transType)->max('trans_no')
            : 0;

        return max($maxBank, $maxJournal, 0) + 1;
    }

    private function bankGlCode(int $bankAccountId): ?string
    {
        $code = DB::table('bank_accounts')->where('id', $bankAccountId)->value('account_gl_code');

        return $code ? (string) $code : null;
    }

    private function pref(string $name): ?string
    {
        if (! Schema::hasTable('sys_prefs')) {
            return null;
        }

        $v = DB::table('sys_prefs')->where('name', $name)->value('value');

        return $v !== null ? (string) $v : null;
    }
}
