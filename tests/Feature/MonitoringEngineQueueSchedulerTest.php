<?php

namespace Tests\Feature;

use App\Enums\MonitorStatus;
use App\Jobs\RunMonitorCheck;
use App\Models\Incident;
use App\Models\Monitor;
use App\Models\NotificationLog;
use App\Models\User;
use App\Notifications\AlertChannelWelcomeNotification;
use App\Notifications\MonitorIncidentNotification;
use App\Notifications\MonitorStatusReportNotification;
use App\Services\MonitorCheckService;
use App\Services\PublicUrlValidator;
use App\Services\SslCertificateInspector;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MonitoringEngineQueueSchedulerTest extends TestCase
{
    use RefreshDatabase;

    private function mockSafeUrlValidator(): void
    {
        $this->app->instance(PublicUrlValidator::class, new class extends PublicUrlValidator {
            public function resolveAndAssertSafe(string $url): array
            {
                return [
                    'host' => 'example.com',
                    'port' => 443,
                    'ips' => ['93.184.216.34'],
                    'primary_ip' => '93.184.216.34',
                ];
            }
        });

        $this->app->instance(SslCertificateInspector::class, new class extends SslCertificateInspector {
            public function inspect(string $url, ?string $pinnedIp = null): ?array
            {
                return null;
            }
        });
    }

    public function test_incident_opens_after_failure_threshold_and_resolves_on_recovery(): void
    {
        $this->mockSafeUrlValidator();
        Notification::fake();

        $user = User::factory()->create();
        $monitor = Monitor::create([
            'user_id' => $user->id,
            'name' => 'Checkout API',
            'url' => 'https://example.com/api',
            'method' => 'GET',
            'interval_seconds' => 60,
            'timeout_seconds' => 10,
            'expected_status_code' => 200,
            'failure_threshold' => 2,
            'is_active' => true,
            'current_status' => MonitorStatus::Pending,
        ]);

        $channel = $monitor->alertChannels()->create([
            'type' => 'email',
            'destination' => 'ops@example.com',
            'is_enabled' => true,
        ]);

        Http::fake([
            'https://example.com/api' => Http::sequence()
                ->push('Server Error', 500)
                ->push('Server Error', 503)
                ->push('OK', 200),
        ]);

        $service = app(MonitorCheckService::class);

        // First failure: not yet confirmed down (threshold = 2)
        $firstCheck = $service->check($monitor);
        $this->assertSame('down', $firstCheck->result);
        $this->assertSame(500, $firstCheck->http_status_code);
        $this->assertDatabaseCount('incidents', 0);

        // Second consecutive failure: confirms DOWN and opens incident
        $secondCheck = $service->check($monitor->fresh());
        $this->assertSame('down', $secondCheck->result);
        $this->assertSame(503, $secondCheck->http_status_code);
        $this->assertSame(MonitorStatus::Down, $monitor->fresh()->current_status);

        $incident = Incident::firstOrFail();
        $this->assertSame('open', $incident->status);
        $this->assertSame($secondCheck->id, $incident->started_by_check_id);

        Notification::assertSentTo(
            $channel,
            MonitorIncidentNotification::class,
            fn (MonitorIncidentNotification $n): bool => $n->event === 'incident_opened'
        );

        // Third check recovers: resolves incident
        $recoveryCheck = $service->check($monitor->fresh());
        $this->assertSame('up', $recoveryCheck->result);
        $this->assertSame(200, $recoveryCheck->http_status_code);
        $this->assertSame(MonitorStatus::Up, $monitor->fresh()->current_status);

        $incident->refresh();
        $this->assertSame('resolved', $incident->status);
        $this->assertSame($recoveryCheck->id, $incident->resolved_by_check_id);
        $this->assertNotNull($incident->resolved_at);

        Notification::assertSentTo(
            $channel,
            MonitorIncidentNotification::class,
            fn (MonitorIncidentNotification $n): bool => $n->event === 'incident_resolved'
        );
    }

    public function test_scheduler_dispatches_due_monitors_once_without_duplicates(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $dueMonitor = Monitor::create([
            'user_id' => $user->id,
            'name' => 'Due Monitor',
            'url' => 'https://example.com/due',
            'method' => 'GET',
            'interval_seconds' => 300,
            'timeout_seconds' => 10,
            'expected_status_code' => 200,
            'failure_threshold' => 2,
            'is_active' => true,
            'current_status' => MonitorStatus::Pending,
            'next_check_at' => now()->subMinute(),
        ]);

        Monitor::create([
            'user_id' => $user->id,
            'name' => 'Future Monitor',
            'url' => 'https://example.com/future',
            'method' => 'GET',
            'interval_seconds' => 300,
            'timeout_seconds' => 10,
            'expected_status_code' => 200,
            'failure_threshold' => 2,
            'is_active' => true,
            'current_status' => MonitorStatus::Up,
            'next_check_at' => now()->addMinutes(5),
        ]);

        Monitor::create([
            'user_id' => $user->id,
            'name' => 'Paused Due Monitor',
            'url' => 'https://example.com/paused',
            'method' => 'GET',
            'interval_seconds' => 300,
            'timeout_seconds' => 10,
            'expected_status_code' => 200,
            'failure_threshold' => 2,
            'is_active' => false,
            'current_status' => MonitorStatus::Pending,
            'next_check_at' => now()->subMinute(),
        ]);

        $this->artisan('monitors:dispatch-due')
            ->expectsOutputToContain('Dispatched 1 monitor checks.')
            ->assertExitCode(0);

        Queue::assertPushedOn('monitoring', RunMonitorCheck::class, fn (RunMonitorCheck $job): bool => $job->monitorId === $dueMonitor->id);
        Queue::assertPushed(RunMonitorCheck::class, 1);

        // Running again immediately must not dispatch duplicates for the same slot
        $this->artisan('monitors:dispatch-due')
            ->expectsOutputToContain('Dispatched 0 monitor checks.')
            ->assertExitCode(0);

        Queue::assertPushed(RunMonitorCheck::class, 1);
    }

    public function test_database_queue_executes_run_monitor_check_job(): void
    {
        $this->mockSafeUrlValidator();

        Http::fake([
            'https://example.com/queued' => Http::response('Healthy', 200),
        ]);

        config(['queue.default' => 'database']);

        $user = User::factory()->create();
        $monitor = Monitor::create([
            'user_id' => $user->id,
            'name' => 'Queued Monitor',
            'url' => 'https://example.com/queued',
            'method' => 'GET',
            'interval_seconds' => 60,
            'timeout_seconds' => 10,
            'expected_status_code' => 200,
            'failure_threshold' => 2,
            'is_active' => true,
            'current_status' => MonitorStatus::Pending,
        ]);

        RunMonitorCheck::dispatch($monitor->id)->onQueue('monitoring');

        $this->assertDatabaseCount('jobs', 1);

        $this->artisan('queue:work', [
            'connection' => 'database',
            '--queue' => 'monitoring',
            '--once' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseHas('monitor_checks', [
            'monitor_id' => $monitor->id,
            'result' => 'up',
            'http_status_code' => 200,
        ]);
    }

    public function test_scheduler_registers_monitors_dispatch_due_every_minute(): void
    {
        $schedule = app(Schedule::class);
        $events = collect($schedule->events());

        $match = $events->first(fn ($event): bool => str_contains($event->command ?? '', 'monitors:dispatch-due'));

        $this->assertNotNull($match);
        $this->assertSame('* * * * *', $match->expression);
    }

    public function test_alert_channels_encrypt_telegram_token_and_log_notifications(): void
    {
        $this->mockSafeUrlValidator();

        $user = User::factory()->create();
        $monitor = Monitor::create([
            'user_id' => $user->id,
            'name' => 'Alerted Site',
            'url' => 'https://example.com',
            'method' => 'GET',
            'interval_seconds' => 60,
            'timeout_seconds' => 10,
            'expected_status_code' => 200,
            'failure_threshold' => 1,
            'is_active' => true,
            'current_status' => MonitorStatus::Pending,
        ]);

        $token = '123456:TEST_BOT_TOKEN_SECRET';

        $this->actingAs($user)->post(route('channels.store', $monitor), [
            'type' => 'telegram',
            'destination' => '987654321',
            'secret' => $token,
        ])->assertRedirect();

        $rawSecret = DB::table('alert_channels')
            ->where('monitor_id', $monitor->id)
            ->where('type', 'telegram')
            ->value('secret');

        $this->assertNotSame($token, $rawSecret);
        $this->assertSame($token, Crypt::decryptString($rawSecret));

        $channel = $monitor->alertChannels()->where('type', 'telegram')->firstOrFail();
        $this->assertArrayNotHasKey('secret', $channel->toArray());

        // Trigger a real down notification through TelegramChannel & verify NotificationLog is recorded
        Http::fake([
            'https://example.com*' => Http::response('Down', 500),
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        app(MonitorCheckService::class)->check($monitor);

        $this->assertDatabaseHas('notification_logs', [
            'alert_channel_id' => $channel->id,
            'event' => 'incident_opened',
            'status' => 'sent',
        ]);

        $this->actingAs($user)->get(route('alert-settings.index'))
            ->assertOk()
            ->assertSee('987654321')
            ->assertDontSee($token);

        // Toggle & remove channel, and add email channel from Alert Settings
        $this->actingAs($user)->patch(route('channels.toggle', [$monitor, $channel]))->assertRedirect();
        $this->assertFalse($channel->fresh()->is_enabled);

        $this->actingAs($user)->post(route('alert-settings.store'), [
            'monitor_id' => $monitor->id,
            'type' => 'email',
            'destination' => 'alerts@example.com',
        ])->assertRedirect();

        $this->assertDatabaseHas('alert_channels', [
            'monitor_id' => $monitor->id,
            'type' => 'email',
            'destination' => 'alerts@example.com',
            'is_enabled' => true,
        ]);

        $this->actingAs($user)->delete(route('channels.destroy', [$monitor, $channel]))->assertRedirect();
        $this->assertDatabaseMissing('alert_channels', ['id' => $channel->id]);
    }

    public function test_welcome_test_and_status_report_notifications_work_for_email_and_telegram(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 42]], 200),
        ]);

        $user = User::factory()->create();
        $monitor = Monitor::create([
            'user_id' => $user->id,
            'name' => 'Reported Site',
            'url' => 'https://example.com',
            'method' => 'GET',
            'interval_seconds' => 60,
            'timeout_seconds' => 10,
            'expected_status_code' => 200,
            'failure_threshold' => 2,
            'is_active' => true,
            'current_status' => MonitorStatus::Up,
        ]);

        $this->actingAs($user)->post(route('channels.store', $monitor), [
            'type' => 'telegram',
            'destination' => '555666777',
            'secret' => '999999:REALISTIC_TOKEN',
        ])->assertRedirect();

        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'api.telegram.org/bot999999:REALISTIC_TOKEN/sendMessage')
            && str_contains((string) ($request['text'] ?? ''), 'Welcome to PulseCheck Alerts'));

        $channel = $monitor->alertChannels()->where('type', 'telegram')->firstOrFail();

        $this->actingAs($user)->post(route('channels.test', [$monitor, $channel]))
            ->assertRedirect()
            ->assertSessionHas('status');

        Http::assertSent(fn ($request): bool => str_contains((string) ($request['text'] ?? ''), 'PulseCheck Test Alert'));

        $this->actingAs($user)->post(route('monitors.report', $monitor))
            ->assertRedirect()
            ->assertSessionHas('status');

        Http::assertSent(fn ($request): bool => str_contains((string) ($request['text'] ?? ''), '30-Day Report'));

        $this->artisan('monitors:send-daily-reports')
            ->expectsOutputToContain('Sent scheduled summary reports for 1 account(s).')
            ->assertExitCode(0);
    }
}
