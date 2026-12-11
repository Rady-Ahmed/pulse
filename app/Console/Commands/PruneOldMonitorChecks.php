<?php

namespace App\Console\Commands;

use App\Models\Incident;
use App\Models\MonitorCheck;
use Illuminate\Console\Command;

class PruneOldMonitorChecks extends Command
{
    protected $signature = 'monitors:prune-checks {--days=90}';

    protected $description = 'Prune monitor_checks records older than the configured retention period';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);
        $deleted = 0;

        MonitorCheck::query()
            ->where('checked_at', '<', $cutoff)
            ->orderBy('id')
            ->chunkById(500, function ($checks) use (&$deleted): void {
                $ids = $checks->pluck('id')->all();

                Incident::query()->whereIn('started_by_check_id', $ids)->update(['started_by_check_id' => null]);
                Incident::query()->whereIn('resolved_by_check_id', $ids)->update(['resolved_by_check_id' => null]);

                $deleted += MonitorCheck::query()->whereIn('id', $ids)->delete();
            });

        $this->info("Pruned {$deleted} check record(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
