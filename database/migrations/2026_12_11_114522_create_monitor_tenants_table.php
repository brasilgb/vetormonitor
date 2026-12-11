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
        Schema::create('monitor_tenants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitor_product_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('kind')->default('SaaS');
            $table->unsignedInteger('registered_users')->default(0);
            $table->unsignedInteger('active_users')->default(0);
            $table->unsignedInteger('active_connections')->default(0);
            $table->unsignedInteger('peak_connections')->default(0);
            $table->unsignedInteger('connection_limit')->nullable();
            $table->unsignedInteger('blocked_attempts')->default(0);
            $table->timestamps();
            $table->index(['monitor_product_id', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('monitor_tenants');
    }
};
