<?php

namespace App\Services\FixedAssets;

use App\Models\FaDepreciationBatch;
use App\Models\FaDepreciationLine;
use App\Models\Journal;
use App\Models\StockMaster;
use Carbon\Carbon;
use App\Support\GlTransHelper;
use Illuminate\Support\Facades\DB;

class FaDepreciationService
{
    public const JOURNAL_TYPE = 0;
    public const FA_MB_FLAG = 4;

    public function preview(string $periodDate): array
    {
        $period = Carbon::parse($periodDate);
        $periodKey = $period->format('Y-m');
        $periodsPerYear = $this->periodsPerYear();

        $assets = StockMaster::query()
            ->where('mb_flag', self::FA_MB_FLAG)
            ->where('inactive', 0)
            ->orderBy('stock_id')
            ->get();

        $lines = [];
        foreach ($assets as $asset) {
            $line = $this->buildPreviewLine($asset, $period, $periodKey, $periodsPerYear);
            if ($line !== null) {
                $lines[] = $line;
            }
        }

        return [
            'period_date' => $period->toDateString(),
            'period_key' => $periodKey,
            'periods_per_year' => $periodsPerYear,
            'lines' => $lines,
            'total_amount' => round(array_sum(array_column($lines, 'depreciation_amount')), 2),
            'asset_count' => count($lines),
        ];
    }

    public function process(string $periodDate, ?string $reference = null, ?array $stockIds = null): array
    {
        $preview = $this->preview($periodDate);
        $lines = collect($preview['lines']);

        if ($stockIds !== null && count($stockIds) > 0) {
            $allowed = array_map('strval', $stockIds);
            $lines = $lines->filter(fn ($l) => in_array((string) $l['stock_id'], $allowed, true));
        }

        $lines = $lines->filter(fn ($l) => !$l['already_posted'] && (float) $l['depreciation_amount'] > 0);

        if ($lines->isEmpty()) {
            return [
                'message' => 'No assets to depreciate for this period.',
                'batch' => null,
                'lines' => [],
            ];
        }

        $period = Carbon::parse($periodDate);
        $periodKey = $period->format('Y-m');
        $ref = $reference ?: $this->nextReference($period);

        return DB::transaction(function () use ($lines, $period, $periodKey, $ref) {
            $batch = FaDepreciationBatch::create([
                'reference' => $ref,
                'period_date' => $period->toDateString(),
                'assets_count' => $lines->count(),
                'total_amount' => round($lines->sum('depreciation_amount'), 2),
            ]);

            $nextTransNo = $this->nextJournalTransNo();
            $processed = [];

            foreach ($lines as $row) {
                $transNo = $nextTransNo++;
                $amount = round((float) $row['depreciation_amount'], 2);

                FaDepreciationLine::create([
                    'batch_id' => $batch->id,
                    'stock_id' => $row['stock_id'],
                    'trans_no' => $transNo,
                    'tran_date' => $period->toDateString(),
                    'amount' => $amount,
                    'expense_account' => $row['expense_account'],
                    'accumulated_account' => $row['accumulated_account'],
                    'period_key' => $periodKey,
                ]);

                Journal::create([
                    'type' => self::JOURNAL_TYPE,
                    'trans_no' => $transNo,
                    'tran_date' => $period->toDateString(),
                    'reference' => $ref,
                    'amount' => $amount,
                    'rate' => 1,
                ]);

                $this->postGlPair(
                    $ref,
                    $period->toDateString(),
                    self::JOURNAL_TYPE,
                    $transNo,
                    $row['expense_account'],
                    $row['accumulated_account'],
                    $amount,
                    $row['description']
                );

                StockMaster::where('stock_id', $row['stock_id'])->update([
                    'depreciation_date' => $period->toDateString(),
                ]);

                $processed[] = array_merge($row, [
                    'trans_no' => $transNo,
                    'batch_id' => $batch->id,
                ]);
            }

            return [
                'message' => 'Depreciation processed successfully.',
                'batch' => $batch->fresh(),
                'lines' => $processed,
                'reference' => $ref,
                'total_amount' => $batch->total_amount,
            ];
        });
    }

