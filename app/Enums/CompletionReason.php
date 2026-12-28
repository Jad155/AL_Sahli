<?php

namespace App\Enums;

/** ليش المنتج "بحاجة لإكمال" */
enum CompletionReason: string
{
    case MissingPrices = 'missing_prices';           // واحد من السعرين ناقص
    case CostMissing = 'cost_missing';               // بلا تكلفة (للسوبر أدمن بس)
    case NoImages = 'no_images';
    case NoDescription = 'no_description';
    case OutOfStock = 'out_of_stock';
    case GeneralSubcategory = 'general_subcategory'; // بتصنيف فرعي اسمه بينتهي بكلمة "عام"

    /** @return list<self> الأدمن ما بيشوف التكلفة، فما منقلو إنها ناقصة */
    public static function visibleTo(UserRole $role): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $reason) => $reason !== self::CostMissing || $role->canViewCostPrice(),
        ));
    }
}
