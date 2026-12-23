<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ArrangeProductImagesRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\ProductImageService;
use App\Services\ProductService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class ProductImageController extends Controller
{
    public function __construct(
        private readonly ProductImageService $images,
        private readonly ProductService $products,
    ) {}

    /** ترتيب الصور و/أو تغيير الأساسية */
    public function update(ArrangeProductImagesRequest $request, Product $product): JsonResponse
    {
        $product = $this->images->arrange($product, $request->order(), $request->primaryId());

        return ApiResponse::success(ProductResource::make($this->products->show($product)), ApiResponse::MSG_UPDATED);
    }

    public function destroy(Product $product, ProductImage $image): JsonResponse
    {
        $product = $this->images->delete($product, $image);

        return ApiResponse::success(ProductResource::make($this->products->show($product)), 'تم حذف الصورة.');
    }
}