    private function buildPreviewLine(StockMaster $asset, Carbon $period, string $periodKey, int $periodsPerYear): ?array
    {
        $start = $asset->depreciation_start
            ? Carbon::parse($asset->depreciation_start)
            : null;

        if ($start && $start->gt($period)) {
            return null;
        }

        $assetCost = (float) $asset->purchase_cost + (float) $asset->material_cost;
        if ($assetCost <= 0) {
            return null;
        }

        $accumulated = (float) FaDepreciationLine::where('stock_id', $asset->stock_id)->sum('amount');
        $bookValue = max(0, $assetCost - $accumulated);

        if ($bookValue <= 0.001) {
            return null;
        }

        $alreadyPosted = FaDepreciationLine::where('stock_id', $asset->stock_id)
            ->where('period_key', $periodKey)
            ->exists();

        $method = strtoupper((string) ($asset->depreciation_method ?? 'S'));
        $rate = (float) $asset->depreciation_rate;
        $factor = (float) ($asset->depreciation_factor ?: 1);

        $amount = $this->calculateDepreciation($method, $assetCost, $bookValue, $accumulated, $rate, $factor, $periodsPerYear);

        if ($alreadyPosted) {
            $amount = 0;
        }

        $amount = round(min($amount, $bookValue), 2);

        return [
            'stock_id' => $asset->stock_id,
            'description' => $asset->description,
            'depreciation_method' => $method,
            'depreciation_rate' => $rate,
            'asset_cost' => round($assetCost, 2),
            'accumulated_depreciation' => round($accumulated, 2),
            'book_value' => round($bookValue, 2),
            'depreciation_amount' => $amount,
            'expense_account' => $asset->cogs_account,
            'accumulated_account' => $asset->adjustment_account,
            'asset_account' => $asset->inventory_account,
            'depreciation_start' => $start?->toDateString(),
            'last_depreciation_date' => $asset->depreciation_date
                ? Carbon::parse($asset->depreciation_date)->toDateString()
                : null,
            'already_posted' => $alreadyPosted,
            'selected' => !$alreadyPosted && $amount > 0,
        ];
    }

    private function calculateDepreciation(
        string $method,
        float $assetCost,
        float $bookValue,
        float $accumulated,
        float $rate,
        float $factor,
        int $periodsPerYear
    ): float {
        if ($periodsPerYear <= 0) {
            $periodsPerYear = 12;
        }

        return match ($method) {
            'D' => $bookValue * ($rate / 100) * $factor / $periodsPerYear,
            'O' => $bookValue,
            'N' => $this->sumOfYearsDigit($assetCost, $accumulated, (int) max(1, round(100 / max($rate, 1)))),
            default => $assetCost * ($rate / 100) / $periodsPerYear,
        };
    }

    private function sumOfYearsDigit(float $cost, float $accumulated, int $lifeYears): float
    {
        if ($lifeYears <= 0) {
            return 0;
        }
        $remainingYears = max(1, $lifeYears - (int) floor($accumulated / max($cost / $lifeYears, 1)));
        $sumDigits = ($lifeYears * ($lifeYears + 1)) / 2;
        if ($sumDigits <= 0) {
            return 0;
        }
        return ($cost * $remainingYears) / $sumDigits / 12;
    }

    private function periodsPerYear(): int
    {
        $pref = DB::table('sys_prefs')->where('name', 'depreciationPeriod')->value('value');
        if ((string) $pref === '2') {
            return 1;
        }
        return 12;
    }

    private function nextReference(Carbon $period): string
    {
        $year = $period->year;
        $existing = FaDepreciationBatch::query()
            ->where('reference', 'like', "%/{$year}")
            ->pluck('reference')
            ->map(function ($ref) {
                if (preg_match('/^(\d+)\//', (string) $ref, $m)) {
                    return (int) $m[1];
                }
                return 0;
            });

        $next = $existing->isEmpty() ? 1 : $existing->max() + 1;

        return str_pad((string) $next, 3, '0', STR_PAD_LEFT) . '/' . $year;
    }

    private function nextJournalTransNo(): int
    {
        $maxLine = FaDepreciationLine::max('trans_no');
        $maxJournal = Journal::where('type', self::JOURNAL_TYPE)->max('trans_no');

        return max((int) $maxLine, (int) $maxJournal, 0) + 1;
    }

    private function postGlPair(
        string $reference,
        string $date,
        int $type,
        int $transNo,
        string $expenseAccount,
        string $accumulatedAccount,
        float $amount,
        string $memo
    ): void {
        if ($amount <= 0 || !$expenseAccount || !$accumulatedAccount) {
            return;
        }

        $typeLabel = (string) $type;
        $exists = DB::table('gl_trans')
            ->where('type', $typeLabel)
            ->where('reference', $reference)
            ->where('account', $expenseAccount)
            ->where('memo', 'like', '%' . $memo . '%')
            ->exists();

        if ($exists) {
            return;
        }

        GlTransHelper::insertLines([
            [
                'type' => $typeLabel,
                'type_no' => $transNo,
                'reference' => $reference,
                'date' => $date,
                'account' => $expenseAccount,
                'debit' => $amount,
                'credit' => 0,
                'memo' => 'Depreciation expense: ' . $memo,
            ],
            [
                'type' => $typeLabel,
                'type_no' => $transNo,
                'reference' => $reference,
                'date' => $date,
                'account' => $accumulatedAccount,
                'debit' => 0,
                'credit' => $amount,
                'memo' => 'Accumulated depreciation: ' . $memo,
            ],
        ]);
    }
}
