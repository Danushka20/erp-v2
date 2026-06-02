<?php

namespace App\Services\Accounting;

use App\Models\DebtorTrans;
use App\Support\GlTransHelper;
use Illuminate\Support\Facades\DB;

class PostingsService
{
    public function postDebtorInvoice(DebtorTrans $debtorTrans): void
    {
        $transType = (int) ($debtorTrans->trans_type ?? 10);
        $typeNo = (int) ($debtorTrans->trans_no ?? 0);
        $amount = $this->debtorTotal($debtorTrans);
        if (abs($amount) < 0.001 || $typeNo === 0) {
            return;
        }

        $receivable = DB::table('sys_prefs')->where('name', 'receivableAccount')->value('value');
        $sales = DB::table('sys_prefs')->where('name', 'salesAccount')->value('value');
        $inventoryAccount = DB::table('sys_prefs')->where('name', 'inventoryAccount')->value('value');
        $cogsAccount = DB::table('sys_prefs')->where('name', 'cogsAccount')->value('value');

        $tranDate = $debtorTrans->tran_date ?? now();
        $reference = $debtorTrans->reference ?? ('INV-'.$typeNo);

        if (GlTransHelper::alreadyPosted($transType, $typeNo)) {
            return;
        }

        $lines = [];
        if ($receivable) {
            $lines[] = $this->line($transType, $typeNo, $reference, $tranDate, $receivable, $amount, 0, 'Invoice AR', $debtorTrans->dimension_id);
        }
        if ($sales) {
            $lines[] = $this->line($transType, $typeNo, $reference, $tranDate, $sales, 0, $amount, 'Sales revenue', $debtorTrans->dimension_id);
        }

        $details = DB::table('debtor_trans_details')
            ->where('debtor_trans_no', $typeNo)
            ->where('debtor_trans_type', $transType)
            ->get();

        foreach ($details as $d) {
            $cogsAmount = ((float) ($d->quantity ?? 0)) * ((float) ($d->standard_cost ?? 0));
            if ($cogsAmount > 0 && $inventoryAccount && $cogsAccount) {
                $lines[] = $this->line($transType, $typeNo, $reference, $tranDate, $cogsAccount, $cogsAmount, 0, 'COGS '.$d->stock_id, $debtorTrans->dimension_id);
                $lines[] = $this->line($transType, $typeNo, $reference, $tranDate, $inventoryAccount, 0, $cogsAmount, 'Inventory '.$d->stock_id, $debtorTrans->dimension_id);
            }
        }

        if ($lines !== []) {
            GlTransHelper::insertLines($lines);
        }
    }

    public function postDebtorCreditNote(DebtorTrans $debtorTrans): void
    {
        $transType = (int) ($debtorTrans->trans_type ?? 11);
        $typeNo = (int) ($debtorTrans->trans_no ?? 0);
        $amount = abs($this->debtorTotal($debtorTrans));
        if ($amount < 0.001 || $typeNo === 0) {
            return;
        }

        $receivable = DB::table('sys_prefs')->where('name', 'receivableAccount')->value('value');
        $sales = DB::table('sys_prefs')->where('name', 'salesAccount')->value('value');
        $tranDate = $debtorTrans->tran_date ?? now();
        $reference = $debtorTrans->reference ?? ('CN-'.$typeNo);

        if (GlTransHelper::alreadyPosted($transType, $typeNo)) {
            return;
        }

        $lines = [];
        if ($receivable) {
            $lines[] = $this->line($transType, $typeNo, $reference, $tranDate, $receivable, 0, $amount, 'Credit note AR', $debtorTrans->dimension_id);
        }
        if ($sales) {
            $lines[] = $this->line($transType, $typeNo, $reference, $tranDate, $sales, $amount, 0, 'Reverse sales', $debtorTrans->dimension_id);
        }

        if ($lines !== []) {
            GlTransHelper::insertLines($lines);
        }
    }

