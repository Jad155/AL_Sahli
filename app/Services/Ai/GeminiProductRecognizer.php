<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Google Gemini (الطبقة المجانية من Google AI Studio).
 * خذ مفتاح مجاني من https://aistudio.google.com/apikey وضعه في GEMINI_API_KEY
 *
 * عند الضغط على الموديل (503) أو تجاوز الحد (429): يعيد المحاولة مع انتظار متزايد،
 * وإذا بقي الخطأ ينتقل للموديل الاحتياطي التالي في GEMINI_FALLBACK_MODELS.
 */
class GeminiProductRecognizer extends AbstractVisionRecognizer
{
    /** أخطاء مؤقتة تستحق إعادة المحاولة أو الانتقال لموديل آخر */
    private const TRANSIENT = [429, 500, 502, 503, 504];

    protected function complete(string $mimeType, string $base64Image, string $prompt): string
    {
        $config = config('ai.drivers.gemini');

        if (empty($config['api_key'])) {
            throw $this->unavailable('خدمة التعرف على المنتجات غير مفعّلة (GEMINI_API_KEY غير مضبوط).');
        }

        $payload = [
            'systemInstruction' => ['parts' => [['text' => self::SYSTEM]]],
            'contents' => [[
                'role' => 'user',
                'parts' => [
                    ['inlineData' => ['mimeType' => $mimeType, 'data' => $base64Image]],
                    ['text' => $prompt],
                ],
            ]],
            'generationConfig' => [
                'temperature' => 0,
                'responseMimeType' => 'application/json',
            ],
        ];

        $models = $this->models($config);
        $lastStatus = null;
        // ميزانية وقت إجمالية لكل المحاولات (حتى ما يضل الطلب معلّق دقائق ويحجز السيرفر)
        $deadline = microtime(true) + max(5, (int) config('ai.total_budget', 45));

        foreach ($models as $model) {
            $remaining = (int) floor($deadline - microtime(true));

            if ($remaining < 3) {
                Log::warning('Gemini time budget exhausted', ['model' => $model]);
                break;
            }

            $response = $this->send($config, $model, $payload, $remaining);

            if ($response !== null && $response->successful()) {
                return collect($response->json('candidates.0.content.parts', []))
                    ->pluck('text')
                    ->filter()
                    ->implode('');
            }

            $lastStatus = $response?->status();

            Log::warning('Gemini model failed, trying next', [
                'model' => $model,
                'status' => $lastStatus,
                'body' => $response?->body(),
            ]);

            // خطأ دائم (مثلاً مفتاح خاطئ 400/403): لا فائدة من تجربة موديل آخر
            if ($response !== null && ! in_array($lastStatus, [...self::TRANSIENT, 404], true)) {
                break;
            }
        }

        Log::error('Gemini recognition failed', ['models' => $models, 'status' => $lastStatus]);

        throw $this->unavailable(match (true) {
            $lastStatus === 429 => 'تم تجاوز حد الطلبات المجاني لخدمة Gemini، انتظر دقيقة وحاول مجدداً.',
            in_array($lastStatus, [400, 401, 403], true) => 'مفتاح Gemini غير صالح أو بدون صلاحية. تحقق من GEMINI_API_KEY.',
            default => 'خدمة Gemini مضغوطة حالياً، حاول بعد قليل.',
        });
    }

    /** الموديل الأساسي ثم الاحتياطيات بدون تكرار */
    private function models(array $config): array
    {
        $fallbacks = array_map('trim', explode(',', (string) ($config['fallback_models'] ?? '')));

        return array_values(array_unique(array_filter([$config['model'], ...$fallbacks])));
    }

    private function send(array $config, string $model, array $payload, int $remaining): ?Response
    {
        $url = rtrim($config['endpoint'], '/').'/models/'.$model.':generateContent';
        // بدون إعادة محاولة إذا الوقت الباقي ما بيكفي
        $retries = $remaining >= 15 ? max(1, (int) ($config['retries'] ?? 3)) : 1;
        $baseDelay = max(0, (int) ($config['retry_delay_ms'] ?? 1000));

        try {
            return Http::withHeaders(['x-goog-api-key' => $config['api_key']])
                // الوقت الباقي مقسوم على المحاولات
                ->timeout(max(3, min((int) config('ai.timeout'), intdiv($remaining, $retries))))
                // انتظار متزايد: 1s ثم 2s ثم 4s ...
                ->retry(
                    $retries,
                    fn (int $attempt) => $baseDelay * (2 ** ($attempt - 1)),
                    fn ($e) => $e instanceof ConnectionException
                        || in_array($e->response?->status(), self::TRANSIENT, true),
                    throw: false,
                )
                ->post($url, $payload);
        } catch (ConnectionException $e) {
            Log::warning('Gemini connection failed', ['model' => $model, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
