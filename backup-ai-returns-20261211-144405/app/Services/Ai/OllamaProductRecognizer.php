<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Ollama: موديل رؤية مفتوح المصدر يعمل محلياً (مجاني بالكامل وبدون إنترنت).
 * التثبيت: https://ollama.com ثم:  ollama pull qwen2.5vl:7b
 */
class OllamaProductRecognizer extends AbstractVisionRecognizer
{
    protected function complete(string $mimeType, string $base64Image, string $prompt): string
    {
        $config = config('ai.drivers.ollama');

        try {
            $response = Http::timeout((int) $config['timeout'])
                ->post(rtrim($config['host'], '/').'/api/chat', [
                    'model' => $config['model'],
                    'stream' => false,
                    'format' => 'json',
                    'options' => [
                        'temperature' => 0,
                        'num_ctx' => (int) $config['num_ctx'],
                    ],
                    'messages' => [
                        ['role' => 'system', 'content' => self::SYSTEM],
                        ['role' => 'user', 'content' => $prompt, 'images' => [$base64Image]],
                    ],
                ]);
        } catch (ConnectionException $e) {
            Log::error('Ollama connection failed', ['error' => $e->getMessage()]);

            throw $this->unavailable('خادم Ollama غير شغّال. شغّله بالأمر: ollama serve');
        }

        if ($response->failed()) {
            Log::error('Ollama recognition failed', ['status' => $response->status(), 'body' => $response->body()]);

            throw $this->unavailable(
                $response->status() === 404
                    ? "الموديل {$config['model']} غير منزّل. نفّذ: ollama pull {$config['model']}"
                    : 'تعذر التعرف على المنتج عبر Ollama، حاول لاحقاً.'
            );
        }

        return (string) $response->json('message.content', '');
    }
}
