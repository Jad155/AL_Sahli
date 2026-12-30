<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessException;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkMoveProductsRequest;
use App\Http\Requests\IdentifyProductRequest;
use App\Http\Requests\ImportStockRequest;
use App\Http\Requests\ProductListRequest;
use App\Http\Requests\SaveProductRequest;
use App\Http\Requests\SearchProductsRequest;
use App\Http\Resources\ProductMatchResource;
use App\Http\Resources\ProductResource;
use App\Http\Resources\ProductSuggestionResource;
use App\Models\Category;
use App\Models\Product;
use App\Services\ProductLookupService;
use App\Services\ProductService;
use App\Services\StockImportService;
use App\Support\ApiResponse;
use App\Support\BusinessTime;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductService $service,
        private readonly ProductLookupService $lookup,
    ) {}

    /** شكل المنتج كامل دايماً (ProductResource)، مهما كان الفلتر */
    public function index(ProductListRequest $request): JsonResponse
    {
        return ApiResponse::paginated($this->service->list(
            ['completion_reasons' => $request->completionReasons()] + $request->productFilters(),
            $this->perPage($request)
        ), ProductResource::class);
    }

    /** كم منتج بحاجة لإكمال، وكم واحد لكل سبب (على نفس الفلاتر المبعوتة) */
    public function needsCompletionCounts(ProductListRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->service->needsCompletionCounts($request->productFilters(), $request->user()->role),
            ApiResponse::MSG_FETCHED
        );
    }

    /** بحث فوري أثناء الكتابة (اسم / رمز / باركود / شركة) - قائمة بدون صفحات */
    public function search(SearchProductsRequest $request): JsonResponse
    {
        $products = $this->service->search($request->term(), [
            'category_id' => $request->validated('category_id'),
            'category_key' => $request->validated('category_key'),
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
        return ApiResponse::success(ProductResource::scanned($this->service->findByBarcode($barcode)), ApiResponse::MSG_FETCHED);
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
        $product = $this->service->update($product, $request->toDto());

        // التعديل محفوظ بكل الأحوال، والتنبيه بس إذا انبعتت النصوص
        return ApiResponse::success(ProductResource::make($product)->resolve($request) + [
            'warnings' => $request->has('recognition_texts') ? $this->service->recognitionTextWarnings($product) : [],
        ], ApiResponse::MSG_UPDATED);
    }

    /** نقل منتجات كتير لفئة وحدة */
    public function bulkUpdate(BulkMoveProductsRequest $request): JsonResponse
    {
        $category = Category::query()->findOrFail($request->validated('category_id'));
        $ids = $request->productIds();
        $this->service->moveToCategory($ids, $category->id);

        return ApiResponse::success([
            'updated_count' => count($ids),
            'category' => ['id' => $category->id, 'name' => $category->name],
        ], ApiResponse::MSG_UPDATED);
    }

    /** ملف إكسل بكل المنتجات ونصوص التعرّف. بيرجع من products/import بعد التعديل */
    public function export(): Response
    {
        return ApiResponse::xlsx($this->service->export(), 'products-'.BusinessTime::today().'.xlsx');
    }

    /** استيراد الكميات والتكلفة ونصوص التعرّف من إكسل. بدون dry_run=0 بيرجّع معاينة بس */
    public function import(ImportStockRequest $request, StockImportService $importer): JsonResponse
    {
        $file = $request->file('file');
        $result = $importer->import($file->getRealPath(), $file->getClientOriginalName(), $request->isDryRun(), $request->user()->id);

        return ApiResponse::success($result, $result['dry_run'] ? 'هذه معاينة فقط، ولم يُحفظ أي تغيير.' : 'تم استيراد الملف.');
    }

    public function destroy(Product $product): JsonResponse
    {
        $this->service->delete($product);

        return ApiResponse::success(null, 'تم حذف المنتج بنجاح.');
    }
}
