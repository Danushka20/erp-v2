<?php

namespace App\Repositories\All\Dimension;

use App\Models\Dimension;
use App\Repositories\Base\BaseRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DimensionRepository extends BaseRepository implements DimensionInterface
{
    public function __construct(Dimension $model)
    {
        parent::__construct($model);
    }

    public function search(array $filters): Collection
    {
        $query = $this->model->newQuery()->with('tag');

        if (!empty($filters['reference'])) {
            $query->where('reference', 'like', '%' . $filters['reference'] . '%');
        }

        if (!empty($filters['type'])) {
            $query->where('type', (int) $filters['type']);
        }

        if (!empty($filters['fromDate'])) {
            $query->whereDate('start_date', '>=', $filters['fromDate']);
        }

        if (!empty($filters['toDate'])) {
            $query->whereDate('start_date', '<=', $filters['toDate']);
        }

        if (!empty($filters['onlyOpen'])) {
            $query->where('closed', false);
        }

        if (!empty($filters['onlyOverdue'])) {
            $query->where('closed', false)
                ->whereNotNull('date_required_by')
                ->whereDate('date_required_by', '<', now()->toDateString());
        }

        if (!empty($filters['outstandingOnly'])) {
            $query->where('closed', false);
        }

        $rows = $query->orderByDesc('start_date')->orderByDesc('id')->get();

        return $rows->map(function (Dimension $dim) {
            $balance = (float) DB::table('debtor_trans')
                ->where('dimension_id', $dim->id)
                ->sum('ov_amount');

            $balance += (float) DB::table('bank_trans')
                ->where('dimension_id', $dim->id)
                ->sum('amount');

            $dim->setAttribute('balance', round($balance, 2));
            return $dim;
        });
    }
}
