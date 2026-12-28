<?php

return [
    // الـ API بس، صفحات الويب ما بيلزمها CORS
    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    // CORS_ALLOWED_ORIGINS=http://localhost:5173,https://dental-admin-du0.pages.dev (بلا / بالآخر)
    'allowed_origins' => array_values(array_filter(array_map(
        fn (string $origin) => rtrim(trim($origin), '/'),
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', 'http://localhost:5173,https://dental-admin-du0.pages.dev')),
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 3600,

    // التوكن بيمشي بالـ Authorization header، ما في cookies
    'supports_credentials' => false,
];
