<?php

namespace Database\Seeders;

use App\DTOs\StockChangeData;
use App\Enums\StockMovementType;
use App\Enums\StockSource;
use App\Models\Product;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(StockService $stock): void
    {
        $ownerId = User::where('email', 'superadmin@example.com')->value('id');

        $products = [
            [
                'name' => 'قفازات طبية (علبة 100)', 'barcode' => '6291000000011',
                'cost_price_usd' => 3.00, 'wholesale_price_usd' => 4.00, 'retail_price_usd' => 5.50,
            ],
            [
                'name' => 'جهاز قياس ضغط', 'barcode' => '6291000000028',
                'cost_price_usd' => 15.00, 'wholesale_price_usd' => 20.00, 'retail_price_usd' => 28.00,
            ],
            [
                'name' => 'كمامات طبية (علبة 50)', 'barcode' => null,
                'cost_price_usd' => 1.50, 'wholesale_price_usd' => 2.20, 'retail_price_usd' => 3.00,
            ],
        ];

        foreach ($products as $data) {
            $match = $data['barcode'] ? ['barcode' => $data['barcode']] : ['name' => $data['name']];

            $product = Product::updateOrCreate($match, $data + ['min_stock_alert' => 5]);

            if ($product->wasRecentlyCreated) {
                $stock->apply(new StockChangeData(
                    productId: $product->id,
                    quantity: 50,
                    type: StockMovementType::Purchase,
                    source: StockSource::Manual,
                    userId: $ownerId,
                    note: 'رصيد افتتاحي',
                ));
            }
        }
    }
}