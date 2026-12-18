<?php

return [
    'url' => env('MUSE_WEBHOOK_URL'),
    'secret' => env('MUSE_WEBHOOK_SECRET'),
    'timeout' => (int) env('MUSE_WEBHOOK_TIMEOUT', 5),
];
