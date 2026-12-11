<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Services\CategoryService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CategoryController extends Controller
{
    public function __construct(
        private readonly CategoryService $service,
    ) {}

    /**
     * ?tree=1  => الفئات الرئيسية مع تصنيفاتها
     * ?parent_id=3 => تصنيفات فئة معينة، ?parent_id=0 => الفئات الرئيسية بس
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $activeOnly = $request->user()->role === UserRole::Worker || $request->boolean('active_only');

        if ($request->boolean('tree')) {
            return CategoryResource::collection($this->service->tree($activeOnly));
        }

        $filters = ['search' => $request->query('search'), 'active_only' => $activeOnly];

        if ($request->has('parent_id')) {
            $filters['parent_id'] = $request->integer('parent_id') ?: null;
        }

        return CategoryResource::collection($this->service->list($filters));
    }

    public function show(Category $category): CategoryResource
    {
        return CategoryResource::make($this->service->show($category));
    }

    public function store(SaveCategoryRequest $request): JsonResponse
    {
        return CategoryResource::make($this->service->create($request->toDto()))
            ->response()
            ->setStatusCode(201);
    }

    public function update(SaveCategoryRequest $request, Category $category): CategoryResource
    {
        return CategoryResource::make($this->service->update($category, $request->toDto()));
    }

    public function destroy(Category $category): JsonResponse
    {
        $this->service->delete($category);

        return ApiResponse::success(null, 'تم حذف الفئة بنجاح.');
    }
}
