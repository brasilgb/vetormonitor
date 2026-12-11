<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $key
 * @property string $severity
 * @property string $category
 * @property string $title
 * @property ?string $detail
 * @property ?string $link
 * @property CarbonInterface $opened_at
 * @property CarbonInterface $last_seen_at
 * @property ?CarbonInterface $resolved_at
 */
class MonitorAlert extends Model
{
    public $timestamps = false;

    protected $fillable = ['key', 'severity', 'category', 'title', 'detail', 'link', 'opened_at', 'last_seen_at', 'resolved_at'];

    protected function casts(): array
    {
        return ['opened_at' => 'datetime', 'last_seen_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    /** @param Builder<MonitorAlert> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('resolved_at');
    }

    /** @return array<string, mixed> */
    public function toPanel(): array
    {
        return [
            'id' => $this->id,
            'severity' => $this->severity,
            'category' => $this->category,
            'title' => $this->title,
            'detail' => $this->detail,
            'link' => $this->link,
            'opened_at' => $this->opened_at->utc()->toIso8601String(),
            'resolved_at' => $this->resolved_at?->utc()->toIso8601String(),
            'duration_seconds' => (int) $this->opened_at->diffInSeconds($this->resolved_at ?? now(), true),
        ];
    }
}
