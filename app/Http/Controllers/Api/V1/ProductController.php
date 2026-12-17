<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessException;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\IdentifyProductRequest;
use App\Http\Requests\SaveProductRequest;
use App\Http\Requests\SearchProductsRequest;
use App\Http\Resources\ProductMatchResource;
use App\Http\Resources\ProductResource;
use App\Http\Resources\ProductSuggestionResource;
use App\Models\Product;
use App\Services\ProductLookupService;
use App\Services\ProductService;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductService $service,
        private readonly ProductLookupService $lookup,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::paginated($this->service->list([
            'search' => $request->query('search'),
            'category_id' => $request->query('category_id'),
            'manufacturer' => $request->query('manufacturer'),
            'low_stock' => $request->boolean('low_stock'),
            // الوركر بيشوف المنتجات الفعّالة بس
            'active_only' => $request->user()->role === UserRole::Worker || $request->boolean('active_only'),
        ], $this->perPage($request)), ProductResource::class);
    }

    /** بحث فوري أثناء الكتابة (اسم / رمز / باركود / شركة) - قائمة بدون صفحات */
    public function search(SearchProductsRequest $request): JsonResponse
    {
        $products = $this->service->search($request->term(), [
            'category_id' => $request->validated('category_id'),
            'active_only' => $request->user()->role === UserRole::Worker,
        ], $request->limit());

        return ApiResponse::success(ProductSuggestionResource::collection($products), ApiResponse::MSG_FETCHED);
    }

    public function show(Product $product): JsonResponse
    {
        return ApiResponse::success(ProductResource::make($this->service->show($product)), ApiResponse::MSG_FETCHED);
    }

    public function byBarcode(string $barcode): JsonResponse
    {
        return ApiResponse::success(ProductResource::make($this->service->findByBarcode($barcode)), ApiResponse::MSG_FETCHED);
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
            default => throw new BusinessException('لم يتم العثور على المنتج في قاعدة البيانات.', ErrorCode::PRODUCT_NOT_FOUND, 404),
        };
    }

    public function store(SaveProductRequest $request): JsonResponse
    {
        $product = $this->service->create($request->toDto(), $request->user()->id);

        return ApiResponse::success(ProductResource::make($product), ApiResponse::MSG_CREATED, 201);
    }

    public function update(SaveProductRequest $request, Product $product): JsonResponse
    {
        return ApiResponse::success(ProductResource::make($this->service->update($product, $request->toDto())), ApiResponse::MSG_UPDATED);
    }

    public function destroy(Product $product): JsonResponse
    {
        $this->service->delete($product);

        return ApiResponse::success(null, 'تم حذف المنتج بنجاح.');
    }
}
