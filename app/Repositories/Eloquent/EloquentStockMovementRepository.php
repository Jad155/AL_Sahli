<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\StockMovementRepositoryInterface;
use App\Models\StockMovement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class EloquentStockMovementRepository implements StockMovementRepositoryInterface
{
    public function create(array $attributes): StockMovement
    {
        return StockMovement::create($attributes);
    }

    public function paginate(?int $productId, int $perPage): LengthAwarePaginator
    {
        return StockMovement::query()
            ->with(['product:id,name,stock_quantity', 'user:id,name'])
            ->when($productId, fn ($q, $id) => $q->where('product_id', $id))
            ->latest('id')
            ->paginate($perPage);
    }
}