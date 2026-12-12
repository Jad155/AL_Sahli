<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * كل طلبات /api بتنعامل كأنها Accept: application/json،
 * هيك ولا خطأ بيطلع HTML أو redirect لصفحة login حتى لو التطبيق نسي الهيدر.
 */
class ForceJsonResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}
