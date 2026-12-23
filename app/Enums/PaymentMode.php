<?php

namespace App\Enums;

/** الدفع لحظة البيع: كامل أو دين. الدفعات الجزئية بتتسجّل بعدين على الفاتورة. */
enum PaymentMode: string
{
    case Full = 'full';
    case Debt = 'debt';
}