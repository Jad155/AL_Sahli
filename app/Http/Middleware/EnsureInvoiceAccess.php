<?php

namespace App\Http\Middleware;

use App\Models\Invoice;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * الوركر بيقدر يشتغل بس على الفواتير يلي هو باعها.
 * السوبر أدمن والأدمن بيوصلوا لكل الفواتير.
 * الاستخدام: ->middleware('invoice.owner')
 */
class EnsureInvoiceAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $invoice = $request->route('invoice');
        $user = $request->user();

        if ($invoice instanceof Invoice && $user !== null && ! $user->role->canViewAllInvoices()) {
            abort_unless(
                (int) $invoice->seller_id === (int) $user->id,
                403,
                'هذه الفاتورة ليست لك، يمكنك عرض الفواتير التي بعتها فقط.'
            );
        }

        return $next($request);
    }
}
