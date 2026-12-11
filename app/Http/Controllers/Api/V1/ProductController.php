<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\IdentifyProductRequest;
use App\Http\Requests\SaveProductRequest;
use App\Http\Resources\ProductMatchResource;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\ProductLookupService;
use App\Services\ProductService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductService $service,
        private readonly ProductLookupService $lookup,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return ProductResource::collection($this->service->list([
            'search' => $request->query('search'),
            'category_id' => $request->query('category_id'),
            'manufacturer' => $request->query('manufacturer'),
            'low_stock' => $request->boolean('low_stock'),
            // الوركر بيشوف المنتجات الفعّالة بس
            'active_only' => $request->user()->role === UserRole::Worker || $request->boolean('active_only'),
        ], $this->perPage($request)));
    }

    public function show(Product $product): ProductResource
    {
        return ProductResource::make($this->service->show($product));
    }

    public function byBarcode(string $barcode): ProductResource
    {
        return ProductResource::make($this->service->findByBarcode($barcode));
    }

    /** البحث عن منتج بالصورة (ذكاء اصطناعي) أو بالباركود - لا يغيّر المخزون */
    public function identify(IdentifyProductRequest $request): JsonResponse
    {
        $match = $this->lookup->identify($request->file('image'), $request->barcode());
        $data = ProductMatchResource::make($match);
        $threshold = (float) config('ai.auto_add_confidence');

        return match (true) {
            $match->isConfident($threshold) => ApiResponse::success($data, "تم العثور على المنتج «{$match->product->name}»."),
            $match->found() || $match->hasCandidates() => ApiResponse::success(
                $data, 'لم نتأكد تماماً من المنتج، تحقق من المنتج المقترح والمرشحين.'
            ),
            default => ApiResponse::error('لم يتم العثور على المنتج في قاعدة البيانات.', 404, $data->resolve($request)),
        };
    }

    public function store(SaveProductRequest $request): JsonResponse
    {
        $product = $this->service->create($request->toDto(), $request->user()->id);

        return ProductResource::make($product)->response()->setStatusCode(201);
    }

    public function update(SaveProductRequest $request, Product $product): ProductResource
    {
        return ProductResource::make($this->service->update($product, $request->toDto()));
    }

    public function destroy(Product $product): JsonResponse
    {
        $this->service->delete($product);

        return ApiResponse::success(null, 'تم حذف المنتج بنجاح.');
    }
}
