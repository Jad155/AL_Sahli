<?php

namespace App\Services;

use App\Support\ErrorCode;
use App\Exceptions\BusinessException;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\StockMovementRepositoryInterface;
use App\DTOs\StockChangeData;
use App\Models\StockMovement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\ConnectionInterface;

/**
 * الطريقة الوحيدة المعتمدة لتغيير المخزون (يدوي، فواتير، ولاحقاً الذكاء الاصطناعي).
 */
class StockService
{
    public function __construct(
        private readonly ProductRepositoryInterface $products,
        private readonly StockMovementRepositoryInterface $movements,
        private readonly ConnectionInterface $db,
        private readonly CategoryFilter $categories,
    ) {}

    public function apply(StockChangeData $data): StockMovement
    {
        return $this->db->transaction(function () use ($data) {
            $product = $this->products->findForUpdate($data->productId);

            if ($product->stock_quantity + $data->quantity < 0) {
                $available = trim("{$product->stock_quantity} {$product->baseUnit()?->unit->name}");

                throw new BusinessException(
                    "المخزون غير كافٍ للمنتج «{$product->name}» (المتاح: {$available}).",
                    ErrorCode::INSUFFICIENT_STOCK,
                    422,
                    ['quantity' => ["المتاح: {$available}"]],
                );
            }

            $this->products->changeStock($product, $data->quantity);

            return $this->movements->create([
                'product_id' => $product->id,
                'user_id' => $data->userId,
                'invoice_id' => $data->invoiceId,
                'purchase_invoice_id' => $data->purchaseInvoiceId,
                'quantity' => $data->quantity,
                'type' => $data->type,
                'source' => $data->source,
                'note' => $data->note,
            ]);
        });
    }

    public function history(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->movements->paginate($this->categories->resolve($filters), $perPage);
    }
}