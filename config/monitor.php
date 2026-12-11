<?php

return [
    'mode' => env('A1_MONITOR_MODE', 'live'),
    'providers' => [
        'vetorleads' => ['name' => 'VetorLeads', 'url' => env('A1_VETORLEADS_URL'), 'token' => env('A1_VETORLEADS_TOKEN')],
        'vetoros' => ['name' => 'VetorOS', 'url' => env('A1_VETOROS_URL'), 'token' => env('A1_VETOROS_TOKEN')],
    ],
    'poll_seconds' => max(5, (int) env('A1_MONITOR_POLL_SECONDS', 30)),
];
