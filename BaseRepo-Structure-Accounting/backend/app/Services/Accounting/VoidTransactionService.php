<?php

namespace App\Services\Accounting;

use App\Models\BankTrans;
use App\Models\DebtorTrans;
use App\Models\GlTrans;
use App\Models\SuppTrans;
use App\Support\GlTransHelper;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class VoidTransactionService
{
    /** @var array<int, string> */
    private const TYPE_LABELS = [
        0 => 'Journal Entry',
        1 => 'Bank Payment',
        2 => 'Bank Deposit',
        4 => 'Funds Transfer',
        10 => 'Sales Invoice',
        11 => 'Customer Credit Note',
        12 => 'Customer Payment',
        20 => 'Supplier Invoice',
        21 => 'Supplier Credit Note',
        22 => 'Supplier Payment',
    ];

    /**
     * @return array<int, array{trans_type:int,trans_no:int,label:string,reference:string,date:?string}>
     */
    public function listRecent(int $limit = 100): array
    {
        $items = [];

        foreach (DebtorTrans::query()->orderByDesc('tran_date')->limit($limit)->get() as $t) {
            $items[] = [
                'trans_type' => (int) $t->trans_type,
                'trans_no' => (int) $t->trans_no,
                'label' => (self::TYPE_LABELS[(int) $t->trans_type] ?? "Type {$t->trans_type}")." #{$t->trans_no}",
                'reference' => $t->reference,
                'date' => $t->tran_date,
            ];
        }

        foreach (SuppTrans::query()->orderByDesc('trans_date')->limit($limit)->get() as $t) {
            $items[] = [
                'trans_type' => (int) $t->trans_type,
                'trans_no' => (int) $t->trans_no,
                'label' => (self::TYPE_LABELS[(int) $t->trans_type] ?? "Type {$t->trans_type}")." #{$t->trans_no}",
                'reference' => $t->reference,
                'date' => $t->trans_date,
            ];
        }

        foreach (BankTrans::query()->orderByDesc('trans_date')->limit($limit)->get() as $t) {
            $items[] = [
                'trans_type' => (int) $t->type,
                'trans_no' => (int) $t->trans_no,
                'label' => (self::TYPE_LABELS[(int) $t->type] ?? "Type {$t->type}")." #{$t->trans_no}",
                'reference' => $t->ref ?? '',
                'date' => $t->trans_date,
            ];
        }

        usort($items, fn ($a, $b) => strcmp((string) ($b['date'] ?? ''), (string) ($a['date'] ?? '')));

        return array_slice($items, 0, $limit);
    }

    public function void(int $transType, int $transNo, string $voidDate, ?string $memo = null): array
    {
        return DB::transaction(function () use ($transType, $transNo, $voidDate, $memo) {
            $query = GlTrans::query()->where('type', (string) $transType);
            if (\Illuminate\Support\Facades\Schema::hasColumn('gl_trans', 'type_no')) {
                $query->where('type_no', $transNo);
            } else {
                $query->where('reference', 'like', '%'.$transNo.'%');
            }
            $glLines = $query->get();

            if ($glLines->isEmpty()) {
                throw new InvalidArgumentException(
                    'No general ledger postings found for this transaction. Only posted GL transactions can be voided.'
                );
            }

            $reversal = [];
            foreach ($glLines as $line) {
                $reversal[] = [
                    'type' => $transType,
                    'type_no' => $transNo,
                    'tran_date' => $voidDate,
                    'date' => $voidDate,
                    'account' => $line->account,
                    'reference' => ($line->reference ?? '').' VOID',
                    'memo' => $memo ? "VOID: {$memo}" : 'VOID',
                    'debit' => (float) ($line->credit ?? 0),
                    'credit' => (float) ($line->debit ?? 0),
                    'dimension' => $line->dimension ?? null,
                ];
            }

            GlTransHelper::insertLines($reversal);

            $this->markSubledgerVoided($transType, $transNo);

            return [
                'message' => 'Transaction voided. Reversing GL entries were posted.',
                'trans_type' => $transType,
                'trans_no' => $transNo,
                'lines_reversed' => count($reversal),
            ];
        });
    }

    private function markSubledgerVoided(int $transType, int $transNo): void
    {
        if (in_array($transType, [10, 11, 12, 13], true)) {
            DebtorTrans::query()
                ->where('trans_type', $transType)
                ->where('trans_no', $transNo)
                ->update(['reference' => DB::raw("CONCAT(reference, ' [VOIDED]')")]);
        }

        if (in_array($transType, [20, 21, 22], true)) {
            SuppTrans::query()
                ->where('trans_type', $transType)
                ->where('trans_no', $transNo)
                ->update(['reference' => DB::raw("CONCAT(reference, ' [VOIDED]')")]);
        }

        if (in_array($transType, [0, 1, 2, 4], true)) {
            BankTrans::query()
                ->where('type', $transType)
                ->where('trans_no', $transNo)
                ->update(['ref' => DB::raw("CONCAT(COALESCE(ref,''), ' [VOIDED]')")]);
        }
    }
}
