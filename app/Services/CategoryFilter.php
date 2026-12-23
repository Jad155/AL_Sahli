<?php

namespace App\Services;

use App\Contracts\Repositories\CategoryRepositoryInterface;

/** فلتر الفئة لكل القوائم: category_key (human, labs, ...) أو category_id => category_ids (الفئة + تصنيفاتها) */
class CategoryFilter
{
    public function __construct(
        private readonly CategoryRepositoryInterface $categories,
    ) {}

    public function resolve(array $filters): array
    {
        if (! empty($filters['category_key'])) {
            // مفتاح مو موجود => ولا نتيجة
            $filters['category_id'] = $this->categories->idByKey((string) $filters['category_key']) ?? -1;
        }

        if (! empty($filters['category_id'])) {
            $filters['category_ids'] = $this->categories->idsWithChildren((int) $filters['category_id']) ?: [-1];
        }

        return $filters;
    }
}
