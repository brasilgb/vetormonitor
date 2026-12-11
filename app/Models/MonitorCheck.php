<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $target
 * @property bool $ok
 * @property ?int $response_ms
 * @property CarbonInterface $checked_at
 * @property-read int $total
 * @property-read int $ok_count
 */
class MonitorCheck extends Model
{
    public $timestamps = false;

    protected $fillable = ['target', 'ok', 'response_ms', 'checked_at'];

    protected function casts(): array
    {
        return ['ok' => 'boolean', 'response_ms' => 'integer', 'checked_at' => 'datetime'];
    }
}
