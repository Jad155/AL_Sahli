<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * يحوّل أي رد JSON من الكنترولرات للشكل الموحّد {status, code, message, data}
 * بدون الحاجة لتعديل كل كنترولر. الصفحات (pagination) توضع داخل data:
 * data: { items: [...], pagination: {...} }
 */
class FormatApiResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->getStatusCode() === 204) {
            return ApiResponse::success(null, $this->defaultMessage($request, 204));
        }

        if (! $response instanceof JsonResponse) {
            return $response;
        }

        $payload = $response->getData(true);

        if (ApiResponse::isWrapped($payload)) {
            // نتأكد إن code موجود ومطابق لكود الرد الفعلي
            if (($payload['code'] ?? null) !== $response->getStatusCode()) {
                $payload = ['status' => $payload['status'], 'code' => $response->getStatusCode()]
                    + array_diff_key($payload, ['status' => 1, 'code' => 1]);
                $response->setData($payload);
            }

            return $response;
        }

        $code = $response->getStatusCode();
        $ok = $response->isSuccessful();
        $message = is_array($payload) && is_string($payload['message'] ?? null)
            ? $payload['message']
            : $this->defaultMessage($request, $code);

        $wrapped = ApiResponse::make($ok, $message, $this->extractData($payload), $code);

        foreach ($response->headers->all() as $key => $values) {
            if (! in_array(strtolower($key), ['content-type', 'content-length'], true)) {
                $wrapped->headers->set($key, $values);
            }
        }

        return $wrapped;
    }

    private function extractData(mixed $payload): mixed
    {
        if (! is_array($payload)) {
            return $payload;
        }

        // Resource مع pagination: {data, links, meta}
        if (array_key_exists('data', $payload) && isset($payload['meta']['current_page'])) {
            return ['items' => $payload['data'], 'pagination' => $this->pagination($payload['meta'])];
        }

        // Paginator خام: {data, current_page, last_page, ...}
        if (array_key_exists('data', $payload) && array_key_exists('current_page', $payload)) {
            return ['items' => $payload['data'], 'pagination' => $this->pagination($payload)];
        }

        if (array_key_exists('data', $payload)) {
            $extra = array_diff_key($payload, array_flip(['data', 'message', 'links', 'meta']));

            // بيانات إضافية مع data (مثلاً additional()) تُدمج داخل data
            return $extra !== [] && is_array($payload['data'])
                ? $payload['data'] + $extra
                : $payload['data'];
        }

        unset($payload['message']);

        return $payload === [] ? null : $payload;
    }

    private function pagination(array $meta): array
    {
        return [
            'current_page' => (int) ($meta['current_page'] ?? 1),
            'last_page' => (int) ($meta['last_page'] ?? 1),
            'per_page' => (int) ($meta['per_page'] ?? 0),
            'total' => (int) ($meta['total'] ?? 0),
            'from' => $meta['from'] ?? null,
            'to' => $meta['to'] ?? null,
        ];
    }

    private function defaultMessage(Request $request, int $code): string
    {
        if ($code >= 400) {
            return 'حدث خطأ أثناء تنفيذ الطلب.';
        }

        return match (true) {
            $code === 201 => 'تمت الإضافة بنجاح.',
            $code === 204, $request->isMethod('DELETE') => 'تم الحذف بنجاح.',
            $request->isMethod('PUT'), $request->isMethod('PATCH') => 'تم التعديل بنجاح.',
            $request->isMethod('POST') => 'تمت العملية بنجاح.',
            default => 'تم جلب البيانات بنجاح.',
        };
    }
}
