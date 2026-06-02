<?php

namespace App\Repositories\All\Dimension;

use App\Repositories\Base\EloquentRepositoryInterface;
use Illuminate\Support\Collection;

interface DimensionInterface extends EloquentRepositoryInterface
{
    public function search(array $filters): Collection;
}
