<?php

use Illuminate\Support\Facades\Schedule;

// بتشتغل بـ php artisan schedule:work (docker/start.sh بيشغّلها مع السيرفر)
Schedule::command('invoices:expire-drafts')->everyMinute()->withoutOverlapping(10);

// نسخة احتياطية يومية عن قاعدة البيانات لمخزن برّا السيرفر
Schedule::command('backup:database')
    ->dailyAt(config('backup.time'))
    ->timezone('Asia/Damascus')
    ->withoutOverlapping(60);
