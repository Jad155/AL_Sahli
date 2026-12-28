<?php

namespace App\Http\Middleware;

use App\Enums\InvoiceStatus;
use App\Exceptions\BusinessException;
use App\Models\Invoice;
use App\Support\ErrorCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * تعديل الفاتورة بعد ما تنتهي (إضافة/تعديل/حذف بنود، تعديل الأسعار، تغيير الزبون أو الملاحظات):
 * السوبر أدمن بس. المسودة (سلة البيع) بيعدّلها يلي عم يبيع عادي.
 * الاستخدام: ->middleware('invoice.editable')
 */
class EnsureInvoiceEditable
{
    public function handle(Request $request, Closure $next): Response
    {
        $invoice = $request->route('invoice');
        $user = $request->user();

        if ($invoice instanceof Invoice
            && $invoice->status !== InvoiceStatus::Draft
            && ! (bool) $user?->role->canEditFinalInvoices()) {
            throw new BusinessException(
                'تعديل الفاتورة بعد إنهائها متاح للمدير العام فقط.',
                ErrorCode::INVOICE_EDIT_FORBIDDEN,
                403,
            );
        }

        return $next($request);
    }
}
