<?php

namespace App\Http\Middleware;

use App\Enums\InvoiceStatus;
use App\Exceptions\BusinessException;
use App\Models\Invoice;
use App\Services\InvoiceService;
use App\Support\ErrorCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * المسودة الملغاة أو يلي خلصت مدتها ما بينشغل عليها => 404 draft_not_found.
 * invoice.usable:draft => الرابط للمسودات بس (روابط invoices/draft/{id}/...).
 */
class EnsureDraftUsable
{
    public function __construct(private readonly InvoiceService $invoices) {}

    public function handle(Request $request, Closure $next, ?string $only = null): Response
    {
        $invoice = $request->route('invoice');

        if ($invoice instanceof Invoice) {
            $this->invoices->assertDraftUsable($invoice);

            if ($only === 'draft' && $invoice->status !== InvoiceStatus::Draft) {
                throw new BusinessException('هذه الفاتورة ليست مسودة.', ErrorCode::DRAFT_NOT_FOUND, 404);
            }
        }

        return $next($request);
    }
}
