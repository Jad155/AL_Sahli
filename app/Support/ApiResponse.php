<?php

namespace App\Support;

use App\Exceptions\BusinessException;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * الشكل الموحّد لكل ردود /api (نجاح أو خطأ):
 * { "success": bool, "code": int, "message": string, "data": mixed }
 *
 * - code = نفس الـ HTTP status الحقيقي دائماً.
 * - نجاح: data = الكائن، أو { items, pagination } للقوائم، أو null.
 * - خطأ: data = { error_code, errors? } أو null.
 */
final class ApiResponse
{
    public const MSG_FETCHED = 'تم جلب البيانات بنجاح.';
    public const MSG_CREATED = 'تمت الإضافة بنجاح.';
    public const MSG_UPDATED = 'تم التعديل بنجاح.';
    public const MSG_DONE = 'تمت العملية بنجاح.';
    public const MSG_UNAUTHENTICATED = 'انتهت الجلسة، سجّل الدخول مجدداً.';
    public const MSG_ACCOUNT_DISABLED = 'هذا الحساب موقوف، راجع المدير.';
    public const MSG_FORBIDDEN = 'ليس لديك صلاحية لتنفيذ هذا الإجراء.';
    public const MSG_TOO_MANY = 'طلبات كثيرة جداً، انتظر قليلاً ثم حاول مجدداً.';
    public const MSG_SERVER_ERROR = 'حدث خطأ في الخادم، حاول لاحقاً.';

    /** رسائل 404 حسب الموديل */
    private const MODEL_NOT_FOUND = [
        'Product' => 'المنتج غير موجود.',
        'Invoice' => 'الفاتورة غير موجودة.',
        'InvoiceItem' => 'بند الفاتورة غير موجود.',
        'InvoiceReturn' => 'المرتجع غير موجود.',
        'Customer' => 'الزبون غير موجود.',
        'User' => 'المستخدم غير موجود.',
        'Payment' => 'الدفعة غير موجودة.',
        'AiScan' => 'عملية المسح غير موجودة.',
        'Category' => 'الفئة غير موجودة.',
        'PurchaseInvoice' => 'فاتورة الشراء غير موجودة.',
        'Unit' => 'الوحدة غير موجودة.',
        'ProductImage' => 'الصورة غير موجودة.',
    ];

    public static function success(mixed $data = null, string $message = self::MSG_DONE, int $status = 200): JsonResponse
    {
        if ($data instanceof JsonResource) {
            $data = $data->resolve(request());
        }

        return self::json(true, $status, $message, $data);
    }

    /**
     * قائمة مع صفحات: data = { items: [...], pagination: { current_page, last_page, per_page, total } }
     *
     * @param  class-string<JsonResource>|null  $resourceClass  null = العناصر جاهزة (مصفوفات)
     */
    public static function paginated(
        LengthAwarePaginator $paginator,
        ?string $resourceClass = null,
        string $message = self::MSG_FETCHED,
    ): JsonResponse {
        return self::json(true, 200, $message, self::page($paginator, $resourceClass));
    }

