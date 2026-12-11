<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property ?float $load1
 * @property ?int $cpu_count
 * @property ?float $mem_used_pct
 * @property ?int $mem_total_mb
 * @property ?float $swap_used_pct
 * @property ?float $disk_used_pct
 * @property ?float $disk_total_gb
 * @property ?int $db_ms
 * @property ?int $uptime_seconds
 * @property CarbonInterface $recorded_at
 */
class MonitorHostSample extends Model
{
    public $timestamps = false;

    protected $fillable = ['load1', 'cpu_count', 'mem_used_pct', 'mem_total_mb', 'swap_used_pct', 'disk_used_pct', 'disk_total_gb', 'db_ms', 'uptime_seconds', 'recorded_at'];

    protected function casts(): array
    {
        return [
            'load1' => 'float', 'cpu_count' => 'integer', 'mem_used_pct' => 'float', 'mem_total_mb' => 'integer',
            'swap_used_pct' => 'float', 'disk_used_pct' => 'float', 'disk_total_gb' => 'float', 'db_ms' => 'integer',
            'uptime_seconds' => 'integer', 'recorded_at' => 'datetime',
        ];
    }
}
