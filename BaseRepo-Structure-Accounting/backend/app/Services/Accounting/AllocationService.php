<?php

namespace App\Services\Accounting;

use App\Models\CustAllocation;
use App\Models\DebtorTrans;
use App\Models\SuppAllocation;
use App\Models\SuppTrans;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AllocationService
{
    /** Customer payment / credit note → sales invoice */
    private const CUST_FROM_TYPES = [11, 12];

    private const CUST_TO_TYPES = [10];

    /** Supplier payment / credit → supplier invoice */
    private const SUPP_FROM_TYPES = [21, 22];

    private const SUPP_TO_TYPES = [20];

    /**
     * @return array{from: array, targets: array<int, array>}
     */
    public function customerOpenItems(int $transNo, int $transType): array
    {
        $transType = (int) $transType;
        $from = $this->findDebtorTrans($transNo, $transType);
        if (!$this->isCustomerFromType($transType)) {
            throw new InvalidArgumentException(
                'Only customer payments (type 12) or credit notes (type 11) can be allocated. '.
                'Select a payment/credit row, not an invoice.'
            );
        }

        $fromTotal = $this->debtorTransTotal($from);
        $fromLeft = round(abs($fromTotal) - abs((float) $from->alloc), 2);

        $targets = DebtorTrans::query()
            ->where('debtor_no', $from->debtor_no)
            ->whereIn('trans_type', self::CUST_TO_TYPES)
            ->orderBy('tran_date')
            ->orderBy('trans_no')
            ->get()
            ->map(fn (DebtorTrans $t) => $this->mapDebtorTargetRow($t))
            ->filter(fn (array $row) => $row['left_to_allocate'] > 0.001)
            ->values()
            ->all();

        return [
            'from' => $this->mapDebtorFromRow($from, $fromTotal, $fromLeft),
            'targets' => $targets,
        ];
    }

    /**
     * @return array{from: array, targets: array<int, array>}
     */
    public function supplierOpenItems(int $transNo, int $transType): array
    {
        $transType = (int) $transType;
        $from = $this->findSuppTrans($transNo, $transType);
        if (!$this->isSupplierFromType($transType)) {
            throw new InvalidArgumentException(
                'Only supplier payments (type 22) or credit notes (type 21) can be allocated.'
            );
        }

        $fromTotal = $this->suppTransTotal($from);
        $fromLeft = round(abs($fromTotal) - abs((float) $from->alloc), 2);

        $targets = SuppTrans::query()
            ->where('supplier_id', $from->supplier_id)
            ->whereIn('trans_type', self::SUPP_TO_TYPES)
            ->orderBy('trans_date')
            ->orderBy('trans_no')
            ->get()
            ->map(fn (SuppTrans $t) => $this->mapSuppTargetRow($t))
            ->filter(fn (array $row) => $row['left_to_allocate'] > 0.001)
            ->values()
            ->all();

        return [
            'from' => $this->mapSuppFromRow($from, $fromTotal, $fromLeft),
            'targets' => $targets,
        ];
    }

    /**
     * @param  array<int, array{trans_no_to:int,trans_type_to:int,amt:float}>  $lines
     */
    public function processCustomerAllocations(
        int $transNoFrom,
        int $transTypeFrom,
        string $dateAlloc,
        array $lines
    ): array {
        $transTypeFrom = (int) $transTypeFrom;
        if (!$this->isCustomerFromType($transTypeFrom)) {
            throw new InvalidArgumentException(
                'Only customer payments (type 12) or credit notes (type 11) can be allocated from.'
            );
        }

        return DB::transaction(function () use ($transNoFrom, $transTypeFrom, $dateAlloc, $lines) {
            $from = $this->findDebtorTrans($transNoFrom, $transTypeFrom);
            $fromLeft = round(abs($this->debtorTransTotal($from)) - abs((float) $from->alloc), 2);
            $totalNew = round(array_sum(array_column($lines, 'amt')), 2);

            if ($totalNew <= 0) {
                throw new InvalidArgumentException('Enter at least one allocation amount.');
            }
            if ($totalNew > $fromLeft + 0.01) {
                throw new InvalidArgumentException('Total allocation exceeds amount left on payment/credit.');
            }

            foreach ($lines as $line) {
                $amt = round((float) $line['amt'], 2);
                if ($amt <= 0) {
                    continue;
                }

                $to = $this->findDebtorTrans((int) $line['trans_no_to'], (int) $line['trans_type_to']);
                $toLeft = round($this->debtorTransTotal($to) - (float) $to->alloc, 2);
                if ($amt > $toLeft + 0.01) {
                    throw new InvalidArgumentException("Allocation exceeds balance on invoice #{$to->trans_no}.");
                }

                CustAllocation::create([
                    'person_id' => $from->debtor_no,
                    'amt' => $amt,
                    'date_alloc' => $dateAlloc,
                    'trans_no_from' => $transNoFrom,
                    'trans_type_from' => $transTypeFrom,
                    'trans_no_to' => $to->trans_no,
                    'trans_type_to' => $to->trans_type,
                ]);

                $from->alloc = round((float) $from->alloc + $amt, 2);
                $to->alloc = round((float) $to->alloc + $amt, 2);
                $from->save();
                $to->save();
            }

            return ['message' => 'Customer allocations saved.', 'allocated' => $totalNew];
        });
    }

    /**
     * @param  array<int, array{trans_no_to:int,trans_type_to:int,amt:float}>  $lines
     */
    public function processSupplierAllocations(
        int $transNoFrom,
        int $transTypeFrom,
        string $dateAlloc,
        array $lines
    ): array {
        $transTypeFrom = (int) $transTypeFrom;
        if (!$this->isSupplierFromType($transTypeFrom)) {
            throw new InvalidArgumentException(
                'Only supplier payments (type 22) or credit notes (type 21) can be allocated from.'
            );
        }

        return DB::transaction(function () use ($transNoFrom, $transTypeFrom, $dateAlloc, $lines) {
            $from = $this->findSuppTrans($transNoFrom, $transTypeFrom);
            $fromLeft = round(abs($this->suppTransTotal($from)) - abs((float) $from->alloc), 2);
            $totalNew = round(array_sum(array_column($lines, 'amt')), 2);

            if ($totalNew <= 0) {
                throw new InvalidArgumentException('Enter at least one allocation amount.');
            }
            if ($totalNew > $fromLeft + 0.01) {
                throw new InvalidArgumentException('Total allocation exceeds amount left on payment/credit.');
            }

            foreach ($lines as $line) {
                $amt = round((float) $line['amt'], 2);
                if ($amt <= 0) {
                    continue;
                }

                $to = $this->findSuppTrans((int) $line['trans_no_to'], (int) $line['trans_type_to']);
                $toLeft = round($this->suppTransTotal($to) - (float) $to->alloc, 2);
                if ($amt > $toLeft + 0.01) {
                    throw new InvalidArgumentException("Allocation exceeds balance on invoice #{$to->trans_no}.");
                }

                SuppAllocation::create([
                    'person_id' => $from->supplier_id,
                    'amount' => $amt,
                    'date_alloc' => $dateAlloc,
                    'trans_no_from' => $transNoFrom,
                    'trans_type_from' => $transTypeFrom,
                    'trans_no_to' => $to->trans_no,
                    'trans_type_to' => $to->trans_type,
                ]);

                $from->alloc = round((float) $from->alloc + $amt, 2);
                $to->alloc = round((float) $to->alloc + $amt, 2);
                $from->save();
                $to->save();
            }

            return ['message' => 'Supplier allocations saved.', 'allocated' => $totalNew];
        });
    }

    private function isCustomerFromType(int $transType): bool
    {
        return in_array($transType, self::CUST_FROM_TYPES, true);
    }

    private function isSupplierFromType(int $transType): bool
    {
        return in_array($transType, self::SUPP_FROM_TYPES, true);
    }

    private function findDebtorTrans(int $transNo, int $transType): DebtorTrans
    {
        $row = DebtorTrans::query()
            ->where('trans_no', $transNo)
            ->where('trans_type', $transType)
            ->first();

        if (!$row) {
            throw new InvalidArgumentException('Customer transaction not found.');
        }

        return $row;
    }

    private function findSuppTrans(int $transNo, int $transType): SuppTrans
    {
        $row = SuppTrans::query()
            ->where('trans_no', $transNo)
            ->where('trans_type', $transType)
            ->first();

        if (!$row) {
            throw new InvalidArgumentException('Supplier transaction not found.');
        }

        return $row;
    }

    private function debtorTransTotal(DebtorTrans $t): float
    {
        return (float) $t->ov_amount
            + (float) $t->ov_gst
            + (float) $t->ov_freight
            + (float) $t->ov_freight_tax
            + (float) $t->ov_discount;
    }

    private function suppTransTotal(SuppTrans $t): float
    {
        return (float) $t->ov_amount
            + (float) ($t->ov_gst ?? 0)
            - (float) ($t->ov_discount ?? 0);
    }

    private function otherCustAlloc(int $transNo, int $transType): float
    {
        return (float) CustAllocation::query()
            ->where('trans_no_to', $transNo)
            ->where('trans_type_to', $transType)
            ->sum('amt');
    }

    private function otherSuppAlloc(int $transNo, int $transType): float
    {
        return (float) SuppAllocation::query()
            ->where('trans_no_to', $transNo)
            ->where('trans_type_to', $transType)
            ->sum('amount');
    }

    private function mapDebtorFromRow(DebtorTrans $t, float $total, float $left): array
    {
        return [
            'trans_no' => $t->trans_no,
            'trans_type' => $t->trans_type,
            'debtor_no' => $t->debtor_no,
            'reference' => $t->reference,
            'tran_date' => $t->tran_date,
            'total' => round($total, 2),
            'allocated' => round((float) $t->alloc, 2),
            'left_to_allocate' => max(0, $left),
        ];
    }

    private function mapDebtorTargetRow(DebtorTrans $t): array
    {
        $total = $this->debtorTransTotal($t);
        $left = round($total - (float) $t->alloc, 2);

        return [
            'trans_no' => $t->trans_no,
            'trans_type' => $t->trans_type,
            'type_name' => 'Sales Invoice',
            'reference' => $t->reference,
            'tran_date' => $t->tran_date,
            'due_date' => $t->due_date,
            'amount' => round($total, 2),
            'other_allocations' => round($this->otherCustAlloc($t->trans_no, $t->trans_type), 2),
            'left_to_allocate' => max(0, $left),
        ];
    }

    private function mapSuppFromRow(SuppTrans $t, float $total, float $left): array
    {
        return [
            'trans_no' => $t->trans_no,
            'trans_type' => $t->trans_type,
            'supplier_id' => $t->supplier_id,
            'reference' => $t->reference,
            'supp_reference' => $t->supp_reference,
            'trans_date' => $t->trans_date,
            'total' => round($total, 2),
            'allocated' => round((float) $t->alloc, 2),
            'left_to_allocate' => max(0, $left),
        ];
    }

    private function mapSuppTargetRow(SuppTrans $t): array
    {
        $total = $this->suppTransTotal($t);
        $left = round($total - (float) $t->alloc, 2);

        return [
            'trans_no' => $t->trans_no,
            'trans_type' => $t->trans_type,
            'type_name' => 'Supplier Invoice',
            'reference' => $t->reference,
            'supp_reference' => $t->supp_reference,
            'trans_date' => $t->trans_date,
            'due_date' => $t->due_date,
            'amount' => round($total, 2),
            'other_allocations' => round($this->otherSuppAlloc($t->trans_no, $t->trans_type), 2),
            'left_to_allocate' => max(0, $left),
        ];
    }
}
