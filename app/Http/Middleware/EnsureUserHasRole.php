<?php

namespace App\Http\Middleware;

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
            $user->tokens()->delete();
            abort(403, 'هذا الحساب موقوف، راجع المدير.');
        }

        abort_unless(
            in_array($user->role->value, $roles, true),
            403,
            'ليس لديك صلاحية لتنفيذ هذا الإجراء.'
        );

        return $next($request);
    }
}