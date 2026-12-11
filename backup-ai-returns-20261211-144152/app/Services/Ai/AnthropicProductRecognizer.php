<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Claude (مدفوع) - اختياري، يُفعّل بـ AI_DRIVER=anthropic */
class AnthropicProductRecognizer extends AbstractVisionRecognizer
{
    protected function complete(string $mimeType, string $base64Image, string $prompt): string
    {
        $config = config('ai.drivers.anthropic');

        if (empty($config['api_key'])) {
            throw $this->unavailable('خدمة التعرف على المنتجات غير مفعّلة (ANTHROPIC_API_KEY غير مضبوط).');
        }

        $response = Http::withHeaders([
            'x-api-key' => $config['api_key'],
            'anthropic-version' => '2023-06-01',
        ])->timeout((int) config('ai.timeout'))->post($config['endpoint'], [
            'model' => $config['model'],
            'max_tokens' => 600,
            'system' => self::SYSTEM,
            'messages' => [[
                'role' => 'user',
                'content' => [
                    [
                        'type' => 'image',
                        'source' => ['type' => 'base64', 'media_type' => $mimeType, 'data' => $base64Image],
                    ],
                    ['type' => 'text', 'text' => $prompt],
                ],
            ]],
        ]);

        if ($response->failed()) {
            Log::error('AI recognition failed', ['status' => $response->status(), 'body' => $response->body()]);

            throw $this->unavailable();
        }

        return collect($response->json('content', []))->where('type', 'text')->pluck('text')->implode('');
    }
}
