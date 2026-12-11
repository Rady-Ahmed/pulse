<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\AccountSummaryReportNotification;
use App\Services\UptimeCalculator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;
use Throwable;

class SendDailyMonitorReports extends Command
{
    protected $signature = 'monitors:send-daily-reports';

    protected $description = 'Send scheduled daily/weekly account summary reports based on user preferences';

    public function handle(UptimeCalculator $calculator): int
    {
        $sentUsers = 0;

        User::query()
            ->whereIn('report_frequency', ['daily', 'weekly'])
            ->with(['monitors.alertChannels' => fn ($q) => $q->where('is_enabled', true)])
            ->chunkById(50, function ($users) use ($calculator, &$sentUsers): void {
                foreach ($users as $user) {
                    if ($user->monitors->isEmpty()) {
                        continue;
                    }

                    if ($user->report_frequency === 'weekly' && $user->last_report_sent_at && $user->last_report_sent_at->gt(now()->subDays(6))) {
                        continue;
                    }

                    if ($user->report_frequency === 'daily' && $user->last_report_sent_at && $user->last_report_sent_at->gt(now()->subHours(20))) {
                        continue;
                    }

                    try {
                        $from = $user->report_frequency === 'weekly' ? now()->subDays(7) : now()->subDay();
                        $to = now();
                        $periodLabel = $user->report_frequency === 'weekly' ? 'Weekly' : 'Daily';

                        [$summary, $rows] = $this->buildAccountReport($user, $calculator, $from, $to);

                        $user->notify(new AccountSummaryReportNotification($user, $summary, $rows, $periodLabel));

                        // Also notify unique enabled Telegram channels owned by this user's monitors
                        $telegramChannels = $user->monitors
                            ->flatMap->alertChannels
                            ->where('type', 'telegram')
                            ->unique('destination');

                        if ($telegramChannels->isNotEmpty()) {
                            Notification::send($telegramChannels, new AccountSummaryReportNotification($user, $summary, $rows, $periodLabel));
                        }

                        $user->forceFill(['last_report_sent_at' => now()])->save();
                        $sentUsers++;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        $this->info("Sent scheduled summary reports for {$sentUsers} account(s).");

        return self::SUCCESS;
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
     */
    private function buildAccountReport(User $user, UptimeCalculator $calculator, $from, $to): array
    {
        $rows = [];
        $totalChecks = 0;
        $upChecks = 0;
        $latencies = [];

        foreach ($user->monitors as $monitor) {
            $metrics = $calculator->forPeriod($monitor, $from, $to);
            $totalChecks += $metrics['total'];
            $upChecks += $metrics['up'];
            if ($metrics['avg_response_ms'] !== null) {
                $latencies[] = $metrics['avg_response_ms'];
            }

            $status = $monitor->is_active
                ? strtoupper($monitor->current_status?->value ?? 'PENDING')
                : 'PAUSED';

            $rows[] = [
                'name' => $monitor->name,
                'url' => $monitor->url,
                'status' => $status,
                'uptime' => $metrics['total'] > 0 ? $metrics['percentage'] : null,
                'avg_ms' => $metrics['avg_response_ms'],
            ];
        }

        $summary = [
            'total' => $user->monitors->count(),
            'up' => $user->monitors->where('is_active', true)->filter(fn ($m) => $m->current_status?->value === 'up')->count(),
            'down' => $user->monitors->where('is_active', true)->filter(fn ($m) => $m->current_status?->value === 'down')->count(),
            'paused' => $user->monitors->where('is_active', false)->count(),
            'avg_response_ms' => $latencies !== [] ? (int) round(array_sum($latencies) / count($latencies)) : null,
            'uptime_percentage' => $totalChecks > 0 ? round(($upChecks / $totalChecks) * 100, 2) : null,
        ];

        return [$summary, $rows];
    }
}