    /**
     * Post bank_trans to GL — FA rules by trans_type.
     */
    public function postBankPayment($bankTrans): void
    {
        $amount = (float) ($bankTrans->amount ?? 0);
        if (abs($amount) < 0.001) {
            return;
        }

        $transType = (int) ($bankTrans->type ?? 0);
        $typeNo = (int) ($bankTrans->trans_no ?? 0);
        $bankAccountId = $bankTrans->bank_act ?? null;
        $bankGl = DB::table('bank_accounts')->where('id', $bankAccountId)->value('account_gl_code');
        $receivable = DB::table('sys_prefs')->where('name', 'receivableAccount')->value('value');
        $payable = DB::table('sys_prefs')->where('name', 'payableAccount')->value('value');

        $tranDate = $bankTrans->trans_date ?? now();
        $reference = $bankTrans->ref ?? ('BANK-'.$typeNo);

        if (GlTransHelper::alreadyPosted($transType, $typeNo)) {
            return;
        }

        $lines = [];
        $absAmount = abs($amount);

        if ($bankGl) {
            $lines[] = $this->line(
                $transType,
                $typeNo,
                $reference,
                $tranDate,
                $bankGl,
                $amount > 0 ? $absAmount : 0,
                $amount < 0 ? $absAmount : 0,
                'Bank movement'
            );
        }

        // FA: customer payment (12) → credit AR; supplier payment (22) → credit AP
        if ($transType === 12 && $receivable) {
            $lines[] = $this->line($transType, $typeNo, $reference, $tranDate, $receivable, 0, $absAmount, 'Customer payment');
        } elseif ($transType === 22 && $payable) {
            $lines[] = $this->line($transType, $typeNo, $reference, $tranDate, $payable, 0, $absAmount, 'Supplier payment');
        } elseif ($transType === 2 && $receivable && $amount > 0) {
            $lines[] = $this->line($transType, $typeNo, $reference, $tranDate, $receivable, 0, $absAmount, 'Bank deposit');
        }

        if ($lines !== []) {
            GlTransHelper::insertLines($lines);
        }
    }

    public function postSuppInvoice($suppTrans): void
    {
        $transType = (int) ($suppTrans->trans_type ?? 20);
        $typeNo = (int) ($suppTrans->trans_no ?? 0);
        $amount = abs((float) ($suppTrans->ov_amount ?? 0) + (float) ($suppTrans->ov_gst ?? 0));
        if ($amount < 0.001 || $typeNo === 0) {
            return;
        }

        $payable = DB::table('sys_prefs')->where('name', 'payableAccount')->value('value');
        $purchase = DB::table('sys_prefs')->where('name', 'purchaseAccount')->value('value')
            ?? DB::table('sys_prefs')->where('name', 'cogsAccount')->value('value');

        $tranDate = $suppTrans->trans_date ?? now();
        $reference = $suppTrans->reference ?? ('AP-'.$typeNo);

        if (GlTransHelper::alreadyPosted($transType, $typeNo)) {
            return;
        }

        $lines = [];
        if ($purchase) {
            $lines[] = $this->line($transType, $typeNo, $reference, $tranDate, $purchase, $amount, 0, 'Supplier invoice');
        }
        if ($payable) {
            $lines[] = $this->line($transType, $typeNo, $reference, $tranDate, $payable, 0, $amount, 'Accounts payable');
        }

        if ($lines !== []) {
            GlTransHelper::insertLines($lines);
        }
    }

    private function debtorTotal(DebtorTrans $debtorTrans): float
    {
        return (float) ($debtorTrans->ov_amount ?? 0)
            + (float) ($debtorTrans->ov_gst ?? 0)
            + (float) ($debtorTrans->ov_freight ?? 0)
            + (float) ($debtorTrans->ov_freight_tax ?? 0)
            + (float) ($debtorTrans->ov_discount ?? 0);
    }

    private function line(
        int $transType,
        int $typeNo,
        string $reference,
        $date,
        string $account,
        float $debit,
        float $credit,
        string $memo,
        $dimension = null
    ): array {
        return [
            'type' => $transType,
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
}
