<?php

namespace App\Services\Reports;

use App\Repositories\All\BalanceSheet\BalanceSheetInterface;
use App\Repositories\All\Dimension\DimensionInterface;
use App\Repositories\All\GlTrans\GlTransInterface;
use App\Repositories\All\Journal\JournalInterface;
use App\Repositories\All\ProfitAndLoss\ProfitAndLossInterface;
use App\Repositories\All\Reports\ReportsInterface;
use App\Repositories\All\TaxInquiry\TaxInquiryInterface;
use App\Repositories\All\TrialBalance\TrialBalanceInterface;
use App\Services\CompanyReportHeader;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReportPdfBuilder
{
    public function __construct(
        private ReportsInterface $reports,
        private TrialBalanceInterface $trialBalance,
        private BalanceSheetInterface $balanceSheet,
        private ProfitAndLossInterface $profitAndLoss,
        private GlTransInterface $glTrans,
        private JournalInterface $journal,
        private TaxInquiryInterface $taxInquiry,
        private DimensionInterface $dimensions,
    ) {}

    public function build(string $reportKey, Request $request): array
    {
        $title = $request->input('title') ?: $this->defaultTitle($reportKey);
        $payload = match ($reportKey) {
            'sales-module-report' => $this->moduleSnapshot($request, $title, 'sales'),
            'purchases-module-report' => $this->moduleSnapshot($request, $title, 'purchases'),
            'items-module-report' => $this->moduleSnapshot($request, $title, 'items'),
            'inventory-module-report' => $this->moduleSnapshot($request, $title, 'inventory'),
            'manufacturing-module-report' => $this->moduleSnapshot($request, $title, 'manufacturing'),
            'fixed-assets-module-report' => $this->moduleSnapshot($request, $title, 'fixed-assets'),
            'dimensions-module-report' => $this->moduleSnapshot($request, $title, 'dimensions'),
            'banking-module-report' => $this->moduleSnapshot($request, $title, 'banking'),
            'general-ledger-module-report' => $this->moduleSnapshot($request, $title, 'general-ledger'),
            'customer-balances' => $this->customerBalances($request, $title),
            'aged-customer-analysis' => $this->agedCustomerAnalysis($request, $title),
            'customer-trial-balance' => $this->customerTrialBalance($request, $title),
            'customer-detail-listing' => $this->customerDetailListing($request, $title),
            'sales-summary-report' => $this->salesSummary($request, $title),
            'supplier-balances' => $this->supplierBalances($request, $title),
            'aged-supplier-analyses' => $this->supplierAged($request, $title),
            'trial-balance' => $this->trialBalanceReport($request, $title),
            'balance-sheet' => $this->balanceSheetReport($request, $title),
            'profit-and-loss-statement' => $this->profitAndLossReport($request, $title),
            'chart-of-accounts' => $this->chartOfAccounts($request, $title),
            'gl-account-transactions' => $this->glTransactions($request, $title),
            'list-of-journal-entries' => $this->journalEntries($request, $title),
            'tax-report' => $this->taxReport($request, $title),
            'audit-trail' => $this->auditTrailReport($request, $title),
            'annual-expense-breakdown' => $this->annualExpenseBreakdown($request, $title),
            'dimension-summary' => $this->dimensionSummary($request, $title),
            'bank-statement' => $this->bankStatement($request, $title, false),
            'bank-statement-w-reconcile' => $this->bankStatement($request, $title, true),
            'fixed-assets-valuation' => $this->fixedAssetsValuation($request, $title),
            'inventory-valuation' => $this->inventoryValuation($request, $title),
            'print-invoices' => $this->debtorTransReport($request, $title, [10], 'Sales Invoices'),
            'print-credit-notes' => $this->debtorTransReport($request, $title, [11], 'Credit Notes'),
            'print-deliveries' => $this->debtorTransReport($request, $title, [13], 'Deliveries'),
            'print-receipts' => $this->debtorTransReport($request, $title, [12], 'Customer Receipts'),
            'print-sales-orders' => $this->debtorTransReport($request, $title, [30], 'Sales Orders'),
            'print-purchase-orders' => $this->suppTransReport($request, $title, [18], 'Purchase Orders'),
            'payment-report' => $this->suppTransReport($request, $title, [22], 'Supplier Payments'),
            default => $this->fallback($request, $title, $reportKey),
        };

        return $payload;
    }

    private function defaultTitle(string $key): string
    {
        return Str::title(str_replace('-', ' ', $key));
    }

    private function flatParams(Request $request): array
    {
        $skip = ['title', 'reportKey', 'orientation', 'destination', 'comments'];
        $out = [];
        foreach ($request->except($skip) as $k => $v) {
            if ($v === null || $v === '') {
                continue;
            }
            $out[Str::title(str_replace('_', ' ', $k))] = is_bool($v) ? ($v ? 'Yes' : 'No') : (string) $v;
        }
        return $out;
    }

    private function pack(string $title, array $headers, Collection|array $data, Request $request, ?string $subtitle = null): array
    {
        $rows = [];
        foreach ($data as $item) {
            $row = [];
            $obj = (array) $item;
            foreach (array_keys($headers) as $field) {
                $val = $obj[$field] ?? '';
                $row[] = is_numeric($val) ? number_format((float) $val, 2) : (string) $val;
            }
            $rows[] = $row;
        }

        return array_merge([
            'title' => $title,
            'subtitle' => $subtitle,
            'headers' => array_values($headers),
            'rows' => $rows,
            'parameters' => count($rows) === 0 ? $this->flatParams($request) : [],
        ], [
            'companyHeader' => CompanyReportHeader::forReports(),
        ]);
    }

    private function customerBalances(Request $request, string $title): array
    {
        $data = $this->reports->getCustomerBalancesData($request);
        $subtitle = 'As at: ' . $request->input('endDate', now()->format('Y-m-d'));
        return $this->pack($title, [
            'debtor_no' => 'Customer #',
            'name' => 'Name',
            'curr_code' => 'Currency',
            'opening_balance' => 'Opening',
            'charges' => 'Charges',
            'credits' => 'Credits',
            'balance' => 'Balance',
        ], $data, $request, $subtitle);
    }

    private function agedCustomerAnalysis(Request $request, string $title): array
    {
        $data = $this->reports->getAgedCustomerAnalysisData($request);
        return $this->pack($title, [
            'debtor_no' => 'Customer #',
            'name' => 'Name',
            'curr_code' => 'Currency',
            'current' => 'Current',
            'age1' => '1-30',
            'age2' => '31-60',
            'age3' => '60+',
            'balance' => 'Total',
        ], $data, $request, 'As at: ' . $request->input('endDate', now()->format('Y-m-d')));
    }

    private function customerTrialBalance(Request $request, string $title): array
    {
        $data = $this->reports->getCustomerTrialBalanceData($request);
        return $this->pack($title, [
            'debtor_no' => 'Customer #',
            'name' => 'Name',
            'opening_balance' => 'Opening',
            'debits' => 'Debits',
            'credits' => 'Credits',
            'closing_balance' => 'Closing',
        ], $data, $request, $request->input('startDate') . ' to ' . $request->input('endDate'));
    }

    private function customerDetailListing(Request $request, string $title): array
    {
        $data = $this->reports->getCustomerDetailListingData($request);
        return $this->pack($title, [
            'debtor_no' => 'Customer #',
            'name' => 'Name',
            'br_name' => 'Branch',
            'phone' => 'Phone',
            'email' => 'Email',
            'turnover' => 'Turnover',
        ], $data, $request);
    }

    private function salesSummary(Request $request, string $title): array
    {
        $data = $this->reports->getSalesSummaryData($request);
        return $this->pack($title, [
            'debtor_no' => 'Customer #',
            'name' => 'Name',
            'tax_id' => 'Tax ID',
            'net_amount' => 'Net',
            'tax_amount' => 'Tax',
        ], $data, $request, $request->input('startDate') . ' to ' . $request->input('endDate'));
    }

    private function supplierBalances(Request $request, string $title): array
    {
        $date = $request->input('endDate', now()->format('Y-m-d'));
        $data = DB::table('suppliers as s')
            ->leftJoin('supp_trans as t', 's.supplier_id', '=', 't.supplier_id')
            ->select(
                's.supplier_id',
                's.supp_name as name',
                DB::raw('SUM(IFNULL(t.ov_amount + t.ov_gst - t.alloc, 0)) as balance')
            )
            ->where(function ($q) use ($date) {
                $q->where('t.trans_date', '<=', $date)->orWhereNull('t.trans_date');
            })
            ->groupBy('s.supplier_id', 's.supp_name')
            ->havingRaw('ABS(SUM(IFNULL(t.ov_amount + t.ov_gst - t.alloc, 0))) > 0.001')
            ->get();

        return $this->pack($title, [
            'supplier_id' => 'Supplier #',
            'name' => 'Name',
            'balance' => 'Balance',
        ], $data, $request, 'As at: ' . $date);
    }

    private function supplierAged(Request $request, string $title): array
    {
        return $this->supplierBalances($request, $title);
    }

    private function trialBalanceReport(Request $request, string $title): array
    {
        $data = $this->trialBalance->search([
            'fromDate' => $request->input('startDate', $request->input('fromDate')),
            'toDate' => $request->input('endDate', $request->input('toDate')),
            'dimension' => $request->input('dimension'),
            'noZeroValues' => ($request->input('zeroValues', 'no') === 'yes'),
        ]);
        return $this->pack($title, [
            'account' => 'Account',
            'accountName' => 'Name',
            'broughtForwardDebit' => 'BF Debit',
            'broughtForwardCredit' => 'BF Credit',
            'thisPeriodDebit' => 'Period Debit',
            'thisPeriodCredit' => 'Period Credit',
            'balanceDebit' => 'Bal Debit',
            'balanceCredit' => 'Bal Credit',
        ], $data, $request);
    }

    private function balanceSheetReport(Request $request, string $title): array
    {
        $data = $this->balanceSheet->search([
            'asAtDate' => $request->input('asAtDate', $request->input('endDate')),
            'dimension' => $request->input('dimension'),
        ]);
        return $this->pack($title, [
            'code' => 'Code',
            'description' => 'Description',
            'class' => 'Class',
            'type' => 'Type',
            'amount' => 'Amount',
        ], $data, $request);
    }

    private function profitAndLossReport(Request $request, string $title): array
    {
        $data = $this->profitAndLoss->search([
            'fromDate' => $request->input('startDate', $request->input('fromDate')),
            'toDate' => $request->input('endDate', $request->input('toDate')),
            'compareTo' => $request->input('compareTo', 'Accumulated'),
            'dimension' => $request->input('dimension'),
        ]);
        return $this->pack($title, [
            'groupAccountName' => 'Account',
            'period' => 'Period',
            'compareValue' => 'Compare',
            'achievePercent' => 'Achieve %',
        ], $data, $request);
    }

    private function chartOfAccounts(Request $request, string $title): array
    {
        $data = DB::table('chart_master')
            ->select('account_code as code', 'account_name as name', 'account_type as type')
            ->orderBy('account_code')
            ->get();
        return $this->pack($title, ['code' => 'Code', 'name' => 'Name', 'type' => 'Type'], $data, $request);
    }

    private function glTransactions(Request $request, string $title): array
    {
        $data = $this->glTrans->search([
            'selectedAccount' => $request->input('account', $request->input('selectedAccount')),
            'fromDate' => $request->input('startDate', $request->input('fromDate')),
            'toDate' => $request->input('endDate', $request->input('toDate')),
            'dimension' => $request->input('dimension'),
            'memo' => $request->input('memo'),
        ]);
        return $this->pack($title, [
            'reference' => 'Reference',
            'date' => 'Date',
            'account' => 'Account',
            'debit' => 'Debit',
            'credit' => 'Credit',
            'memo' => 'Memo',
        ], $data, $request);
    }

    private function journalEntries(Request $request, string $title): array
    {
        $data = $this->journal->search([
            'reference' => $request->input('reference'),
            'fromDate' => $request->input('startDate', $request->input('fromDate')),
            'toDate' => $request->input('endDate', $request->input('toDate')),
            'type' => $request->input('type'),
        ]);
        return $this->pack($title, [
            'reference' => 'Reference',
            'tran_date' => 'Date',
            'trans_type' => 'Type',
            'trans_no' => 'Trans #',
            'amount' => 'Amount',
            'memo' => 'Memo',
        ], $data, $request);
    }

    private function taxReport(Request $request, string $title): array
    {
        $data = $this->taxInquiry->search([
            'fromDate' => $request->input('startDate', $request->input('fromDate')),
            'toDate' => $request->input('endDate', $request->input('toDate')),
        ]);
        return $this->pack($title, [
            'type' => 'Type',
            'description' => 'Description',
            'amount' => 'Amount',
            'outputsInputs' => 'Outputs/Inputs',
        ], $data, $request);
    }

    private function dimensionSummary(Request $request, string $title): array
    {
        $data = $this->dimensions->search([
            'reference' => $request->input('fromDimension'),
            'fromDate' => $request->input('startDate'),
            'toDate' => $request->input('endDate'),
        ]);
        return $this->pack($title, [
            'reference' => 'Reference',
            'name' => 'Name',
            'type' => 'Type',
            'start_date' => 'Start',
            'date_required_by' => 'Due',
            'balance' => 'Balance',
        ], $data, $request);
    }

    private function bankStatement(Request $request, string $title, bool $reconcileOnly = false): array
    {
        $query = DB::table('bank_trans as bt')
            ->leftJoin('bank_accounts as ba', 'bt.bank_act', '=', 'ba.id')
            ->leftJoin('trans_types as tt', 'bt.type', '=', 'tt.trans_type')
            ->select(
                'bt.ref as reference',
                'bt.trans_date as date',
                'ba.bank_account_name as bank',
                'bt.amount',
                DB::raw('COALESCE(tt.description, CAST(bt.type AS CHAR)) as type'),
                'bt.reconciled'
            )
            ->orderByDesc('bt.trans_date');

        if ($request->filled('startDate')) {
            $query->where('bt.trans_date', '>=', $request->input('startDate'));
        }
        if ($request->filled('endDate')) {
            $query->where('bt.trans_date', '<=', $request->input('endDate'));
        }
        if ($request->filled('bankAccount') && $request->input('bankAccount') !== 'All') {
            $query->where('bt.bank_act', $request->input('bankAccount'));
        }
        if ($reconcileOnly) {
            $query->whereNotNull('bt.reconciled');
        }

        $headers = [
            'date' => 'Date',
            'reference' => 'Reference',
            'bank' => 'Bank',
            'amount' => 'Amount',
            'type' => 'Type',
        ];
        if ($reconcileOnly) {
            $headers['reconciled'] = 'Reconciled';
        }

        return $this->pack($title, $headers, $query->get(), $request);
    }

    private function auditTrailReport(Request $request, string $title): array
    {
        $query = DB::table('audit_trail as a')
            ->leftJoin('trans_types as tt', 'a.type', '=', 'tt.trans_type')
            ->select(
                'a.stamp as date',
                DB::raw('COALESCE(tt.description, CAST(a.type AS CHAR)) as type'),
                'a.trans_no',
                'a.description',
                'a.gl_seq',
                'a.gl_date'
            )
            ->orderByDesc('a.stamp');

        if ($request->filled('startDate')) {
            $query->whereDate('a.stamp', '>=', $request->input('startDate'));
        }
        if ($request->filled('endDate')) {
            $query->whereDate('a.stamp', '<=', $request->input('endDate'));
        }
        if ($request->filled('type')) {
            $query->where('a.type', $request->input('type'));
        }

        return $this->pack($title, [
            'date' => 'Stamp',
            'type' => 'Type',
            'trans_no' => 'Trans #',
            'description' => 'Description',
            'gl_seq' => 'GL Seq',
            'gl_date' => 'GL Date',
        ], $query->limit(1000)->get(), $request);
    }

    private function annualExpenseBreakdown(Request $request, string $title): array
    {
        $year = (int) ($request->input('year') ?: date('Y'));
        $from = $request->input('startDate', "{$year}-01-01");
        $to = $request->input('endDate', "{$year}-12-31");

        $signed = \App\Support\GlBalanceQuery::signedSumExpr('gt');
        $dateCol = 'gt.'.\App\Support\GlBalanceQuery::glDateColumn();

        $data = DB::table('chart_master as cm')
            ->join('chart_types as ct', 'cm.account_type', '=', 'ct.id')
            ->join('chart_class as cc', 'ct.class_id', '=', 'cc.cid')
            ->leftJoin('gl_trans as gt', 'cm.account_code', '=', 'gt.account')
            ->whereIn('cm.account_type', ['10', '11', '12'])
            ->whereBetween($dateCol, [$from, $to])
            ->groupBy('cm.account_code', 'cm.account_name', 'ct.name', 'cc.class_name')
            ->select(
                'cm.account_code as code',
                'cm.account_name as account',
                'ct.name as type',
                'cc.class_name as class',
                DB::raw("{$signed} as amount")
            )
            ->havingRaw('ABS(amount) > 0.001')
            ->orderBy('cm.account_code')
            ->get();

        return $this->pack($title, [
            'code' => 'Code',
            'account' => 'Account',
            'type' => 'Type',
            'class' => 'Class',
            'amount' => 'Amount',
        ], $data, $request);
    }

    private function fixedAssetsValuation(Request $request, string $title): array
    {
        $faFlag = 4;
        $asAt = $request->input('endDate', $request->input('asAtDate', now()->toDateString()));
        $classFilter = $request->input('fixedAssetsClass', $request->input('faClass'));
        $locFilter = $request->input('fixedAssetsLocation', $request->input('location'));

        $query = DB::table('stock_master as sm')
            ->leftJoin('stock_fa_class as fc', 'sm.fa_class_id', '=', 'fc.fa_class_id');

        $hasDep = \Illuminate\Support\Facades\Schema::hasTable('fa_depreciation_lines');
        if ($hasDep) {
            $depSub = DB::table('fa_depreciation_lines')
                ->select('stock_id', DB::raw('SUM(amount) as total_dep'))
                ->groupBy('stock_id');
            $query->leftJoinSub($depSub, 'dep', 'sm.stock_id', '=', 'dep.stock_id');
        }
        $depExpr = $hasDep ? 'COALESCE(dep.total_dep, 0)' : '0';

        $query
            ->where('sm.mb_flag', $faFlag)
            ->where('sm.inactive', 0)
            ->select(
                'sm.stock_id as code',
                'sm.description as name',
                DB::raw('COALESCE(fc.description, "") as class'),
                DB::raw('COALESCE(sm.purchase_cost, sm.material_cost, 0) as cost'),
                DB::raw("{$depExpr} as depreciation"),
                DB::raw("GREATEST(COALESCE(sm.purchase_cost, sm.material_cost, 0) - {$depExpr}, 0) as book_value")
            )
            ->orderBy('sm.stock_id');

        if ($classFilter && $classFilter !== 'NoFilter') {
            $query->where('sm.fa_class_id', $classFilter);
        }

        return $this->pack($title, [
            'code' => 'Asset ID',
            'name' => 'Description',
            'class' => 'Class',
            'cost' => 'Cost',
            'depreciation' => 'Depreciation',
            'book_value' => 'Book Value',
        ], $query->get(), $request, 'As at: '.$asAt);
    }

    private function inventoryValuation(Request $request, string $title): array
    {
        $data = DB::table('stock_master as sm')
            ->joinSub(
                DB::table('stock_moves')
                    ->select('stock_id', DB::raw('SUM(qty) as qty'))
                    ->groupBy('stock_id'),
                'mv',
                'sm.stock_id',
                '=',
                'mv.stock_id'
            )
            ->select(
                'sm.stock_id as code',
                'sm.description as name',
                'mv.qty',
                'sm.material_cost as unit_cost',
                DB::raw('mv.qty * sm.material_cost as value')
            )
            ->orderBy('sm.stock_id')
            ->get();

        return $this->pack($title, [
            'code' => 'Item',
            'name' => 'Description',
            'qty' => 'Qty',
            'unit_cost' => 'Unit Cost',
            'value' => 'Value',
        ], $data, $request);
    }

    private function debtorTransReport(Request $request, string $title, array $types, string $label): array
    {
        $query = DB::table('debtor_trans as t')
            ->join('debtors_master as d', 't.debtor_no', '=', 'd.debtor_no')
            ->whereIn('t.trans_type', $types)
            ->select(
                't.reference',
                't.tran_date as date',
                'd.name as customer',
                't.ov_amount as amount'
            )
            ->orderByDesc('t.tran_date');

        if ($request->filled('startDate')) {
            $query->where('t.tran_date', '>=', $request->input('startDate'));
        }
        if ($request->filled('endDate')) {
            $query->where('t.tran_date', '<=', $request->input('endDate'));
        }

        return $this->pack($label, [
            'date' => 'Date',
            'reference' => 'Reference',
            'customer' => 'Customer',
            'amount' => 'Amount',
        ], $query->limit(500)->get(), $request);
    }

    private function suppTransReport(Request $request, string $title, array $types, string $label): array
    {
        $query = DB::table('supp_trans as t')
            ->join('suppliers as s', 't.supplier_id', '=', 's.supplier_id')
            ->whereIn('t.trans_type', $types)
            ->select(
                't.reference',
                't.trans_date as date',
                's.supp_name as supplier',
                't.ov_amount as amount'
            )
            ->orderByDesc('t.trans_date');

        if ($request->filled('startDate')) {
            $query->where('t.trans_date', '>=', $request->input('startDate'));
        }
        if ($request->filled('endDate')) {
            $query->where('t.trans_date', '<=', $request->input('endDate'));
        }

        return $this->pack($label, [
            'date' => 'Date',
            'reference' => 'Reference',
            'supplier' => 'Supplier',
            'amount' => 'Amount',
        ], $query->limit(500)->get(), $request);
    }

    private function fallback(Request $request, string $title, string $reportKey): array
    {
        $module = $request->input('module');
        if (is_string($module) && $module !== '') {
            return $this->moduleSnapshot($request, $title, $module);
        }

        $data = $this->tryGenericList($reportKey, $request);
        if ($data->isNotEmpty()) {
            $first = (array) $data->first();
            $headers = [];
            foreach (array_keys($first) as $field) {
                $headers[$field] = Str::title(str_replace('_', ' ', $field));
            }
            return $this->pack($title, $headers, $data, $request);
        }

        return array_merge([
            'title' => $title,
            'subtitle' => null,
            'headers' => [],
            'rows' => [],
            'parameters' => $this->flatParams($request),
        ], [
            'companyHeader' => CompanyReportHeader::forReports(),
        ]);
    }

    private function moduleSnapshot(Request $request, string $title, string $module): array
    {
        $module = strtolower(trim($module));
        $startDate = $request->input('startDate');
        $endDate = $request->input('endDate');

        return match ($module) {
            'sales' => $this->pack($title, [
                'date' => 'Date',
                'reference' => 'Reference',
                'customer' => 'Customer',
                'amount' => 'Amount',
                'type' => 'Type',
            ], $this->salesModuleData($startDate, $endDate), $request, $this->periodSubtitle($startDate, $endDate)),

            'purchases', 'purchase' => $this->pack($title, [
                'date' => 'Date',
                'reference' => 'Reference',
                'supplier' => 'Supplier',
                'amount' => 'Amount',
                'type' => 'Type',
            ], $this->purchasesModuleData($startDate, $endDate), $request, $this->periodSubtitle($startDate, $endDate)),

            'items' => $this->pack($title, [
                'stock_id' => 'Item Code',
                'description' => 'Description',
                'category' => 'Category',
                'unit_cost' => 'Unit Cost',
                'inactive' => 'Inactive',
            ], $this->itemsModuleData(), $request),

            'inventory' => $this->pack($title, [
                'date' => 'Date',
                'stock_id' => 'Item',
                'loc_code' => 'Location',
                'qty' => 'Quantity',
                'price' => 'Price',
            ], $this->inventoryModuleData($startDate, $endDate), $request, $this->periodSubtitle($startDate, $endDate)),

            'manufacturing' => $this->pack($title, [
                'id' => 'Workorder #',
                'stock_id' => 'Item',
                'loc_code' => 'Location',
                'required_by' => 'Required By',
                'quantity' => 'Quantity',
                'released_date' => 'Released',
            ], $this->manufacturingModuleData(), $request),

            'fixed-assets', 'fixedassets' => $this->fixedAssetsValuation($request, $title),

            'dimensions' => $this->pack($title, [
                'reference' => 'Reference',
                'name' => 'Name',
                'type' => 'Type',
                'start_date' => 'Start Date',
                'date_required_by' => 'Required By',
            ], $this->dimensionsModuleData($startDate, $endDate), $request, $this->periodSubtitle($startDate, $endDate)),

            'banking' => $this->pack($title, [
                'date' => 'Date',
                'reference' => 'Reference',
                'bank' => 'Bank Account',
                'amount' => 'Amount',
                'type' => 'Type',
            ], $this->bankingModuleData($startDate, $endDate), $request, $this->periodSubtitle($startDate, $endDate)),

            'general-ledger', 'generalledger', 'gl' => $this->pack($title, [
                'tran_date' => 'Date',
                'reference' => 'Reference',
                'account' => 'Account',
                'memo_' => 'Memo',
                'amount' => 'Amount',
            ], $this->generalLedgerModuleData($startDate, $endDate), $request, $this->periodSubtitle($startDate, $endDate)),

            default => $this->pack($title, [
                'message' => 'Message',
            ], collect([['message' => 'Unknown module key: '.$module]]), $request),
        };
    }

    private function periodSubtitle(?string $startDate, ?string $endDate): ?string
    {
        if ($startDate && $endDate) {
            return "{$startDate} to {$endDate}";
        }
        if ($startDate) {
            return "From {$startDate}";
        }
        if ($endDate) {
            return "Up to {$endDate}";
        }
        return null;
    }

    private function salesModuleData(?string $startDate, ?string $endDate): Collection
    {
        $query = DB::table('debtor_trans as t')
            ->leftJoin('debtors_master as d', 't.debtor_no', '=', 'd.debtor_no')
            ->leftJoin('trans_types as tt', 't.trans_type', '=', 'tt.trans_type')
            ->select(
                't.tran_date as date',
                't.reference',
                DB::raw('COALESCE(d.name, "") as customer'),
                DB::raw('COALESCE(t.ov_amount + t.ov_gst + t.ov_freight + t.ov_freight_tax + t.ov_discount, 0) as amount'),
                DB::raw('COALESCE(tt.description, CAST(t.trans_type AS CHAR)) as type')
            )
            ->orderByDesc('t.tran_date');

        if ($startDate) {
            $query->where('t.tran_date', '>=', $startDate);
        }
        if ($endDate) {
            $query->where('t.tran_date', '<=', $endDate);
        }

        return $query->limit(1000)->get();
    }

    private function purchasesModuleData(?string $startDate, ?string $endDate): Collection
    {
        $query = DB::table('supp_trans as t')
            ->leftJoin('suppliers as s', 't.supplier_id', '=', 's.supplier_id')
            ->leftJoin('trans_types as tt', 't.trans_type', '=', 'tt.trans_type')
            ->select(
                't.trans_date as date',
                't.reference',
                DB::raw('COALESCE(s.supp_name, "") as supplier'),
                DB::raw('COALESCE(t.ov_amount + t.ov_gst + t.ov_discount, 0) as amount'),
                DB::raw('COALESCE(tt.description, CAST(t.trans_type AS CHAR)) as type')
            )
            ->orderByDesc('t.trans_date');

        if ($startDate) {
            $query->where('t.trans_date', '>=', $startDate);
        }
        if ($endDate) {
            $query->where('t.trans_date', '<=', $endDate);
        }

        return $query->limit(1000)->get();
    }

    private function itemsModuleData(): Collection
    {
        return DB::table('stock_master as sm')
            ->select(
                'sm.stock_id',
                'sm.description',
                DB::raw('COALESCE(sm.category_id, "") as category'),
                DB::raw('COALESCE(sm.material_cost, 0) as unit_cost'),
                'sm.inactive'
            )
            ->orderBy('sm.stock_id')
            ->limit(1000)
            ->get();
    }

    private function inventoryModuleData(?string $startDate, ?string $endDate): Collection
    {
        $query = DB::table('stock_moves as m')
            ->select('m.tran_date as date', 'm.stock_id', 'm.loc_code', 'm.qty', 'm.price')
            ->orderByDesc('m.tran_date');

        if ($startDate) {
            $query->where('m.tran_date', '>=', $startDate);
        }
        if ($endDate) {
            $query->where('m.tran_date', '<=', $endDate);
        }

        return $query->limit(1000)->get();
    }

    private function manufacturingModuleData(): Collection
    {
        return DB::table('workorders')
            ->select('id', 'stock_id', 'loc_code', 'required_by', 'quantity', 'released_date')
            ->orderByDesc('id')
            ->limit(1000)
            ->get();
    }

    private function dimensionsModuleData(?string $startDate, ?string $endDate): Collection
    {
        $query = DB::table('dimensions')
            ->select('reference', 'name', 'type', 'start_date', 'date_required_by')
            ->orderByDesc('start_date');

        if ($startDate) {
            $query->whereDate('start_date', '>=', $startDate);
        }
        if ($endDate) {
            $query->whereDate('start_date', '<=', $endDate);
        }

        return $query->limit(1000)->get();
    }

    private function bankingModuleData(?string $startDate, ?string $endDate): Collection
    {
        $query = DB::table('bank_trans as bt')
            ->leftJoin('bank_accounts as ba', 'bt.bank_act', '=', 'ba.id')
            ->leftJoin('trans_types as tt', 'bt.type', '=', 'tt.trans_type')
            ->select(
                'bt.trans_date as date',
                'bt.ref as reference',
                DB::raw('COALESCE(ba.bank_account_name, "") as bank'),
                'bt.amount',
                DB::raw('COALESCE(tt.description, CAST(bt.type AS CHAR)) as type')
            )
            ->orderByDesc('bt.trans_date');

        if ($startDate) {
            $query->where('bt.trans_date', '>=', $startDate);
        }
        if ($endDate) {
            $query->where('bt.trans_date', '<=', $endDate);
        }

        return $query->limit(1000)->get();
    }

    private function generalLedgerModuleData(?string $startDate, ?string $endDate): Collection
    {
        $dateCol = \App\Support\GlBalanceQuery::glDateColumn();
        $query = DB::table('gl_trans as gt')
            ->select('gt.'.$dateCol.' as tran_date', 'gt.reference', 'gt.account', 'gt.memo_', 'gt.amount')
            ->orderByDesc('gt.'.$dateCol);

        if ($startDate) {
            $query->where('gt.'.$dateCol, '>=', $startDate);
        }
        if ($endDate) {
            $query->where('gt.'.$dateCol, '<=', $endDate);
        }

        return $query->limit(1000)->get();
    }

    private function tryGenericList(string $reportKey, Request $request): Collection
    {
        if (str_contains($reportKey, 'supplier') || str_contains($reportKey, 'purchase')) {
            return DB::table('supp_trans')->orderByDesc('trans_date')->limit(100)->get();
        }
        if (str_contains($reportKey, 'inventory') || str_contains($reportKey, 'stock')) {
            return DB::table('stock_master')->orderBy('stock_id')->limit(100)->get();
        }
        if (str_contains($reportKey, 'work') || str_contains($reportKey, 'manufacturing')) {
            return DB::table('workorders')->orderByDesc('id')->limit(100)->get();
        }
        if (str_contains($reportKey, 'fixed-asset')) {
            return DB::table('stock_master')->where('mb_flag', 4)->limit(100)->get();
        }

        return collect();
    }
}
