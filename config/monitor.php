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

    // Coletor (php artisan monitor:collect, agendado a cada minuto pelo scheduler).
    'collector' => [
        // Sem execução há mais que isto: o painel avisa que os dados estão parados.
        'stale_after_seconds' => 180,
        'retention_days' => (int) env('A1_MONITOR_RETENTION_DAYS', 8),
        // /proc do host: dentro do container, /proc/loadavg e /proc/meminfo refletem a VPS inteira.
        'proc_path' => env('A1_MONITOR_PROC_PATH', '/proc'),
        'disk_path' => env('A1_MONITOR_DISK_PATH', '/'),
    ],

    // Limiares dos alertas automáticos.
    'thresholds' => [
        'down_after_failures' => 2,      // falhas consecutivas para declarar "fora do ar"
        'slow_ms' => 2000,               // resposta lenta (3 verificações seguidas)
        'disk_warning' => 80, 'disk_critical' => 90,
        'memory_warning' => 90,
        'load_per_cpu_warning' => 1.5,   // load de 1 min / núcleos, sustentado por 5 minutos
        'cert_warning_days' => 14, 'cert_critical_days' => 5,
    ],

    // Certificados TLS conferidos no próprio nginx (o que o visitante recebe), por SNI.
    'tls' => [
        'host' => env('A1_MONITOR_TLS_HOST', 'nginx'),
        'port' => (int) env('A1_MONITOR_TLS_PORT', 443),
        'domains' => array_values(array_filter(array_map('trim', explode(',', (string) env('A1_MONITOR_TLS_DOMAINS', ''))))),
        'check_every_minutes' => 60,
    ],

    // Containers lidos pelo a1-docker-proxy (só leitura). Vazio = recurso desligado.
    'containers' => [
        'docker_url' => env('A1_MONITOR_DOCKER_URL'),
        'projects' => array_values(array_filter(array_map('trim', explode(',', (string) env('A1_MONITOR_CONTAINER_PROJECTS', 'infra-abrasil'))))),
        // Serviço sem container rodando por este número de coletas seguidas = alerta (absorve o recreate do deploy).
        'down_after_checks' => 2,
        // Reinício automático é alerta só se o container rodou menos que isto antes de sair (queda)
        // ou se reiniciou 3+ vezes na janela. Saída planejada (queue:work --max-time) não alerta.
        'short_run_minutes' => 10,
        'restart_window_minutes' => 15,
        // Serviço sumido por mais que isto deixa de ser esperado (foi removido de propósito).
        'forget_after_minutes' => 60,
    ],

    // Fuso dos horários escritos nos textos dos alertas (a interface usa o fuso do navegador).
    'display_timezone' => env('A1_MONITOR_TIMEZONE', 'America/Sao_Paulo'),

    // E-mail para alertas (abertura de crítico/aviso e resolução). Vazio = só no painel.
    'alert_mail_to' => env('A1_MONITOR_ALERT_EMAIL'),
];
