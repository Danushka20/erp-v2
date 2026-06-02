<?php

namespace App\Services\FixedAssets;

use App\Models\DebtorTrans;
use App\Models\StockMaster;
use App\Models\SuppTrans;
use App\Services\Accounting\PostingsService;
use App\Support\GlTransHelper;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class FaTransactionService
{
    public function __construct(
        private PostingsService $postings
    ) {}

    /**
     * @param  array<int, array{stock_id:string,quantity:float,price:float,description?:string}>  $lines
     */
    public function purchase(array $header, array $lines): array
    {
        return DB::transaction(function () use ($header, $lines) {
            $supplierId = (int) ($header['supplier_id'] ?? 0);
            if ($supplierId <= 0) {
                throw new InvalidArgumentException('Supplier is required.');
            }

            $validLines = array_values(array_filter($lines, fn ($l) => !empty($l['stock_id']) && (float) ($l['quantity'] ?? 0) > 0));
            if ($validLines === []) {
                throw new InvalidArgumentException('Add at least one fixed asset line.');
            }

            $total = round(array_sum(array_map(
                fn ($l) => (float) $l['quantity'] * (float) $l['price'],
                $validLines
            )), 2);

            $transNo = $this->nextSuppTransNo(20);
            $transDate = $header['trans_date'] ?? now()->toDateString();

            $suppTrans = SuppTrans::create([
                'trans_no' => $transNo,
                'trans_type' => 20,
                'supplier_id' => $supplierId,
                'reference' => $header['reference'] ?? ('FA-PO-'.$transNo),
                'supp_reference' => $header['supp_reference'] ?? '',
                'trans_date' => $transDate,
                'due_date' => $header['due_date'] ?? $transDate,
                'ov_amount' => $total,
                'ov_discount' => 0,
                'ov_gst' => 0,
                'rate' => 1,
                'alloc' => 0,
                'tax_included' => 0,
            ]);

            foreach ($validLines as $line) {
                $asset = StockMaster::query()->where('stock_id', $line['stock_id'])->first();
                if (!$asset || (int) $asset->mb_flag !== FaDepreciationService::FA_MB_FLAG) {
                    throw new InvalidArgumentException("Item {$line['stock_id']} is not a fixed asset.");
                }
                $lineTotal = round((float) $line['quantity'] * (float) $line['price'], 2);
                $asset->material_cost = round((float) $asset->material_cost + $lineTotal, 2);
                $asset->save();
            }

            $this->postFaPurchaseGl($suppTrans, $total);

            return [
                'message' => 'Fixed asset purchase posted.',
                'trans_no' => $transNo,
                'trans_type' => 20,
                'total' => $total,
            ];
        });
    }

    /**
     * @param  array<int, array{stock_id:string,quantity:float,price:float}>  $lines
     */
    public function sale(array $header, array $lines): array
    {
        return DB::transaction(function () use ($header, $lines) {
            $debtorNo = (int) ($header['debtor_no'] ?? 0);
            $branchCode = (int) ($header['branch_code'] ?? 0);
            if ($debtorNo <= 0) {
                throw new InvalidArgumentException('Customer is required.');
            }

            $validLines = array_values(array_filter($lines, fn ($l) => !empty($l['stock_id']) && (float) ($l['quantity'] ?? 0) > 0));
            if ($validLines === []) {
                throw new InvalidArgumentException('Add at least one fixed asset line.');
            }

            $total = round(array_sum(array_map(
                fn ($l) => (float) $l['quantity'] * (float) $l['price'],
                $validLines
            )), 2);

            $transNo = $this->nextDebtorTransNo(10);
            $tranDate = $header['tran_date'] ?? now()->toDateString();

            $debtorTrans = DebtorTrans::create([
                'trans_no' => $transNo,
                'trans_type' => 10,
                'debtor_no' => $debtorNo,
                'branch_code' => $branchCode,
                'tran_date' => $tranDate,
                'due_date' => $header['due_date'] ?? $tranDate,
                'reference' => $header['reference'] ?? ('FA-SALE-'.$transNo),
                'ov_amount' => $total,
                'ov_gst' => 0,
                'ov_freight' => 0,
                'ov_freight_tax' => 0,
                'ov_discount' => 0,
                'alloc' => 0,
                'dimension_id' => (int) ($header['dimension_id'] ?? 0),
            ]);

            $bookValueTotal = 0.0;
            foreach ($validLines as $line) {
                $asset = StockMaster::query()->where('stock_id', $line['stock_id'])->first();
                if (!$asset || (int) $asset->mb_flag !== FaDepreciationService::FA_MB_FLAG) {
                    throw new InvalidArgumentException("Item {$line['stock_id']} is not a fixed asset.");
                }
                $bookValueTotal += (float) $asset->material_cost;
                $asset->inactive = 1;
                $asset->save();
            }

            $this->postings->postDebtorInvoice($debtorTrans);
            $this->postFaDisposalGl($debtorTrans, $total, $bookValueTotal);

            return [
                'message' => 'Fixed asset sale posted.',
                'trans_no' => $transNo,
                'trans_type' => 10,
                'total' => $total,
            ];
        });
    }

    private function postFaPurchaseGl(SuppTrans $suppTrans, float $amount): void
    {
        $capital = DB::table('sys_prefs')->where('name', 'inventoryAccount')->value('value')
            ?? DB::table('sys_prefs')->where('name', 'purchaseAccount')->value('value');
        $payable = DB::table('sys_prefs')->where('name', 'payableAccount')->value('value');

        if (!$capital || !$payable || GlTransHelper::alreadyPosted(20, (int) $suppTrans->trans_no)) {
            return;
        }

        GlTransHelper::insertLines([
            [
                'type' => 20,
                'type_no' => $suppTrans->trans_no,
                'reference' => $suppTrans->reference,
                'date' => $suppTrans->trans_date,
                'account' => $capital,
                'debit' => $amount,
                'credit' => 0,
                'memo' => 'FA purchase capital',
            ],
            [
                'type' => 20,
                'type_no' => $suppTrans->trans_no,
                'reference' => $suppTrans->reference,
                'date' => $suppTrans->trans_date,
                'account' => $payable,
                'debit' => 0,
                'credit' => $amount,
                'memo' => 'FA purchase AP',
            ],
        ]);
    }

    private function postFaDisposalGl(DebtorTrans $debtorTrans, float $saleAmount, float $bookValue): void
    {
        $capital = DB::table('sys_prefs')->where('name', 'inventoryAccount')->value('value');
        $gainLoss = DB::table('sys_prefs')->where('name', 'cogsAccount')->value('value');
        if (!$capital || !$gainLoss) {
            return;
        }

        $typeNo = (int) $debtorTrans->trans_no;
        if (GlTransHelper::alreadyPosted(10, $typeNo, $capital)) {
            return;
        }

        $lines = [
            [
                'type' => 10,
                'type_no' => $typeNo,
                'reference' => $debtorTrans->reference,
                'date' => $debtorTrans->tran_date,
                'account' => $capital,
                'debit' => 0,
                'credit' => $bookValue,
                'memo' => 'FA disposal — remove book value',
            ],
        ];

        $diff = round($saleAmount - $bookValue, 2);
        if (abs($diff) > 0.001) {
            $lines[] = [
                'type' => 10,
                'type_no' => $typeNo,
                'reference' => $debtorTrans->reference,
                'date' => $debtorTrans->tran_date,
                'account' => $gainLoss,
                'debit' => $diff < 0 ? abs($diff) : 0,
                'credit' => $diff > 0 ? $diff : 0,
                'memo' => 'FA disposal gain/loss',
            ];
        }

        GlTransHelper::insertLines($lines);
    }

    private function nextSuppTransNo(int $type): int
    {
        $max = SuppTrans::query()->where('trans_type', $type)->max('trans_no');

        return ((int) $max) + 1;
    }

    private function nextDebtorTransNo(int $type): int
    {
        $max = DebtorTrans::query()->where('trans_type', $type)->max('trans_no');

        return ((int) $max) + 1;
    }
}
