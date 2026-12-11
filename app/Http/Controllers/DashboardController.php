<?php

namespace App\Http\Controllers;

use App\Models\Incident;
use App\Models\MonitorCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $payload = $this->buildPayload($request);

        return view('dashboard', $payload);
    }

    public function live(Request $request): JsonResponse
    {
        $payload = $this->buildPayload($request);

        return response()->json([
            'stats' => $payload['stats'],
            'monitors' => $payload['monitors']->map(function ($monitor): array {
                return [
                    'id' => $monitor->id,
                    'name' => $monitor->name,
                    'url' => $monitor->url,
                    'is_active' => $monitor->is_active,
                    'status' => $monitor->is_active ? ($monitor->current_status?->value ?? 'pending') : 'paused',
                    'response_time_ms' => $monitor->latestCheck?->response_time_ms,
                    'last_checked_human' => $monitor->last_checked_at?->diffForHumans() ?? 'Not yet',
                    'bars' => $monitor->checks->reverse()->values()->map(fn ($c) => [
                        'result' => $c->result,
                        'ms' => $c->response_time_ms,
                    ]),
                ];
            }),
            'recent_checks' => $payload['recentChecks']->map(fn ($c) => [
                'monitor_id' => $c->monitor_id,
                'monitor_name' => $c->monitor?->name ?? '—',
                'result' => $c->result,
                'http_status_code' => $c->http_status_code,
                'response_time_ms' => $c->response_time_ms,
                'checked_human' => $c->checked_at?->diffForHumans(),
            ]),
            'updated_at' => now()->format('H:i:s'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(Request $request): array
    {
        $user = $request->user();
        $monitorIds = $user->monitors()->pluck('id');

        $totalMonitors = $monitorIds->count();
        $upMonitors = $user->monitors()->where('is_active', true)->where('current_status', 'up')->count();
        $downMonitors = $user->monitors()->where('is_active', true)->where('current_status', 'down')->count();
        $pausedMonitors = $user->monitors()->where('is_active', false)->count();

        $checkAggregate = MonitorCheck::query()
            ->whereIn('monitor_id', $monitorIds)
            ->where('checked_at', '>=', now()->subDays(30))
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN result = 'up' THEN 1 ELSE 0 END) as up_count, AVG(response_time_ms) as avg_ms")
            ->first();

        $totalChecks = (int) ($checkAggregate->total ?? 0);
        $upChecks = (int) ($checkAggregate->up_count ?? 0);
        $avgResponseMs = $checkAggregate?->avg_ms !== null ? (int) round((float) $checkAggregate->avg_ms) : null;
        $uptimePercentage = $totalChecks > 0 ? round(($upChecks / $totalChecks) * 100, 2) : null;

        $stats = [
            'total' => $totalMonitors,
            'up' => $upMonitors,
            'down' => $downMonitors,
            'paused' => $pausedMonitors,
            'avg_response_ms' => $avgResponseMs,
            'uptime_percentage' => $uptimePercentage,
        ];

        $monitors = $user->monitors()
            ->with([
                'latestCheck',
                'checks' => fn ($q) => $q->latest('id')->limit(20),
            ])
            ->withCount(['incidents as open_incidents_count' => fn ($q) => $q->where('status', 'open')])
            ->latest()
            ->limit(8)
            ->get();

        $recentChecks = MonitorCheck::query()
            ->with('monitor:id,name,url')
            ->whereIn('monitor_id', $monitorIds)
            ->latest('checked_at')
            ->limit(10)
            ->get();

        $latestIncidents = Incident::query()
            ->with('monitor:id,name,url')
            ->whereIn('monitor_id', $monitorIds)
            ->latest('started_at')
            ->limit(8)
            ->get();

        return compact('stats', 'monitors', 'recentChecks', 'latestIncidents');
    }
}
