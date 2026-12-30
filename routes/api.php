<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CustomerAccountController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\DebtController;
use App\Http\Controllers\Api\V1\ExchangeRateController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\InvoiceItemController;
use App\Http\Controllers\Api\V1\InvoiceReissueController;
use App\Http\Controllers\Api\V1\InvoiceScanController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ProductImageController;
use App\Http\Controllers\Api\V1\PurchaseInvoiceController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ReturnController;
use App\Http\Controllers\Api\V1\StockController;
use App\Http\Controllers\Api\V1\UnitController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

    // كل الأدوار (سوبر أدمن + أدمن + وركر)
    // الوركر: إضافة زبون، تصفح المنتجات والفئات، البيع وإنشاء الفواتير (كاش أو دين)، والاطلاع على فواتيره بس.
    // الوركر ما بيعمل مرتجعات وما بيسدّد ديون (روابط الدفعات والمرتجعات بمجموعة الأدمن تحت).
    Route::middleware(['auth:sanctum', 'role:super_admin,admin,worker'])->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);

        Route::get('exchange-rates/current', [ExchangeRateController::class, 'current']);

        // الفئات والتصنيفات (تصفح)
        Route::get('categories', [CategoryController::class, 'index']);
        Route::get('categories/{category}', [CategoryController::class, 'show']);

        // وحدات القياس (قطعة، علبة...)
        Route::get('units', [UnitController::class, 'index']);

        Route::get('products', [ProductController::class, 'index']);
        // بحث فوري أثناء الكتابة (خفيف وسريع، أقصى 30 نتيجة)
        Route::get('products/search', [ProductController::class, 'search'])->middleware('throttle:180,1');
        Route::get('products/barcode/{barcode}', [ProductController::class, 'byBarcode']);
        // البحث عن منتج بالصورة أو الباركود (بدون تغيير المخزون)
        Route::post('products/identify', [ProductController::class, 'identify'])->middleware('throttle:30,1');
        // ملف إكسل (أدمن وسوبر أدمن). لازم يكون قبل products/{product}
        Route::get('products/export', [ProductController::class, 'export'])->middleware(['role:super_admin,admin', 'throttle:20,1']);
        Route::get('products/{product}', [ProductController::class, 'show']);

        // مبيعات اليوم: السوبر أدمن والأدمن بيشوفوا كل البياعين، والوركر مبيعاته بس
        Route::get('reports/daily-sales', [ReportController::class, 'dailySales']);

        // الزباين: تصفح + إضافة
        Route::get('customers', [CustomerController::class, 'index']);
        Route::post('customers', [CustomerController::class, 'store']);
        Route::get('customers/{customer}', [CustomerController::class, 'show']);

        // الفواتير (الوركر بيشوف ويشتغل على فواتيره بس)
        Route::get('invoices', [InvoiceController::class, 'index']);
        Route::post('invoices', [InvoiceController::class, 'store']);
        Route::post('invoices/draft', [InvoiceController::class, 'draft']);
        Route::get('invoices/number/{number}', [InvoiceController::class, 'byNumber']);

        Route::middleware('invoice.owner')->group(function () {
            Route::get('invoices/{invoice}', [InvoiceController::class, 'show']);
            // تعديل الفاتورة بعد إنهائها للسوبر أدمن بس (invoice.editable)، المسودة بيعدّلها يلي عم يبيع
            Route::patch('invoices/{invoice}', [InvoiceController::class, 'update'])->middleware(['invoice.usable', 'invoice.editable']);
            // المسودة: صاحبها. النهائية: السوبر أدمن بس ومع سبب (InvoiceService::cancel)
            Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->middleware('invoice.usable');

            // روابط سلة البيع: إذا رقم الفاتورة مو موجود => error_code = draft_not_found
            Route::name('invoices.draft.')->middleware('invoice.usable')->group(function () {
                Route::post('invoices/{invoice}/finalize', [InvoiceController::class, 'finalize'])->name('finalize');

                Route::middleware('invoice.editable')->group(function () {
                    // بنود الفاتورة (البيع السريع)
                    Route::post('invoices/{invoice}/items', [InvoiceItemController::class, 'store'])->name('items.store');
                    Route::patch('invoices/{invoice}/items/{item}', [InvoiceItemController::class, 'update'])->name('items.update');
                    Route::delete('invoices/{invoice}/items/{item}', [InvoiceItemController::class, 'destroy'])->name('items.destroy');

                    // إضافة صنف بالصورة أو الباركود (يُنقص المخزون)
                    Route::post('invoices/{invoice}/scan', [InvoiceScanController::class, 'store'])
                        ->middleware('throttle:30,1')->name('scan');
                    Route::post('invoices/{invoice}/scan/{scan}/confirm', [InvoiceScanController::class, 'confirm'])->name('scan.confirm');
                });
            });

            // سطور المسودة: تغيير الكمية أو السعر (أول/ثاني) وحذف السطر
            Route::name('invoices.draft.lines.')->middleware('invoice.usable:draft')->group(function () {
                Route::patch('invoices/draft/{invoice}/items/{item}', [InvoiceItemController::class, 'update'])->name('update');
                Route::delete('invoices/draft/{invoice}/items/{item}', [InvoiceItemController::class, 'destroy'])->name('destroy');
            });
        });
    });

    // سوبر أدمن + أدمن (الريسبشن)
    Route::middleware(['auth:sanctum', 'role:super_admin,admin'])->group(function () {
        Route::get('exchange-rates', [ExchangeRateController::class, 'index']);
        Route::post('exchange-rates', [ExchangeRateController::class, 'store']);

        // إدارة الفئات والتصنيفات
        Route::post('categories', [CategoryController::class, 'store']);
        Route::put('categories/{category}', [CategoryController::class, 'update']);
        Route::delete('categories/{category}', [CategoryController::class, 'destroy']);

        Route::post('products', [ProductController::class, 'store']);
        // عدد المنتجات "بحاجة لإكمال" لكل سبب
        Route::get('products/needs-completion/counts', [ProductController::class, 'needsCompletionCounts']);
        Route::put('products/{product}', [ProductController::class, 'update']);
        // للسوبر أدمن بس، ولازم يكونوا قبل products/{product}
        Route::middleware('role:super_admin')->group(function () {
            Route::patch('products/bulk', [ProductController::class, 'bulkUpdate']);
            Route::post('products/import', [ProductController::class, 'import'])->middleware('throttle:20,1');
        });
        // PATCH: بس الحقول يلي بدك تغيّرها (مثلاً is_active لحالو)
        Route::patch('products/{product}', [ProductController::class, 'update']);
        // صور المنتج: ترتيب / تغيير الأساسية / حذف (الإضافة بـ images[] مع الإنشاء أو التعديل)
        Route::patch('products/{product}/images', [ProductImageController::class, 'update']);
        Route::delete('products/{product}/images/{image}', [ProductImageController::class, 'destroy'])->scopeBindings();
        Route::delete('products/{product}', [ProductController::class, 'destroy']);

        Route::post('products/{product}/stock', [StockController::class, 'store']);

        // فواتير الشراء: جبت بضاعة => فاتورة شراء => بيزيد المخزون
        Route::get('purchases', [PurchaseInvoiceController::class, 'index']);
        Route::post('purchases', [PurchaseInvoiceController::class, 'store']);
        Route::get('purchases/{purchase}', [PurchaseInvoiceController::class, 'show']);
        Route::get('stock-movements', [StockController::class, 'index']);

        Route::put('customers/{customer}', [CustomerController::class, 'update']);
        Route::patch('customers/{customer}', [CustomerController::class, 'update']);
        Route::delete('customers/{customer}', [CustomerController::class, 'destroy']);

        // حساب الزبون والديون والدفعات
        Route::get('customers/{customer}/account', [CustomerAccountController::class, 'account']);
        Route::get('customers/{customer}/payments', [CustomerAccountController::class, 'payments']);
        Route::post('customers/{customer}/payments', [CustomerAccountController::class, 'storePayment']);
        Route::post('customers/{customer}/apply-credit', [CustomerAccountController::class, 'applyCredit']);
        Route::get('debts', [DebtController::class, 'index']);
        Route::get('payments', [PaymentController::class, 'index']);
        Route::get('payments/summary', [PaymentController::class, 'summary']);

        // الفواتير
        Route::put('invoices/{invoice}/prices', [InvoiceController::class, 'updatePrices'])->middleware(['invoice.usable', 'invoice.editable']);
        Route::post('invoices/{invoice}/payments', [PaymentController::class, 'storeForInvoice']);
        // تغيير حالة الدفع: paid (بيسجّل دفعة بكل الباقي) أو unpaid (بيبطل دفعات هالفاتورة وبترجع دين)
        Route::patch('invoices/{invoice}/payment-status', [PaymentController::class, 'changeInvoiceStatus']);

        // تسديد باقي الدين + فاتورة جديدة (بدون تنقيص المخزون)
        Route::post('invoices/{invoice}/settle', [InvoiceReissueController::class, 'settle']);

        // المرتجعات: ابحث عن الفاتورة برقمها (invoices/number/{number})، اكبس عالعنصر،
        // وبس يخلص الزبون طلّع الفاتورة الجديدة
        Route::post('invoices/{invoice}/items/{item}/return', [InvoiceReissueController::class, 'returnItem']);
        Route::post('invoices/{invoice}/reissue', [InvoiceReissueController::class, 'reissue']);

        Route::get('returns', [ReturnController::class, 'index']);
        Route::get('returns/{invoiceReturn}', [ReturnController::class, 'show']);
        Route::get('invoices/{invoice}/returns', [ReturnController::class, 'forInvoice']);
        Route::post('invoices/{invoice}/returns', [ReturnController::class, 'store']);
        // مرتجع بالصورة أو الباركود (يزيد المخزون)
        Route::post('invoices/{invoice}/returns/scan', [ReturnController::class, 'scan'])->middleware('throttle:30,1');
    });

    // السوبر أدمن فقط
    Route::middleware(['auth:sanctum', 'role:super_admin'])->group(function () {
        // PUT = كل الحقول، PATCH = بس يلي بدك تغيّرو (مثلاً is_active)
        Route::apiResource('users', UserController::class)->except('destroy');
        Route::put('users/{user}/password', [UserController::class, 'resetPassword']);

        // قائمة الوحدات العامة: ما في حذف، التعطيل بـ is_active = false
        Route::post('units', [UnitController::class, 'store']);
        Route::patch('units/{unit}', [UnitController::class, 'update']);

        Route::post('payments/{payment}/void', [PaymentController::class, 'void']);

        // إلغاء فاتورة شراء (بينقّص المخزون يلي انضاف)
        Route::post('purchases/{purchase}/cancel', [PurchaseInvoiceController::class, 'cancel']);

        Route::prefix('reports')->controller(ReportController::class)->group(function () {
            Route::get('dashboard', 'dashboard');
            Route::get('sales-series', 'series');
            Route::get('top-products', 'topProducts');
            Route::get('sellers', 'sellers');
            Route::get('customers', 'customers');
            Route::get('adjustments', 'adjustments');
            Route::get('inventory', 'inventory');
            Route::get('stagnant-products', 'stagnantProducts');
            Route::get('debt-aging', 'debtAging');
            Route::get('price-edits', 'priceEdits');
            Route::get('margin', 'margin');
            Route::get('categories', 'categories');
            // الديون: مين مدين ومين دافع دفعة، "دفع 100 من 200"
            Route::get('debts', 'debts');
            Route::get('debtors', 'debtors');
        });
    });
});
