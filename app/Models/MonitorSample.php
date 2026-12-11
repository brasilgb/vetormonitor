<?php

namespace App\Models;

use Database\Factories\MonitorSampleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonitorSample extends Model
{
    /** @use HasFactory<MonitorSampleFactory> */
    use HasFactory;

    protected $fillable = ['monitor_product_id', 'health', 'response_time_ms', 'error_count', 'queue_size', 'scheduler_healthy', 'cpu_percent', 'ram_percent', 'disk_total_mb', 'disk_free_mb', 'database_size_mb', 'recorded_at'];

    protected function casts(): array
    {
        return ['scheduler_healthy' => 'boolean', 'recorded_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(MonitorProduct::class, 'monitor_product_id');
    }
}
