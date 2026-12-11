<?php

namespace App\Models;

use Database\Factories\MonitorTenantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MonitorTenant extends Model
{
    /** @use HasFactory<MonitorTenantFactory> */
    use HasFactory;

    protected $fillable = ['monitor_product_id', 'name', 'kind', 'registered_users', 'active_users', 'active_connections', 'peak_connections', 'connection_limit', 'blocked_attempts'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(MonitorProduct::class, 'monitor_product_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(MonitorEvent::class);
    }
}
