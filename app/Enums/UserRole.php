<?php

namespace App\Enums;

enum UserRole: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';   // الريسبشن
    case Worker = 'worker'; // البائع (وركر)

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'سوبر أدمن',
            self::Admin => 'أدمن (ريسبشن)',
            self::Worker => 'وركر (بائع)',
        };
    }

    public function canManageExchangeRate(): bool
    {
        return $this !== self::Worker;
    }

    /** إضافة فئة رئيسية وتحديد أسماء السعر الأول والثاني */
    public function canManageMainCategories(): bool
    {
        return $this === self::SuperAdmin;
    }

    public function canViewCostPrice(): bool
    {
        return $this === self::SuperAdmin;
    }

    /**
     * السعر قبل الزيادة (سعر المنتج الأصلي real) بالفواتير: السوبر أدمن بس.
     * الأدمن والوركر بيشوفوا السعر مع الزيادة (adjusted) بس.
     */
    public function canViewPriceBeforeIncrease(): bool
    {
        return $this === self::SuperAdmin;
    }

    /** تعديل فاتورة بعد ما تنتهي (بنود، أسعار، زبون، ملاحظات): السوبر أدمن بس */
    public function canEditFinalInvoices(): bool
    {
        return $this === self::SuperAdmin;
    }

    /** فواتير الشراء (إدخال بضاعة للمستودع): السوبر أدمن والأدمن. المبالغ بيشوفها السوبر أدمن بس */
    public function canManagePurchases(): bool
    {
        return $this !== self::Worker;
    }

    /** البيع بسعر أقل من سعر التكلفة: السوبر أدمن بس */
    public function canSellBelowCost(): bool
    {
        return $this === self::SuperAdmin;
    }

    /** البيع بأقل من أقصى خصم محدد للمنتج: السوبر أدمن بس */
    public function canSellBelowMinPrice(): bool
    {
        return $this === self::SuperAdmin;
    }

    /** تحديد أقصى خصم للمنتج، ونقل منتجات كتير لفئة، واستيراد الكميات */
    public function canManageCatalog(): bool
    {
        return $this === self::SuperAdmin;
    }

    /** السوبر أدمن والأدمن بيشوفوا كل الفواتير، الوركر بس فواتيره */
    public function canViewAllInvoices(): bool
    {
        return $this !== self::Worker;
    }
}
