<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Google Gemini (الطبقة المجانية من Google AI Studio).
 * خذ مفتاح مجاني من https://aistudio.google.com/apikey وضعه في GEMINI_API_KEY
 */
class GeminiProductRecognizer extends AbstractVisionRecognizer
{
    protected function complete(string $mimeType, string $base64Image, string $prompt): string
    {
        $config = config('ai.drivers.gemini');

        if (empty($config['api_key'])) {
            throw $this->unavailable('خدمة التعرف على المنتجات غير مفعّلة (GEMINI_API_KEY غير مضبوط).');
        }

        $url = rtrim($config['endpoint'], '/').'/models/'.$config['model'].':generateContent';

        $response = Http::withHeaders(['x-goog-api-key' => $config['api_key']])
            ->timeout((int) config('ai.timeout'))
            ->post($url, [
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
            ]);

        if ($response->status() === 429) {
            throw $this->unavailable('تم تجاوز حد الطلبات المجاني لخدمة Gemini، انتظر دقيقة وحاول مجدداً.');
        }

        if ($response->failed()) {
            Log::error('Gemini recognition failed', ['status' => $response->status(), 'body' => $response->body()]);

            throw $this->unavailable();
        }

        return collect($response->json('candidates.0.content.parts', []))
            ->pluck('text')
            ->filter()
            ->implode('');
    }
}
