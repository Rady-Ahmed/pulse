<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Incident extends Model
{
    protected $fillable = [
        'monitor_id',
        'started_by_check_id',
        'resolved_by_check_id',
        'status',
        'reason',
        'started_at',
        'resolved_at',
        'duration_seconds',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function monitor(): BelongsTo
    {
        return $this->belongsTo(Monitor::class);
    }

    public function startedByCheck(): BelongsTo
    {
        return $this->belongsTo(MonitorCheck::class, 'started_by_check_id');
    }

    public function resolvedByCheck(): BelongsTo
    {
        return $this->belongsTo(MonitorCheck::class, 'resolved_by_check_id');
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(NotificationLog::class);
    }
}
