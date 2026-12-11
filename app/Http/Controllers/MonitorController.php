<?php

namespace App\Http\Controllers;

use App\Enums\MonitorStatus;
use App\Http\Requests\StoreMonitorRequest;
use App\Models\Monitor;
use App\Models\NotificationLog;
use App\Notifications\AlertChannelWelcomeNotification;
use App\Notifications\MonitorStatusReportNotification;
use App\Services\MonitorCheckService;
use App\Services\UptimeCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class MonitorController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));

        $query = $user->monitors()
            ->with([
                'latestCheck',
                'checks' => fn ($q) => $q->latest('id')->limit(15),
            ])
            ->withCount([
                'checks',
                'incidents as open_incidents_count' => fn ($q) => $q->where('status', 'open'),
            ]);

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('url', 'like', "%{$search}%");
            });
        }

        if ($status === 'paused') {
            $query->where('is_active', false);
        } elseif (in_array($status, ['up', 'down', 'pending'], true)) {
            $query->where('is_active', true)->where('current_status', $status);
        }

        $monitors = $query->latest()->paginate(12)->withQueryString();

        $stats = [
            'total' => $user->monitors()->count(),
            'up' => $user->monitors()->where('is_active', true)->where('current_status', 'up')->count(),
            'down' => $user->monitors()->where('is_active', true)->where('current_status', 'down')->count(),
            'paused' => $user->monitors()->where('is_active', false)->count(),
        ];

        return view('monitors.index', compact('monitors', 'stats', 'search', 'status'));
    }

    public function create(): View
    {
        return view('monitors.create');
    }

    public function store(StoreMonitorRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['public_slug'] = $this->resolvePublicSlug($data['name'], $data['is_public'] ?? false, $data['public_slug'] ?? null);

        $monitor = $request->user()->monitors()->create([
            ...$data,
            'next_check_at' => now(),
            'current_status' => MonitorStatus::Pending,
        ]);

        $channel = $monitor->alertChannels()->create([
            'type' => 'email',
            'destination' => $request->user()->email,
            'is_enabled' => true,
        ]);

        try {
            $channel->notify(new AlertChannelWelcomeNotification($monitor));
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()
            ->route('monitors.show', $monitor)
            ->with('status', 'Monitor created and welcome alert dispatched. Run "Check Now" or wait for the scheduler.');
    }

    public function show(Monitor $monitor, UptimeCalculator $calculator): View
    {
        $this->authorize('view', $monitor);

        $monitor->load([
            'checks' => fn ($q) => $q->latest('id')->limit(30),
            'incidents' => fn ($q) => $q->latest('started_at')->limit(15),
            'alertChannels',
        ]);

        $uptime = $calculator->forPeriod($monitor, now()->subDays(30), now());

        $notificationLogs = NotificationLog::query()
            ->with('alertChannel:id,type,destination')
            ->whereIn('incident_id', $monitor->incidents()->pluck('id'))
            ->latest('sent_at')
            ->limit(15)
            ->get();

        $chronologicalChecks = $monitor->checks->reverse()->values();
        $chartLabels = $chronologicalChecks->map(fn ($c) => $c->checked_at->format('H:i:s'))->values();
        $chartLatencies = $chronologicalChecks->map(fn ($c) => (int) ($c->response_time_ms ?? 0))->values();
        $chartResults = $chronologicalChecks->map(fn ($c) => $c->result)->values();

        return view('monitors.show', compact(
            'monitor',
            'uptime',
            'notificationLogs',
            'chronologicalChecks',
            'chartLabels',
            'chartLatencies',
            'chartResults'
        ));
    }

    public function edit(Monitor $monitor): View
    {
        $this->authorize('update', $monitor);

        return view('monitors.edit', compact('monitor'));
    }

    public function update(StoreMonitorRequest $request, Monitor $monitor): RedirectResponse
    {
        $this->authorize('update', $monitor);

        $data = $request->validated();
        $data['public_slug'] = $this->resolvePublicSlug(
            $data['name'],
            $data['is_public'] ?? false,
            $data['public_slug'] ?? $monitor->public_slug
        );

        $monitor->update($data);

        return redirect()
            ->route('monitors.show', $monitor)
            ->with('status', 'Monitor settings updated.');
    }

    public function toggle(Monitor $monitor): RedirectResponse
    {
        $this->authorize('update', $monitor);

        $newState = ! $monitor->is_active;
        $monitor->update([
            'is_active' => $newState,
            'next_check_at' => $newState ? now() : null,
        ]);

        return back()->with('status', $newState ? 'Monitor resumed.' : 'Monitor paused.');
    }

    public function checkNow(Request $request, Monitor $monitor, MonitorCheckService $checkService): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $monitor);
        abort_unless($monitor->is_active, 422, 'Resume this monitor before running a check.');

        $check = $checkService->check($monitor);
        $monitor->refresh();

        $summary = $check->result === 'up'
            ? sprintf('Check completed: UP (HTTP %s · %d ms)', $check->http_status_code ?? '—', $check->response_time_ms)
            : sprintf('Check completed: DOWN (%s · %d ms)', $check->error_message ?? 'Failed', $check->response_time_ms);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $summary,
                'result' => $check->result,
                'current_status' => $monitor->current_status?->value ?? 'pending',
                'http_status_code' => $check->http_status_code,
                'response_time_ms' => $check->response_time_ms,
                'error_message' => $check->error_message,
                'checked_at' => $check->checked_at?->toIso8601String(),
            ]);
        }

        return back()->with('status', $summary);
    }

    public function sendReport(Monitor $monitor, UptimeCalculator $calculator): RedirectResponse
    {
        $this->authorize('view', $monitor);

        $channels = $monitor->alertChannels()->where('is_enabled', true)->get();

        if ($channels->isEmpty()) {
            return back()->withErrors([
                'report' => 'No enabled alert channels found for this monitor. Add an Email or Telegram channel first.',
            ]);
        }

        $uptime = $calculator->forPeriod($monitor, now()->subDays(30), now());

        try {
            Notification::send($channels, new MonitorStatusReportNotification($monitor, $uptime, '30-Day'));

            return back()->with('status', "Status report sent to {$channels->count()} enabled alert channel(s).");
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors([
                'report' => 'Failed sending status report: ' . (preg_replace('/bot[0-9]+:[A-Za-z0-9_-]+/', 'bot[REDACTED]', $e->getMessage()) ?? $e->getMessage()),
            ]);
        }
    }

    public function exportChecksCsv(Monitor $monitor): StreamedResponse
    {
        $this->authorize('view', $monitor);

        $filename = Str::slug($monitor->name) . '-checks-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($monitor): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['ID', 'Result', 'HTTP Status', 'Response Time (ms)', 'Error Type', 'Error Message', 'Checked At (UTC)']);

            $monitor->checks()->orderByDesc('id')->chunk(500, function ($checks) use ($handle): void {
                foreach ($checks as $check) {
                    fputcsv($handle, [
                        $check->id,
                        $check->result,
                        $check->http_status_code,
                        $check->response_time_ms,
                        $check->error_type,
                        $check->error_message,
                        $check->checked_at?->toDateTimeString(),
                    ]);
                }
            });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportIncidentsCsv(Monitor $monitor): StreamedResponse
    {
        $this->authorize('view', $monitor);

        $filename = Str::slug($monitor->name) . '-incidents-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($monitor): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['ID', 'Status', 'Reason', 'Started At (UTC)', 'Resolved At (UTC)', 'Duration (seconds)']);

            $monitor->incidents()->orderByDesc('id')->chunk(200, function ($incidents) use ($handle): void {
                foreach ($incidents as $incident) {
                    fputcsv($handle, [
                        $incident->id,
                        $incident->status,
                        $incident->reason,
                        $incident->started_at?->toDateTimeString(),
                        $incident->resolved_at?->toDateTimeString(),
                        $incident->duration_seconds,
                    ]);
                }
            });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function destroy(Monitor $monitor): RedirectResponse
    {
        $this->authorize('delete', $monitor);
        $monitor->delete();

        return redirect()
            ->route('monitors.index')
            ->with('status', 'Monitor deleted.');
    }

    private function resolvePublicSlug(string $name, bool $isPublic, ?string $requestedSlug): ?string
    {
        if (! $isPublic && empty($requestedSlug)) {
            return null;
        }

        if (! empty($requestedSlug)) {
            return Str::slug($requestedSlug) ?: Str::lower(Str::random(10));
        }

        $base = Str::slug($name) ?: 'monitor';

        return Str::limit($base, 54, '') . '-' . Str::lower(Str::random(6));
    }
}
