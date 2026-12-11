<?php

return [
    /*
    | المحرك المستخدم للتعرف على المنتج من الصورة:
    | gemini    => مجاني (Google AI Studio free tier) - يحتاج GEMINI_API_KEY فقط
    | ollama    => مجاني 100% ويعمل محلياً على جهازك/سيرفرك (بدون إنترنت وبدون مفتاح)
    | anthropic => مدفوع (Claude)
    */
    'driver' => env('AI_DRIVER', 'gemini'),

    'timeout' => (int) env('AI_TIMEOUT', 60),

    // أقل ثقة لإضافة الصنف تلقائياً للفاتورة (ضع 1.1 لتعطيل الإضافة التلقائية)
    'auto_add_confidence' => (float) env('AI_AUTO_ADD_CONFIDENCE', 0.80),

    // أقصى عدد منتجات تُرسل للذكاء الاصطناعي كقائمة مرجعية
    'max_catalog' => (int) env('AI_MAX_CATALOG', 500),

    'drivers' => [
        'gemini' => [
            'api_key' => env('GEMINI_API_KEY'),
            'model' => env('GEMINI_MODEL', 'gemini-3.1-flash-lite'),
            // موديلات احتياطية مجانية (بالترتيب) إذا كان الأساسي مضغوطاً (503) أو تجاوزت حده (429)
            'fallback_models' => env('GEMINI_FALLBACK_MODELS', 'gemini-2.5-flash-lite,gemini-2.5-flash'),
            // عدد المحاولات لكل موديل، والانتظار الأول بالميلي ثانية (يتضاعف كل مرة)
            'retries' => (int) env('GEMINI_RETRIES', 3),
            'retry_delay_ms' => (int) env('GEMINI_RETRY_DELAY_MS', 1000),
            'endpoint' => env('GEMINI_ENDPOINT', 'https://generativelanguage.googleapis.com/v1beta'),
        ],

        'ollama' => [
            'host' => env('OLLAMA_HOST', 'http://127.0.0.1:11434'),
            'model' => env('OLLAMA_MODEL', 'qwen2.5vl:7b'),
            // نافذة السياق: كبّرها إذا كان عندك منتجات كثيرة
            'num_ctx' => (int) env('OLLAMA_NUM_CTX', 8192),
            // الموديل المحلي أبطأ، لذلك مهلة أطول
            'timeout' => (int) env('OLLAMA_TIMEOUT', 180),
        ],

        'anthropic' => [
            'api_key' => env('ANTHROPIC_API_KEY'),
            'model' => env('ANTHROPIC_MODEL', 'claude-sonnet-5-5'),
            'endpoint' => 'https://api.anthropic.com/v1/messages',
        ],
    ],
];
