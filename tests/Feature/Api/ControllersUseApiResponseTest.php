<?php

namespace Tests\Feature\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use ReflectionMethod;
use Tests\TestCase;

/**
 * حارس: كل كنترولرات الـ API لازم ترجّع عن طريق ApiResponse بس.
 */
class ControllersUseApiResponseTest extends TestCase
{
    /** بترجّع ملف (ApiResponse::xlsx) مو JSON */
    private const FILE_ACTIONS = ['ProductController@export'];

    public function test_no_raw_json_responses_in_api_controllers(): void
    {
        $forbidden = [
            'response()' => '/\bresponse\(\)/',
            '->response(' => '/->response\(/',
            'new JsonResponse' => '/new\s+JsonResponse/',
            'abort(' => '/\babort(_if|_unless)?\(/',
        ];

        $violations = [];

        foreach (File::allFiles(app_path('Http/Controllers/Api')) as $file) {
            $code = $file->getContents();

            foreach ($forbidden as $label => $pattern) {
                if (preg_match($pattern, $code)) {
                    $violations[] = "{$file->getRelativePathname()} يستعمل {$label}";
                }
            }
        }

        $this->assertSame([], $violations, "استعمل ApiResponse::success/paginated أو ارمِ BusinessException:\n".implode("\n", $violations));
    }

    public function test_every_api_action_returns_json_response(): void
    {
        $bad = [];

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/') || ! is_string($route->getAction('controller'))) {
                continue;
            }

            [$class, $method] = explode('@', $route->getAction('controller'));
            $type = (new ReflectionMethod($class, $method))->getReturnType()?->getName();

            if ($type !== JsonResponse::class && ! in_array(class_basename($class)."@{$method}", self::FILE_ACTIONS, true)) {
                $bad[] = class_basename($class)."@{$method} => ".($type ?? 'بدون نوع');
            }
        }

        $this->assertSame([], $bad);
    }
}
