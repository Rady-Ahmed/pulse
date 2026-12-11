<?php

namespace App\Services;

use App\Models\Monitor;
use Carbon\CarbonInterface;

class UptimeCalculator
{
    /**
     * Calculate sample-based uptime metrics and average response time for a monitor within a period.
     *
     * @return array{total: int, up: int, down: int, percentage: float, avg_response_ms: int|null}
     */
    public function forPeriod(Monitor $monitor, CarbonInterface $from, CarbonInterface $to): array
    {
        $stats = $monitor->checks()
            ->whereBetween('checked_at', [$from, $to])
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN result = 'up' THEN 1 ELSE 0 END) as up_count, AVG(response_time_ms) as avg_ms")
            ->first();

        $total = (int) ($stats->total ?? 0);
        $up = (int) ($stats->up_count ?? 0);
        $avgMs = $stats->avg_ms !== null ? (int) round((float) $stats->avg_ms) : null;

        return [
            'total' => $total,
            'up' => $up,
            'down' => $total - $up,
            'percentage' => $total > 0 ? round(($up / $total) * 100, 2) : 100.0,
            'avg_response_ms' => $avgMs,
        ];
    }
}
