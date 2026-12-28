<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\StockMovementRepositoryInterface;
use App\Models\StockMovement;
use App\Support\BusinessTime;
use App\Support\CategoryScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class EloquentStockMovementRepository implements StockMovementRepositoryInterface
{
    public function create(array $attributes): StockMovement
    {
        return StockMovement::create($attributes);
    }

    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        return StockMovement::query()
            ->with(['product:id,name,stock_quantity', 'user:id,name'])
            ->when($filters['product_id'] ?? null, fn ($q, $v) => $q->where('product_id', $v))
            ->when($filters['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($filters['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($filters['category_ids'] ?? null, fn ($q, $ids) => CategoryScope::products($q, $ids))
            ->tap(fn ($q) => BusinessTime::filter($q, 'created_at', $filters))
            ->latest('id')
            ->paginate($perPage);
    }
}