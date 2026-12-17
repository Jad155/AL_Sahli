<?php

namespace App\Support;

/**
 * قيم data.error_code بالأخطاء. تطبيق Flutter بيعتمد على هالنصوص بالحرف، لا تغيّرها.
 */
final class ErrorCode
{
    public const VALIDATION_FAILED = 'validation_failed';      // 422
    public const INVALID_CREDENTIALS = 'invalid_credentials';  // 401
    public const UNAUTHENTICATED = 'unauthenticated';          // 401
    public const FORBIDDEN = 'forbidden';                      // 403
    public const NOT_FOUND = 'not_found';                      // 404
    public const PRODUCT_NOT_FOUND = 'product_not_found';      // 404
    public const DRAFT_NOT_FOUND = 'draft_not_found';          // 404
    public const INSUFFICIENT_STOCK = 'insufficient_stock';    // 422
    public const BELOW_COST = 'below_cost';                    // 422
    public const CUSTOMER_REQUIRED = 'customer_required';      // 422
    public const RETURN_WINDOW_CLOSED = 'return_window_closed'; // 422
    public const INVOICE_EDIT_FORBIDDEN = 'invoice_edit_forbidden'; // 403 تعديل فاتورة نهائية (للسوبر أدمن بس)
    public const TOO_MANY_REQUESTS = 'too_many_requests';      // 429
    public const SERVICE_BUSY = 'service_busy';                // 503
    public const SERVER_ERROR = 'server_error';                // 500
}
