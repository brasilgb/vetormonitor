<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('monitor_samples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitor_product_id')->constrained()->cascadeOnDelete();
            $table->string('health')->default('healthy');
            $table->unsignedInteger('response_time_ms')->nullable();
            $table->unsignedInteger('error_count')->default(0);
            $table->unsignedInteger('queue_size')->default(0);
            $table->boolean('scheduler_healthy')->default(true);
            $table->unsignedTinyInteger('cpu_percent')->nullable();
            $table->unsignedTinyInteger('ram_percent')->nullable();
            $table->unsignedBigInteger('disk_total_mb')->nullable();
            $table->unsignedBigInteger('disk_free_mb')->nullable();
            $table->unsignedBigInteger('database_size_mb')->nullable();
            $table->timestamp('recorded_at');
            $table->timestamps();
            $table->index(['monitor_product_id', 'recorded_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('monitor_samples');
    }
};
