<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class GlTransHelper
{
    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    public static function insertLines(array $lines): void
    {
        if ($lines === [] || ! Schema::hasTable('gl_trans')) {
            return;
        }

        $normalized = array_map([self::class, 'normalizeLine'], $lines);
        DB::table('gl_trans')->insert($normalized);
    }

    public static function alreadyPosted(int $transType, int $typeNo, ?string $account = null): bool
    {
        if (! Schema::hasTable('gl_trans')) {
            return false;
        }

        $query = DB::table('gl_trans')
            ->where('type', (string) $transType);

        if (Schema::hasColumn('gl_trans', 'type_no')) {
            $query->where('type_no', $typeNo);
        } else {
            $query->where('reference', 'like', '%'.$typeNo.'%');
        }

        if ($account !== null && Schema::hasColumn('gl_trans', 'account')) {
            $query->where('account', $account);
        }

        return $query->exists();
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    public static function normalizeLine(array $line): array
    {
        $debit = (float) ($line['debit'] ?? 0);
        $credit = (float) ($line['credit'] ?? 0);
        $date = $line['date'] ?? $line['tran_date'] ?? now()->toDateString();
        $transType = $line['type'] ?? $line['trans_type'] ?? 0;

        $row = [
            'type' => is_numeric($transType) ? (string) (int) $transType : (string) $transType,
            'reference' => $line['reference'] ?? null,
            'date' => $date,
            'account' => $line['account'] ?? null,
            'dimension' => $line['dimension'] ?? $line['dimension_id'] ?? null,
            'debit' => $debit,
            'credit' => $credit,
            'memo' => $line['memo'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if (Schema::hasColumn('gl_trans', 'tran_date')) {
            $row['tran_date'] = $date;
        }
        if (Schema::hasColumn('gl_trans', 'amount')) {
            $row['amount'] = $debit > 0 ? $debit : -$credit;
        }
        if (Schema::hasColumn('gl_trans', 'type_no') && isset($line['type_no'])) {
            $row['type_no'] = (int) $line['type_no'];
        }
        if (Schema::hasColumn('gl_trans', 'person_type_id') && isset($line['person_type_id'])) {
            $row['person_type_id'] = $line['person_type_id'];
        }
        if (Schema::hasColumn('gl_trans', 'person_id') && isset($line['person_id'])) {
            $row['person_id'] = $line['person_id'];
        }

        if (self::usesNumericId()) {
            return $row;
        }

        $row['id'] = $line['id'] ?? Str::uuid()->toString();

        return $row;
    }

    public static function usesNumericId(): bool
    {
        if (! Schema::hasTable('gl_trans') || ! Schema::hasColumn('gl_trans', 'id')) {
            return true;
        }

        try {
            $type = Schema::getColumnType('gl_trans', 'id');

            return in_array($type, ['bigint', 'integer', 'int'], true);
        } catch (\Throwable) {
            return true;
        }
    }
}
