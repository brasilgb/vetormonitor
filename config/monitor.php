<?php

return [
    'mode' => env('A1_MONITOR_MODE', 'live'),
    // Origens de conexões WhatsApp (dashboard e visão Produtos).
    'providers' => [
        'vetorleads' => ['name' => 'VetorLeads', 'url' => env('A1_VETORLEADS_URL'), 'token' => env('A1_VETORLEADS_TOKEN')],
        'vetoros' => ['name' => 'VetorOS', 'url' => env('A1_VETOROS_URL'), 'token' => env('A1_VETOROS_TOKEN')],
    ],
    // Produtos monitorados só pelo health check da aplicação (GET /up do Laravel) pela rede interna.
    'health_checks' => [
        'vetorsales' => ['name' => 'VetorSales', 'url' => env('A1_VETORSALES_URL')],
        'vetorsmart' => ['name' => 'VetorSmart', 'url' => env('A1_VETORSMART_URL')],
        'vetorflex' => ['name' => 'VetorFlex', 'url' => env('A1_VETORFLEX_URL')],
    ],
    // Visão Produtos: exatamente estes produtos, nesta ordem.
    'products' => ['vetoros', 'vetorsales', 'vetorsmart', 'vetorflex', 'vetorleads'],
    'poll_seconds' => max(5, (int) env('A1_MONITOR_POLL_SECONDS', 30)),
];
