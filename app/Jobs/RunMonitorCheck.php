<?php

namespace App\Jobs;

use App\Models\Monitor;
use App\Services\MonitorCheckService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Throwable;

class RunMonitorCheck implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 40;

    public function __construct(public int $monitorId)
    {
        $this->onQueue('monitoring');
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('monitor-check:' . $this->monitorId))->expireAfter(60),
        ];
    }

    public function handle(MonitorCheckService $service): void
    {
        $monitor = Monitor::query()
            ->whereKey($this->monitorId)
            ->where('is_active', true)
            ->first();

        if (! $monitor) {
            return;
        }

        $service->check($monitor);
    }

    public function failed(?Throwable $exception): void
    {
        if ($exception) {
            report($exception);
        }
    }
}
