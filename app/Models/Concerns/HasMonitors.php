<?php

namespace App\Models\Concerns;

use App\Models\Monitor;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait HasMonitors
{
    public function monitors(): HasMany
    {
        return $this->hasMany(Monitor::class);
    }
}