    /** نفس شكل paginated كمصفوفة (لما القائمة جزء من data أكبر، متل تقرير الديون) */
    public static function page(LengthAwarePaginator $paginator, ?string $resourceClass = null): array
    {
        $items = $resourceClass === null
            ? array_values($paginator->items())
            : $resourceClass::collection(collect($paginator->items()))->resolve(request());

        return [
            'items' => $items,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    /** ملف إكسل للتنزيل: الجواب الوحيد يلي مو JSON (الأخطاء بتضل بالشكل الموحّد) */
    public static function xlsx(string $contents, string $fileName): Response
    {
        return new Response($contents, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
        ]);
    }

    /**
     * @param  array<string, array<int, string>>|null  $errors  بس للأخطاء على مستوى الحقول
     */
    public static function error(string $message, int $status, ?string $errorCode = null, ?array $errors = null): JsonResponse
    {
        $data = null;

        if ($errorCode !== null) {
            $data = ['error_code' => $errorCode];

            if ($errors !== null && $errors !== []) {
                $data['errors'] = $errors;
            }
        }

        return self::json(false, $status, $message, $data);
    }

    /** يحوّل أي exception لرد بالشكل الموحّد. ما بيكشف نص أي خطأ غير متوقع (SQL، مسارات، trace). */
    public static function fromException(Throwable $e): JsonResponse
    {
        if ($e instanceof ValidationException) {
            $errors = $e->errors();
            $first = (string) collect($errors)->flatten()->first();

            return self::error($first !== '' ? $first : 'البيانات المرسلة غير صحيحة.', 422, ErrorCode::VALIDATION_FAILED, $errors);
        }

        if ($e instanceof BusinessException) {
            return self::error($e->getMessage(), $e->status, $e->errorCode, $e->errors());
        }

        if ($e instanceof AuthenticationException) {
            return self::unauthenticated();
        }

        if ($e instanceof AuthorizationException) {
            return self::error(self::userMessage($e, self::MSG_FORBIDDEN), 403, ErrorCode::FORBIDDEN);
        }

        if ($e instanceof ModelNotFoundException) {
            return self::modelNotFound($e);
        }

        if ($e instanceof NotFoundHttpException) {
            if ($e->getPrevious() instanceof ModelNotFoundException) {
                return self::modelNotFound($e->getPrevious());
            }

            return self::error(self::userMessage($e, 'الرابط المطلوب غير موجود.'), 404, ErrorCode::NOT_FOUND);
        }

        if ($e instanceof ThrottleRequestsException) {
            return self::withHeaders(
                self::error(self::MSG_TOO_MANY, 429, ErrorCode::TOO_MANY_REQUESTS),
                $e->getHeaders(),
            );
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();

            $response = match ($status) {
                401 => self::error(self::MSG_UNAUTHENTICATED, 401, ErrorCode::UNAUTHENTICATED),
                403 => self::error(self::userMessage($e, self::MSG_FORBIDDEN), 403, ErrorCode::FORBIDDEN),
                404 => self::error(self::userMessage($e, 'الرابط المطلوب غير موجود.'), 404, ErrorCode::NOT_FOUND),
                429 => self::error(self::MSG_TOO_MANY, 429, ErrorCode::TOO_MANY_REQUESTS),
                default => self::error(self::userMessage($e, self::genericMessage($status)), $status, self::genericCode($status)),
            };

            return self::withHeaders($response, $e->getHeaders());
        }

        return self::error(self::MSG_SERVER_ERROR, 500, ErrorCode::SERVER_ERROR);
    }

    /** التوكن ما عاد شغّال: إذا السبب إن الحساب توقّف منقولها، وإلا الجلسة خلصت */
    private static function unauthenticated(): JsonResponse
    {
        $token = request()->bearerToken();
        $user = $token ? PersonalAccessToken::findToken($token)?->tokenable : null;

        return $user instanceof User && ! $user->is_active
            ? self::error(self::MSG_ACCOUNT_DISABLED, 403, ErrorCode::ACCOUNT_DISABLED)
            : self::error(self::MSG_UNAUTHENTICATED, 401, ErrorCode::UNAUTHENTICATED);
    }

    private static function modelNotFound(ModelNotFoundException $e): JsonResponse
    {
        $model = class_basename($e->getModel());
        $message = self::MODEL_NOT_FOUND[$model] ?? 'العنصر المطلوب غير موجود.';

        $code = match (true) {
            $model === 'Product' => ErrorCode::PRODUCT_NOT_FOUND,
            // روابط سلة البيع (بنود، مسح، إنهاء) لما رقم الفاتورة مو موجود
            $model === 'Invoice' && (bool) request()->route()?->named('invoices.draft.*') => ErrorCode::DRAFT_NOT_FOUND,
            default => ErrorCode::NOT_FOUND,
        };

        return self::error($message, 404, $code);
    }

    /**
     * رسالة الـ exception بس إذا كانت عربية (مكتوبة للمستخدم، متل abort(403, '...'))،
     * وإلا الرسالة العامة. هيك ما بيطلع أي نص إنكليزي تقني للمستخدم.
     */
    private static function userMessage(Throwable $e, string $fallback): string
    {
        $message = trim($e->getMessage());

        return $message !== '' && preg_match('/\p{Arabic}/u', $message) === 1 ? $message : $fallback;
    }

    private static function genericCode(int $status): string
    {
        return match ($status) {
            405 => ErrorCode::METHOD_NOT_ALLOWED,
            409 => ErrorCode::CONFLICT,
            413 => ErrorCode::PAYLOAD_TOO_LARGE,
            415 => ErrorCode::UNSUPPORTED_MEDIA_TYPE,
            503 => ErrorCode::SERVICE_BUSY,
            default => $status >= 500 ? ErrorCode::SERVER_ERROR : ErrorCode::BAD_REQUEST,
        };
    }

    private static function genericMessage(int $status): string
    {
        return match ($status) {
            400 => 'الطلب غير صالح.',
            405 => 'طريقة الطلب غير مدعومة لهذا الرابط.',
            409 => 'تعارض مع حالة البيانات الحالية.',
            413 => 'حجم الملف المرسل كبير جداً.',
            415 => 'نوع المحتوى المرسل غير مدعوم.',
            419 => 'انتهت صلاحية الطلب، أعد المحاولة.',
            503 => 'الخدمة غير متاحة حالياً، حاول لاحقاً.',
            default => $status >= 500 ? self::MSG_SERVER_ERROR : 'حدث خطأ أثناء تنفيذ الطلب.',
        };
    }

    private static function withHeaders(JsonResponse $response, array $headers): JsonResponse
    {
        foreach ($headers as $key => $value) {
            $response->headers->set($key, $value);
        }

        return $response;
    }

    private static function json(bool $success, int $status, string $message, mixed $data): JsonResponse
    {
        $response = new JsonResponse([
            'success' => $success,
            'code' => $status,
            'message' => $message,
            'data' => $data,
        ], $status, [], JSON_UNESCAPED_UNICODE);

        // الدولار بخانتين بالضبط (1.80)
        return $response->setJson(UsdAmount::unwrap((string) $response->getContent()));
    }
}
