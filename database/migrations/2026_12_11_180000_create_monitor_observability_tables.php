<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Histórico gravado pelo coletor (monitor:collect, a cada minuto): verificações de cada produto,
     * amostras do servidor e alertas abertos/resolvidos.
     */
    public function up(): void
    {
        Schema::create('monitor_checks', function (Blueprint $table) {
            $table->id();
            $table->string('target', 40);
            $table->boolean('ok');
            $table->unsignedInteger('response_ms')->nullable();
            $table->timestamp('checked_at');
            $table->index(['target', 'checked_at']);
            $table->index('checked_at');
        });

        Schema::create('monitor_host_samples', function (Blueprint $table) {
            $table->id();
            $table->float('load1')->nullable();
            $table->unsignedSmallInteger('cpu_count')->nullable();
            $table->float('mem_used_pct')->nullable();
            $table->unsignedInteger('mem_total_mb')->nullable();
            $table->float('swap_used_pct')->nullable();
            $table->float('disk_used_pct')->nullable();
            $table->float('disk_total_gb')->nullable();
            $table->unsignedInteger('db_ms')->nullable();
            $table->unsignedBigInteger('uptime_seconds')->nullable();
            $table->timestamp('recorded_at')->index();
        });

        Schema::create('monitor_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('key', 120);
            $table->string('severity', 10);
            $table->string('category', 20);
            $table->string('title');
            $table->string('detail', 500)->nullable();
            $table->string('link', 120)->nullable();
            $table->timestamp('opened_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('resolved_at')->nullable();
            $table->index(['key', 'resolved_at']);
            $table->index('opened_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitor_alerts');
        Schema::dropIfExists('monitor_host_samples');
        Schema::dropIfExists('monitor_checks');
    }
};
