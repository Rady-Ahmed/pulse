<?php

namespace App\Providers;

use App\Listeners\LogNotificationAttempt;
use App\Models\Monitor;
use App\Policies\MonitorPolicy;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        if ($this->app->isProduction() || str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Gate::policy(Monitor::class, MonitorPolicy::class);

        Event::listen(NotificationSent::class, [LogNotificationAttempt::class, 'handleSent']);
        Event::listen(NotificationFailed::class, [LogNotificationAttempt::class, 'handleFailed']);
    }
}
