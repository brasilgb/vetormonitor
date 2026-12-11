<?php

namespace App\Models;

use Database\Factories\MonitorEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonitorEvent extends Model
{
    /** @use HasFactory<MonitorEventFactory> */
    use HasFactory;

    protected $fillable = ['monitor_product_id', 'monitor_tenant_id', 'type', 'message', 'metadata', 'occurred_at'];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'occurred_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(MonitorProduct::class, 'monitor_product_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(MonitorTenant::class, 'monitor_tenant_id');
    }
}
