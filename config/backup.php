<?php

return [
    // وين بتنحفظ النسخ (config/filesystems.php): backups = مخزن S3 برّا Railway، أو local للتجربة على جهازك
    'disk' => env('BACKUP_DISK', 'backups'),

    // كم يوم بتضل النسخة
    'keep_days' => (int) env('BACKUP_KEEP_DAYS', 30),

    // الوقت اليومي بتوقيت دمشق
    'time' => env('BACKUP_TIME', '03:00'),

    // هالجداول بينحفظ شكلها بس بدون بياناتها (جلسات ورموز دخول: بعد الاسترجاع الكل بيسجّل دخول من جديد)
    'structure_only' => [
        'personal_access_tokens', 'password_reset_tokens', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches',
    ],
];
