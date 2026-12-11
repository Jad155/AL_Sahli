<?php

namespace App\Enums;

enum UserRole: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';             // الريسبشن
    case FieldSeller = 'field_seller'; // محجوز للمرحلة القادمة

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'سوبر أدمن',
            self::Admin => 'أدمن (ريسبشن)',
            self::FieldSeller => 'بائع جوال',
        };
    }

    public function canManageExchangeRate(): bool
    {
        return $this !== self::FieldSeller;
    }

    public function canViewCostPrice(): bool
    {
        return $this === self::SuperAdmin;
    }
}