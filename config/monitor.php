<?php

return [
    'mode' => env('A1_MONITOR_MODE', 'live'),
    'vetorleads_url' => env('A1_VETORLEADS_URL'),
    'vetorleads_token' => env('A1_VETORLEADS_TOKEN'),
    'poll_seconds' => max(5, (int) env('A1_MONITOR_POLL_SECONDS', 30)),
];
