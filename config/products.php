<?php

return [
    'search' => [
        /*
        | طريقة البحث عن المنتجات:
        | auto     => FULLTEXT على MySQL/MariaDB، و LIKE على غيرها (sqlite بالاختبارات)
        | fulltext => FULLTEXT دائماً (MySQL/MariaDB فقط)
        | like     => LIKE على عمود search_text (مثلاً TiDB يلي ما بيدعم FULLTEXT)
        */
        'driver' => env('PRODUCT_SEARCH_DRIVER', 'auto'),

        // أقصر كلمة بيفهرسها FULLTEXT (innodb_ft_min_token_size الافتراضي = 3)
        'min_token' => (int) env('PRODUCT_SEARCH_MIN_TOKEN', 3),

        // أقصى عدد نتائج لرابط البحث الفوري products/search
        'max_suggestions' => (int) env('PRODUCT_SEARCH_MAX_SUGGESTIONS', 30),
    ],
];
