<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class CategoryScope
{
    /** السطور يلي منتجها من هالفئات (حتى لو المنتج انحذف بعدين) */
    public static function products(Builder $query, array $categoryIds): Builder
    {
        return $query->whereIn('product_id', DB::table('products')->select('id')->whereIn('category_id', $categoryIds));
    }
}
