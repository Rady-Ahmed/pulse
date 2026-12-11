<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('monitors:dispatch-due')->everyMinute()->withoutOverlapping();
Schedule::command('monitors:send-daily-reports')->dailyAt('08:00')->withoutOverlapping();
Schedule::command('monitors:prune-checks --days=90')->dailyAt('03:00')->withoutOverlapping();
