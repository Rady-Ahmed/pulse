<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Notifications\Notifiable;

class AlertChannel extends Model
{
    use Notifiable;

    protected $fillable = [
        'monitor_id',
        'type',
        'destination',
        'secret',
        'is_enabled',
    ];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'is_enabled' => 'boolean',
        ];
    }

    public function monitor(): BelongsTo
    {
        return $this->belongsTo(Monitor::class);
    }

    public function routeNotificationForMail(): ?string
    {
        return $this->type === 'email' ? $this->destination : null;
    }
}
