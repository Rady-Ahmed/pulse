<?php

namespace App\Http\Controllers;

use App\Models\Monitor;
use App\Services\UptimeCalculator;
use Illuminate\View\View;

class PublicStatusController extends Controller
{
    public function show(string $slug, UptimeCalculator $calculator): View
    {
        $monitor = Monitor::query()
            ->where('public_slug', $slug)
            ->where('is_public', true)
            ->firstOrFail();

        $monitor->load([
            'checks' => fn ($q) => $q->latest('id')->limit(30),
            'incidents' => fn ($q) => $q->latest('started_at')->limit(10),
        ]);

        $uptime = $calculator->forPeriod($monitor, now()->subDays(30), now());
        $chronologicalChecks = $monitor->checks->reverse()->values();

        return view('status.show', [
            'monitor' => $monitor,
            'uptime' => $uptime,
            'chronologicalChecks' => $chronologicalChecks,
            'chartLabels' => $chronologicalChecks->map(fn ($c) => $c->checked_at->format('H:i'))->values(),
            'chartLatencies' => $chronologicalChecks->map(fn ($c) => (int) ($c->response_time_ms ?? 0))->values(),
        ]);
    }
}
