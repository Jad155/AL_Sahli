<?php

namespace App\Http\Middleware;

use App\Exceptions\BusinessException;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    /**
     * الاستخدام: ->middleware('role:admin,shop_seller')
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        abort_if($user === null, 401, 'غير مصرّح، سجّل الدخول أولاً.');

        if (! $user->is_active) {
            throw new BusinessException(ApiResponse::MSG_ACCOUNT_DISABLED, ErrorCode::ACCOUNT_DISABLED, 403);
        }

        abort_unless(
            in_array($user->role->value, $roles, true),
            403,
            'ليس لديك صلاحية لتنفيذ هذا الإجراء.'
        );

        return $next($request);
    }
}