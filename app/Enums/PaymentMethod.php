<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Card = 'card';
    case BankTransfer = 'bank_transfer';
    case ReturnCredit = 'return_credit'; // قيد داخلي ناتج عن مرتجع، ليس نقداً

    /** الطرق التي يدخلها المستخدم يدوياً */
    public static function manualValues(): array
    {
        return ['cash', 'card', 'bank_transfer'];
    }
}