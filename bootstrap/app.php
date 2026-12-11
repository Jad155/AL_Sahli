<?php

use App\Http\Middleware\EnsureInvoiceAccess;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\FormatApiResponse;
use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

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
        ]);

        // كل ردود /api بالشكل {status, message, data}
        $middleware->api(append: [
            FormatApiResponse::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // كل أخطاء /api تُرجع JSON حتى بدون Accept header
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );

        // كل أخطاء /api بالشكل {status:false, code, message, data}
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            if ($e instanceof ValidationException) {
                return ApiResponse::error(
                    (string) collect($e->errors())->flatten()->first() ?: 'البيانات المرسلة غير صحيحة.',
                    $e->status,
                    ['errors' => $e->errors()],
                );
            }

            if ($e instanceof AuthenticationException) {
                $message = $e->getMessage() === 'Unauthenticated.'
                    ? 'غير مصرّح، سجّل الدخول أولاً.'
                    : $e->getMessage();

                return ApiResponse::error($message, 401);
            }

            if ($e instanceof ThrottleRequestsException) {
                return ApiResponse::error('طلبات كثيرة جداً، انتظر قليلاً ثم حاول مجدداً.', 429);
            }

            if ($e instanceof NotFoundHttpException) {
                $previous = $e->getPrevious();

                if ($previous instanceof ModelNotFoundException) {
                    $names = [
                        'Product' => 'المنتج', 'Invoice' => 'الفاتورة', 'InvoiceItem' => 'بند الفاتورة',
                        'InvoiceReturn' => 'المرتجع', 'Customer' => 'الزبون', 'User' => 'المستخدم',
                        'Payment' => 'الدفعة', 'AiScan' => 'عملية المسح', 'Category' => 'الفئة',
                    ];
                    $name = $names[class_basename($previous->getModel())] ?? 'العنصر';

                    return ApiResponse::error("{$name} غير موجود.", 404);
                }

                $message = $e->getMessage();
                $message = ($message === '' || Str::startsWith($message, 'The route'))
                    ? 'الرابط المطلوب غير موجود.'
                    : $message;

                return ApiResponse::error($message, 404);
            }

            if ($e instanceof HttpExceptionInterface) {
                $code = $e->getStatusCode();
                $message = $e->getMessage() ?: match ($code) {
                    403 => 'ليس لديك صلاحية لتنفيذ هذا الإجراء.',
                    405 => 'طريقة الطلب غير مدعومة لهذا الرابط.',
                    413 => 'حجم الملف المرسل كبير جداً.',
                    503 => 'الخدمة غير متاحة حالياً، حاول لاحقاً.',
                    default => 'حدث خطأ أثناء تنفيذ الطلب.',
                };

                if ($message === 'This action is unauthorized.') {
                    $message = 'ليس لديك صلاحية لتنفيذ هذا الإجراء.';
                }

                if ($code === 405) {
                    $message = 'طريقة الطلب غير مدعومة لهذا الرابط.';
                }

                return ApiResponse::error($message, $code);
            }

            return ApiResponse::error(
                'حدث خطأ غير متوقع في الخادم.',
                500,
                config('app.debug') ? [
                    'exception' => get_class($e),
                    'error' => $e->getMessage(),
                    'file' => $e->getFile().':'.$e->getLine(),
                ] : null,
            );
        });
    })->create();
