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
    public const BELOW_MIN_PRICE = 'below_min_price';          // 422 السعر أقل من أقصى خصم مسموح
    public const PRICE_MISSING = 'price_missing';              // 422 المنتج ما إلو سعر بهالفئة (أول/ثاني)
    public const CUSTOMER_REQUIRED = 'customer_required';      // 422
    public const RETURN_WINDOW_CLOSED = 'return_window_closed'; // 422
    public const INVOICE_EDIT_FORBIDDEN = 'invoice_edit_forbidden'; // 403 تعديل فاتورة نهائية (للسوبر أدمن بس)
    public const ACCOUNT_DISABLED = 'account_disabled';        // 403 الحساب موقوف

    // فواتير (422)
    public const INVOICE_EMPTY = 'invoice_empty';
    public const INVOICE_NOT_FINAL = 'invoice_not_final';
    public const INVOICE_CANCELLED = 'invoice_cancelled';
    public const INVOICE_REPLACED = 'invoice_replaced';
    public const INVOICE_HAS_PAYMENTS = 'invoice_has_payments';
    public const INVOICE_HAS_RETURNS = 'invoice_has_returns';
    public const ITEM_NOT_IN_INVOICE = 'item_not_in_invoice';
    public const PRODUCT_INACTIVE = 'product_inactive';
    public const TOTAL_BELOW_PAID = 'total_below_paid';
    public const CUSTOMER_CHANGE_FORBIDDEN = 'customer_change_forbidden';
    public const SCAN_ALREADY_HANDLED = 'scan_already_handled';

    // دفعات (422)
    public const AMOUNT_EXCEEDS_DUE = 'amount_exceeds_due';
    public const ALREADY_PAID = 'already_paid';
    public const NO_PAYMENTS = 'no_payments';
    public const PAYMENT_SHARED = 'payment_shared';
    public const PAYMENT_NOT_VOIDABLE = 'payment_not_voidable';
    public const PAYMENT_ALREADY_VOIDED = 'payment_already_voided';

    // مرتجعات (422)
    public const RETURN_QUANTITY_EXCEEDED = 'return_quantity_exceeded';
    public const DEFERRED_RETURN_PENDING = 'deferred_return_pending';
    public const NOTHING_TO_REISSUE = 'nothing_to_reissue';

    // فئات، زباين، مستخدمين، شراء، صور (422)
    public const CATEGORY_PROTECTED = 'category_protected';
    public const CATEGORY_NOT_EMPTY = 'category_not_empty';
    public const INVALID_PARENT_CATEGORY = 'invalid_parent_category';
    public const CUSTOMER_HAS_DEBT = 'customer_has_debt';
    public const CANNOT_CHANGE_OWN_ACCOUNT = 'cannot_change_own_account';
    public const PURCHASE_ALREADY_CANCELLED = 'purchase_already_cancelled';
    public const TOO_MANY_IMAGES = 'too_many_images';
    public const IMPORT_FILE_INVALID = 'import_file_invalid';  // ملف إكسل معطوب أو ناقصه أعمدة
    public const IMPORT_HAS_ERRORS = 'import_has_errors';      // في أسطر غلط وما انحفظ شي

    // وحدات القياس (422)
    public const BASE_UNIT_LOCKED = 'base_unit_locked';               // المخزون معدود بالوحدة الأساسية الحالية
    public const UNIT_DRAFT_ONLY = 'unit_draft_only';                 // وحدة السطر بتتبدل بالمسودة بس
    public const UNIT_ALREADY_IN_INVOICE = 'unit_already_in_invoice'; // في سطر تاني بنفس المنتج والوحدة
    public const UNIT_CHANGED = 'unit_changed';                       // معامل الوحدة تغيّر بعد ما انضاف السطر
    public const RETURN_LINE_AMBIGUOUS = 'return_line_ambiguous';     // أكتر من سطر لنفس المنتج: لازم invoice_item_id

    // أخطاء HTTP عامة
    public const BAD_REQUEST = 'bad_request';                  // 400
    public const METHOD_NOT_ALLOWED = 'method_not_allowed';    // 405
    public const CONFLICT = 'conflict';                        // 409
    public const PAYLOAD_TOO_LARGE = 'payload_too_large';      // 413
    public const UNSUPPORTED_MEDIA_TYPE = 'unsupported_media_type'; // 415

    public const PRICE_TIER_DRAFT_ONLY = 'price_tier_draft_only'; // 422 السعر أول/ثاني بيتبدل بالمسودة بس
    public const IMAGE_STORAGE_FAILED = 'image_storage_failed'; // 503 مكان تخزين الصور مو عم يرد
    public const TOO_MANY_REQUESTS = 'too_many_requests';      // 429
    public const SERVICE_BUSY = 'service_busy';                // 503
    public const SERVER_ERROR = 'server_error';                // 500
}
