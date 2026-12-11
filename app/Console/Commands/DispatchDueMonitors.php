<?php

namespace App\Console\Commands;

use App\Jobs\RunMonitorCheck;
use App\Models\Monitor;
use Illuminate\Console\Command;
use Throwable;

class DispatchDueMonitors extends Command
{
    protected $signature = 'monitors:dispatch-due {--limit=200}';

    protected $description = 'Dispatch due uptime checks to the monitoring queue';

    public function handle(): int
    {
        $count = 0;

        $dueIds = Monitor::query()
            ->due()
            ->orderBy('next_check_at')
            ->limit((int) $this->option('limit'))
            ->pluck('id');

        foreach ($dueIds as $id) {
            try {
                $monitor = Monitor::query()->find((int) $id);
                if (! $monitor) {
                    continue;
                }

                $now = now();

                // Atomically advance next_check_at so concurrent scheduler runs cannot queue duplicate jobs.
                $claimed = Monitor::query()
                    ->whereKey($monitor->id)
                    ->where('is_active', true)
                    ->where(function ($query) use ($now): void {
                        $query->whereNull('next_check_at')
                            ->orWhere('next_check_at', '<=', $now);
                    })
                    ->update([
                        'next_check_at' => $now->copy()->addSeconds($monitor->interval_seconds),
                    ]);

                if ($claimed > 0) {
                    RunMonitorCheck::dispatch($monitor->id)->onQueue('monitoring');
                    $count++;
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->info("Dispatched {$count} monitor checks.");

        return self::SUCCESS;
    }
}
