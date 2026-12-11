<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * شكل موحّد لكل ردود الـ API:
 * { "status": true|false, "code": 200, "message": "...", "data": ... }
 * code = نفس الـ HTTP status code للرد
 */
final class ApiResponse
{
    public static function success(mixed $data = null, string $message = 'تمت العملية بنجاح.', int $code = 200): JsonResponse
    {
        return self::make(true, $message, $data, $code);
    }

    public static function created(mixed $data = null, string $message = 'تمت الإضافة بنجاح.'): JsonResponse
    {
        return self::make(true, $message, $data, 201);
    }

    public static function error(string $message, int $code = 400, mixed $data = null): JsonResponse
    {
        return self::make(false, $message, $data, $code);
    }

    public static function make(bool $status, string $message, mixed $data, int $code): JsonResponse
    {
        if ($data instanceof JsonResource) {
            $data = $data->resolve(request());
        }

        return response()->json([
            'status' => $status,
            'code' => $code,
            'message' => $message,
            'data' => $data,
        ], $code, [], JSON_UNESCAPED_UNICODE);
    }

    /** هل الرد بالشكل الموحّد مسبقاً؟ */
    public static function isWrapped(mixed $payload): bool
    {
        return is_array($payload)
            && array_key_exists('status', $payload)
            && array_key_exists('message', $payload)
            && array_key_exists('data', $payload)
            && is_bool($payload['status']);
    }
}
