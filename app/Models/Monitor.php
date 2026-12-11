<?php

namespace App\Models;

use App\Enums\MonitorStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Monitor extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'url',
        'method',
        'interval_seconds',
        'timeout_seconds',
        'expected_status_code',
        'expected_keyword',
        'failure_threshold',
        'is_active',
        'current_status',
        'last_checked_at',
        'next_check_at',
        'ssl_expires_at',
        'ssl_issuer',
        'ssl_checked_at',
        'ssl_last_alert_days',
        'is_public',
        'public_slug',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_public' => 'boolean',
            'last_checked_at' => 'datetime',
            'next_check_at' => 'datetime',
            'ssl_expires_at' => 'datetime',
            'ssl_checked_at' => 'datetime',
            'current_status' => MonitorStatus::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function checks(): HasMany
    {
        return $this->hasMany(MonitorCheck::class);
    }

    public function latestCheck(): HasOne
    {
        return $this->hasOne(MonitorCheck::class)->latestOfMany('id');
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class);
    }

    public function alertChannels(): HasMany
    {
        return $this->hasMany(AlertChannel::class);
    }

    public function scopeDue(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->where(function (Builder $q): void {
                $q->whereNull('next_check_at')
                    ->orWhere('next_check_at', '<=', now());
            });
    }

    public function sslDaysRemaining(): ?int
    {
        if (! $this->ssl_expires_at) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($this->ssl_expires_at->copy()->startOfDay(), false);
    }
}
