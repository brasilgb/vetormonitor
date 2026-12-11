<?php

use App\Services\MonitorCollector;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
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

Schedule::command('monitor:collect')->everyMinute()->withoutOverlapping(5);
