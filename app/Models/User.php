<?php

namespace App\Models;

use App\Models\Concerns\HasMonitors;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasMonitors;

    protected $fillable = [
        'name',
        'email',
        'password',
        'report_frequency',
        'last_report_sent_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_report_sent_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
