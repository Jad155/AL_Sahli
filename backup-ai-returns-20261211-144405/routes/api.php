<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CustomerAccountController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\DebtController;
use App\Http\Controllers\Api\V1\ExchangeRateController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\InvoiceItemController;
use App\Http\Controllers\Api\V1\InvoiceScanController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ReturnController;
use App\Http\Controllers\Api\V1\StockController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

    // كل الأدوار
    Route::middleware(['auth:sanctum', 'role:super_admin,admin,field_seller'])->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);

        Route::get('exchange-rates/current', [ExchangeRateController::class, 'current']);

        Route::get('products', [ProductController::class, 'index']);
        Route::get('products/barcode/{barcode}', [ProductController::class, 'byBarcode']);
        // البحث عن منتج بالصورة أو الباركود (بدون تغيير المخزون)
        Route::post('products/identify', [ProductController::class, 'identify'])->middleware('throttle:30,1');
        Route::get('products/{product}', [ProductController::class, 'show']);
    });

    // سوبر أدمن + أدمن (الريسبشن)
    Route::middleware(['auth:sanctum', 'role:super_admin,admin'])->group(function () {
        Route::get('exchange-rates', [ExchangeRateController::class, 'index']);
        Route::post('exchange-rates', [ExchangeRateController::class, 'store']);

        Route::post('products', [ProductController::class, 'store']);
        Route::put('products/{product}', [ProductController::class, 'update']);
        Route::delete('products/{product}', [ProductController::class, 'destroy']);

        Route::post('products/{product}/stock', [StockController::class, 'store']);
        Route::get('stock-movements', [StockController::class, 'index']);

        Route::apiResource('customers', CustomerController::class);

        // حساب الزبون والديون والدفعات
        Route::get('customers/{customer}/account', [CustomerAccountController::class, 'account']);
        Route::get('customers/{customer}/payments', [CustomerAccountController::class, 'payments']);
        Route::post('customers/{customer}/payments', [CustomerAccountController::class, 'storePayment']);
        Route::post('customers/{customer}/apply-credit', [CustomerAccountController::class, 'applyCredit']);
        Route::get('debts', [DebtController::class, 'index']);
        Route::get('payments', [PaymentController::class, 'index']);
        Route::get('payments/summary', [PaymentController::class, 'summary']);

        // الفواتير
        Route::get('invoices', [InvoiceController::class, 'index']);
        Route::post('invoices', [InvoiceController::class, 'store']);
        Route::post('invoices/draft', [InvoiceController::class, 'draft']);
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show']);
        Route::patch('invoices/{invoice}', [InvoiceController::class, 'update']);
        Route::put('invoices/{invoice}/prices', [InvoiceController::class, 'updatePrices']);
        Route::post('invoices/{invoice}/finalize', [InvoiceController::class, 'finalize']);
        Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel']);
        Route::post('invoices/{invoice}/payments', [PaymentController::class, 'storeForInvoice']);

        // المرتجعات
        Route::get('returns', [ReturnController::class, 'index']);
        Route::get('returns/{invoiceReturn}', [ReturnController::class, 'show']);
        Route::get('invoices/{invoice}/returns', [ReturnController::class, 'forInvoice']);
        Route::post('invoices/{invoice}/returns', [ReturnController::class, 'store']);
        // مرتجع بالصورة أو الباركود (يزيد المخزون)
        Route::post('invoices/{invoice}/returns/scan', [ReturnController::class, 'scan'])->middleware('throttle:30,1');

        // بنود الفاتورة (البيع السريع)
        Route::post('invoices/{invoice}/items', [InvoiceItemController::class, 'store']);
        Route::patch('invoices/{invoice}/items/{item}', [InvoiceItemController::class, 'update']);
        Route::delete('invoices/{invoice}/items/{item}', [InvoiceItemController::class, 'destroy']);

        // إضافة صنف بالصورة أو الباركود (يُنقص المخزون)
        Route::post('invoices/{invoice}/scan', [InvoiceScanController::class, 'store'])->middleware('throttle:30,1');
        Route::post('invoices/{invoice}/scan/{scan}/confirm', [InvoiceScanController::class, 'confirm']);
    });

    // السوبر أدمن فقط
    Route::middleware(['auth:sanctum', 'role:super_admin'])->group(function () {
        Route::apiResource('users', UserController::class)->except('destroy');

        Route::post('payments/{payment}/void', [PaymentController::class, 'void']);

        Route::prefix('reports')->controller(ReportController::class)->group(function () {
            Route::get('dashboard', 'dashboard');
            Route::get('sales-series', 'series');
            Route::get('top-products', 'topProducts');
            Route::get('sellers', 'sellers');
            Route::get('customers', 'customers');
            Route::get('adjustments', 'adjustments');
            Route::get('inventory', 'inventory');
        });
    });
});
