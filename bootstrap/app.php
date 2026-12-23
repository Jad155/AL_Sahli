<?php

use App\Exceptions\BusinessException;
use App\Http\Middleware\EnsureDraftUsable;
use App\Http\Middleware\EnsureInvoiceAccess;
use App\Http\Middleware\EnsureInvoiceEditable;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\ForceJsonResponse;
use App\Support\ApiResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Railway/Render بيمرّروا الطلبات عبر proxy (https + IP الزبون الحقيقي)
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'invoice.owner' => EnsureInvoiceAccess::class,
            'invoice.usable' => EnsureDraftUsable::class,
            'invoice.editable' => EnsureInvoiceEditable::class,
        ]);

        // كل طلبات /api بتتعامل كـ JSON (حتى بدون Accept header).
        // شكل الرد {success, code, message, data} بيطلع من ApiResponse بالكنترولرات ومن معالج الأخطاء تحت.
        $middleware->api(prepend: [
            ForceJsonResponse::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // /api دائماً JSON
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*'));

        // أخطاء قواعد الشغل (مخزون، سعر...) مو أعطال، ما منسجّلها باللوغ. أعطال الخدمات (5xx) بتنسجّل.
        $exceptions->dontReportWhen(
            fn (Throwable $e) => $e instanceof BusinessException && $e->status < 500
        );

        // معالج واحد لكل أخطاء /api: { success:false, code, message, data:{ error_code, errors? } }
        // صفحات الويب بتضل على سلوك Laravel الافتراضي. التسجيل باللوغ (report) ما بيتأثر.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') || $e instanceof HttpResponseException) {
                return null;
            }

            return ApiResponse::fromException($e);
        });
    })->create();
