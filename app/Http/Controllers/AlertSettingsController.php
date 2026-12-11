<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAlertChannelRequest;
use App\Models\NotificationLog;
use App\Notifications\AccountSummaryReportNotification;
use App\Notifications\AlertChannelWelcomeNotification;
use App\Services\UptimeCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class AlertSettingsController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $monitors = $user->monitors()
            ->with(['alertChannels' => fn ($q) => $q->orderBy('type')->orderBy('destination')])
            ->orderBy('name')
            ->get();

        $monitorIds = $monitors->pluck('id');

        $notificationLogs = NotificationLog::query()
            ->with(['incident.monitor:id,name', 'alertChannel:id,type,destination'])
            ->whereHas('incident', fn ($q) => $q->whereIn('monitor_id', $monitorIds))
            ->latest('sent_at')
            ->limit(25)
            ->get();

        $loggedMailPreview = $this->readRecentMailLogPreview();

        return view('alert-settings.index', compact('user', 'monitors', 'notificationLogs', 'loggedMailPreview'));
    }

    public function store(StoreAlertChannelRequest $request): RedirectResponse
    {
        $request->validate([
            'monitor_id' => ['required', 'integer'],
        ]);

        $monitor = $request->user()->monitors()->findOrFail($request->integer('monitor_id'));
        $data = $request->validated();

        $channel = $monitor->alertChannels()->updateOrCreate(
            [
                'type' => $data['type'],
                'destination' => $data['destination'],
            ],
            [
                'secret' => $data['type'] === 'telegram' ? $data['secret'] : null,
                'is_enabled' => true,
            ]
        );

        try {
            $channel->notify(new AlertChannelWelcomeNotification($monitor));

            return back()->with('status', "Alert channel saved for {$monitor->name} and welcome confirmation was sent.");
        } catch (Throwable $e) {
            report($e);
            $msg = $channel->secret ? str_replace($channel->secret, '[REDACTED]', $e->getMessage()) : $e->getMessage();
            $msg = preg_replace('/bot[0-9]+:[A-Za-z0-9_-]+/', 'bot[REDACTED]', $msg) ?? $msg;

            return back()->with('status', "Alert channel saved for {$monitor->name}, but welcome message delivery failed: {$msg}");
        }
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'report_frequency' => ['required', Rule::in(['off', 'daily', 'weekly'])],
        ]);

        $request->user()->update([
            'report_frequency' => $validated['report_frequency'],
        ]);

        return back()->with('status', 'Report schedule preference updated to: ' . ucfirst($validated['report_frequency']) . '.');
    }

    public function sendSummary(Request $request, UptimeCalculator $calculator): RedirectResponse
    {
        $user = $request->user();
        $monitors = $user->monitors()->with(['alertChannels' => fn ($q) => $q->where('is_enabled', true)])->get();

        if ($monitors->isEmpty()) {
            return back()->withErrors(['summary' => 'Add at least one monitor before sending an account summary report.']);
        }

        $from = now()->subDays(30);
        $to = now();
        $rows = [];
        $totalChecks = 0;
        $upChecks = 0;
        $latencies = [];

        foreach ($monitors as $monitor) {
            $metrics = $calculator->forPeriod($monitor, $from, $to);
            $totalChecks += $metrics['total'];
            $upChecks += $metrics['up'];
            if ($metrics['avg_response_ms'] !== null) {
                $latencies[] = $metrics['avg_response_ms'];
            }

            $rows[] = [
                'name' => $monitor->name,
                'url' => $monitor->url,
                'status' => $monitor->is_active ? strtoupper($monitor->current_status?->value ?? 'PENDING') : 'PAUSED',
                'uptime' => $metrics['total'] > 0 ? $metrics['percentage'] : null,
                'avg_ms' => $metrics['avg_response_ms'],
            ];
        }

        $summary = [
            'total' => $monitors->count(),
            'up' => $monitors->where('is_active', true)->filter(fn ($m) => $m->current_status?->value === 'up')->count(),
            'down' => $monitors->where('is_active', true)->filter(fn ($m) => $m->current_status?->value === 'down')->count(),
            'paused' => $monitors->where('is_active', false)->count(),
            'avg_response_ms' => $latencies !== [] ? (int) round(array_sum($latencies) / count($latencies)) : null,
            'uptime_percentage' => $totalChecks > 0 ? round(($upChecks / $totalChecks) * 100, 2) : null,
        ];

        $notification = new AccountSummaryReportNotification($user, $summary, $rows, '30-Day');

        try {
            $user->notify($notification);
            $telegramChannels = $monitors->flatMap->alertChannels->where('type', 'telegram')->unique('destination');
            if ($telegramChannels->isNotEmpty()) {
                Notification::send($telegramChannels, $notification);
            }

            return back()->with('status', 'Unified account summary report sent to your email' . ($telegramChannels->isNotEmpty() ? ' and enabled Telegram channel(s).' : '.'));
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['summary' => 'Failed sending summary report: ' . $e->getMessage()]);
        }
    }

    /**
     * @return list<string>
     */
    private function readRecentMailLogPreview(): array
    {
        if (config('mail.default') !== 'log') {
            return [];
        }

        $logPath = storage_path('logs/laravel.log');
        if (! is_file($logPath) || ! is_readable($logPath)) {
            return [];
        }

        $lines = @file($logPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (! is_array($lines)) {
            return [];
        }

        $recent = array_slice($lines, -1200);
        $subjects = [];

        foreach ($recent as $line) {
            $trimmed = trim($line);
            if (str_starts_with($trimmed, 'Subject:') || str_starts_with($trimmed, 'To:')) {
                $subjects[] = $trimmed;
            }
        }

        return array_slice($subjects, -12);
    }
}
