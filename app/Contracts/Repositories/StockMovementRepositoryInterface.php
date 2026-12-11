<?php

namespace App\Contracts\Repositories;

use App\Models\StockMovement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface StockMovementRepositoryInterface
{
    public function create(array $attributes): StockMovement;

    public function paginate(?int $productId, int $perPage): LengthAwarePaginator;
}