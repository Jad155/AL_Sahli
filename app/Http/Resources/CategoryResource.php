<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Category */
class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key, // مفتاح ثابت للفئات الأساسية (human, labs, ...)، null للفئات المضافة
            'name' => $this->name,
            'type' => $this->parent_id === null ? 'category' : 'subcategory',
            'parent_id' => $this->parent_id,
            'parent' => $this->whenLoaded('parent', fn () => $this->parent ? [
                'id' => $this->parent->id,
                'key' => $this->parent->key,
                'name' => $this->parent->name,
            ] : null),
            'description' => $this->description,
            // التصنيف الفرعي بياخد أسماء الفئة الرئيسية
            ...$this->priceLabels(),
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
            'products_count' => $this->whenCounted('products'),
            'subcategories' => self::collection($this->whenLoaded('children')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
