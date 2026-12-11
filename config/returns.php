<?php

return [
    // مدة الإرجاع بالأيام من تاريخ إنهاء الفاتورة (اليوم الأخير محسوب لنهاية اليوم)
    'window_days' => (int) env('RETURN_WINDOW_DAYS', 30),

    // أقل ثقة للذكاء الاصطناعي لتنفيذ المرتجع بالصورة مباشرة بدون تأكيد
    // (ضع 1.1 لتطلب تأكيد المستخدم دائماً عند الإرجاع بالصورة)
    'auto_confirm_confidence' => (float) env('RETURN_AUTO_CONFIRM_CONFIDENCE', 0.85),
];
