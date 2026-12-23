<?php

return [
    // مدة المسودة بالدقائق من وقت ما تنفتح: إذا ما خلصت بتنلغى لحالها وبيرجع مخزونها (0 = بلا مدة)
    'draft_ttl_minutes' => (int) env('DRAFT_TTL_MINUTES', 120),
];
