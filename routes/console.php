<?php

use App\Services\MonitorCollector;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('monitor:collect {--certificates : Força a verificação dos certificados TLS agora}', function (MonitorCollector $collector) {
    if ($this->option('certificates')) {
        $collector->certificates(force: true);
    }
    $result = $collector->run();
    $this->info("Coleta concluída: {$result['products']} produtos, {$result['alerts_opened']} alerta(s) aberto(s), {$result['alerts_resolved']} resolvido(s).");
})->purpose('Coleta disponibilidade, servidor e certificados e atualiza os alertas do A1 Monitor');

Artisan::command('monitor:test-mail', function () {
    $to = config('monitor.alert_mail_to');
    if (! $to) {
        $this->error('A1_MONITOR_ALERT_EMAIL está vazio.');

        return 1;
    }
    Mail::raw("Teste do A1 Monitor.\n\nSe você recebeu esta mensagem, os alertas por e-mail estão funcionando: quedas, containers parados, disco, memória e certificados chegam aqui na abertura e na resolução.\n\n".rtrim((string) config('app.url'), '/').'/monitor/alerts', fn ($message) => $message->to(array_map('trim', explode(',', (string) $to)))->subject('[A1 Monitor] Teste de alerta por e-mail'));
    $this->info('E-mail de teste enviado.');

    return 0;
})->purpose('Envia um e-mail de teste para A1_MONITOR_ALERT_EMAIL');

Schedule::command('monitor:collect')->everyMinute()->withoutOverlapping(5);
