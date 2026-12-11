<?php

namespace App\Models;

use Database\Factories\MonitorProductFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MonitorProduct extends Model
{
    /** @use HasFactory<MonitorProductFactory> */
    use HasFactory;

    protected $fillable = ['name', 'slug', 'environment', 'version', 'telemetry_paused'];

    protected function casts(): array
    {
        return ['telemetry_paused' => 'boolean'];
    }

    public function samples(): HasMany
    {
        return $this->hasMany(MonitorSample::class);
    }

    public function tenants(): HasMany
    {
        return $this->hasMany(MonitorTenant::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(MonitorEvent::class);
    }
}
