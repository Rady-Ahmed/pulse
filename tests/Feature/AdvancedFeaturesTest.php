<?php

namespace Tests\Feature;

use App\Enums\MonitorStatus;
use App\Models\Incident;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\User;
use App\Notifications\AccountSummaryReportNotification;
use App\Notifications\SslExpiringNotification;
use App\Services\MonitorCheckService;
use App\Services\PublicUrlValidator;
use App\Services\SslCertificateInspector;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdvancedFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private function mockNetworkAndSsl(?array $sslReturn = null): void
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

        $this->app->instance(SslCertificateInspector::class, new class($sslReturn) extends SslCertificateInspector {
            public function __construct(private ?array $sslReturn)
            {
            }

            public function inspect(string $url, ?string $pinnedIp = null): ?array
            {
                return $this->sslReturn;
            }
        });
    }

    public function test_keyword_check_marks_monitor_down_when_expected_keyword_is_missing(): void
    {
        $this->mockNetworkAndSsl();

        Http::fake([
            'https://example.com*' => Http::sequence()
                ->push('<html><body>Maintenance Mode</body></html>', 200)
                ->push('<html><body>Example Domain Healthy</body></html>', 200),
        ]);

        $user = User::factory()->create();
        $monitor = Monitor::create([
            'user_id' => $user->id,
            'name' => 'Keyword Monitor',
            'url' => 'https://example.com',
            'method' => 'GET',
            'interval_seconds' => 60,
            'timeout_seconds' => 10,
            'expected_status_code' => 200,
            'expected_keyword' => 'Example Domain',
            'failure_threshold' => 1,
            'is_active' => true,
            'current_status' => MonitorStatus::Pending,
        ]);

        $service = app(MonitorCheckService::class);

        $failCheck = $service->check($monitor);
        $this->assertSame('down', $failCheck->result);
        $this->assertSame('keyword_missing', $failCheck->error_type);
        $this->assertSame(MonitorStatus::Down, $monitor->fresh()->current_status);

        $passCheck = $service->check($monitor->fresh());
        $this->assertSame('up', $passCheck->result);
        $this->assertSame(MonitorStatus::Up, $monitor->fresh()->current_status);
    }

    public function test_ssl_certificate_expiry_warning_dispatches_notification_once_per_tier(): void
    {
        Notification::fake();

        $this->mockNetworkAndSsl([
            'expires_at' => CarbonImmutable::now()->addDays(6),
            'issuer' => "Let's Encrypt",
            'days_remaining' => 6,
        ]);

        Http::fake([
            'https://example.com*' => Http::response('OK', 200),
        ]);

        $user = User::factory()->create();
        $monitor = Monitor::create([
            'user_id' => $user->id,
            'name' => 'SSL Monitored',
            'url' => 'https://example.com',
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
            'destination' => $user->email,
            'is_enabled' => true,
        ]);

        app(MonitorCheckService::class)->check($monitor);

        $monitor->refresh();
        $this->assertNotNull($monitor->ssl_expires_at);
        $this->assertSame("Let's Encrypt", $monitor->ssl_issuer);
        $this->assertSame(7, (int) $monitor->ssl_last_alert_days);

        Notification::assertSentTo($channel, SslExpiringNotification::class);
    }

    public function test_public_status_page_is_accessible_without_auth_and_hides_private_monitors(): void
    {
        $user = User::factory()->create();

        $publicMonitor = Monitor::create([
            'user_id' => $user->id,
            'name' => 'Public API',
            'url' => 'https://example.com',
            'method' => 'GET',
            'interval_seconds' => 300,
            'timeout_seconds' => 10,
            'expected_status_code' => 200,
            'failure_threshold' => 2,
            'is_active' => true,
            'current_status' => MonitorStatus::Up,
            'is_public' => true,
            'public_slug' => 'public-api-status',
        ]);

        $privateMonitor = Monitor::create([
            'user_id' => $user->id,
            'name' => 'Internal Service',
            'url' => 'https://example.org',
            'method' => 'GET',
            'interval_seconds' => 300,
            'timeout_seconds' => 10,
            'expected_status_code' => 200,
            'failure_threshold' => 2,
            'is_active' => true,
            'current_status' => MonitorStatus::Up,
            'is_public' => false,
            'public_slug' => 'hidden-service',
        ]);

        $this->get(route('status.public', $publicMonitor->public_slug))
            ->assertOk()
            ->assertSee('Public API')
            ->assertSee('All Systems Operational');

        $this->get(route('status.public', $privateMonitor->public_slug))
            ->assertNotFound();
    }

    public function test_csv_exports_and_live_dashboard_endpoint_work_for_owner(): void
    {
        $user = User::factory()->create();
        $monitor = Monitor::create([
            'user_id' => $user->id,
            'name' => 'Exportable Site',
            'url' => 'https://example.com',
            'method' => 'GET',
            'interval_seconds' => 300,
            'timeout_seconds' => 10,
            'expected_status_code' => 200,
            'failure_threshold' => 2,
            'is_active' => true,
            'current_status' => MonitorStatus::Up,
        ]);

        $check = $monitor->checks()->create([
            'result' => 'up',
            'http_status_code' => 200,
            'response_time_ms' => 123,
            'checked_at' => now(),
        ]);

        $monitor->incidents()->create([
            'started_by_check_id' => $check->id,
            'status' => 'resolved',
            'reason' => 'Recovered test',
            'started_at' => now()->subMinutes(10),
            'resolved_at' => now(),
            'duration_seconds' => 600,
        ]);

        $checksCsv = $this->actingAs($user)->get(route('monitors.export-checks', $monitor));
        $checksCsv->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('123', $checksCsv->streamedContent());

        $incidentsCsv = $this->actingAs($user)->get(route('monitors.export-incidents', $monitor));
        $incidentsCsv->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Recovered test', $incidentsCsv->streamedContent());

        $this->actingAs($user)->getJson(route('dashboard.live'))
            ->assertOk()
            ->assertJsonPath('stats.total', 1)
            ->assertJsonPath('monitors.0.name', 'Exportable Site');
    }

    public function test_account_summary_preferences_manual_summary_and_pruning_command(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $monitor = Monitor::create([
            'user_id' => $user->id,
            'name' => 'Pruned Monitor',
            'url' => 'https://example.com',
            'method' => 'GET',
            'interval_seconds' => 300,
            'timeout_seconds' => 10,
            'expected_status_code' => 200,
            'failure_threshold' => 2,
            'is_active' => true,
            'current_status' => MonitorStatus::Up,
        ]);

        $this->actingAs($user)->post(route('alert-settings.preferences'), [
            'report_frequency' => 'weekly',
        ])->assertRedirect();

        $this->assertSame('weekly', $user->fresh()->report_frequency);

        $this->actingAs($user)->post(route('alert-settings.summary'))->assertRedirect();
        Notification::assertSentTo($user, AccountSummaryReportNotification::class);

        $oldCheck = MonitorCheck::create([
            'monitor_id' => $monitor->id,
            'result' => 'down',
            'http_status_code' => 500,
            'response_time_ms' => 500,
            'checked_at' => now()->subDays(120),
        ]);

        $recentCheck = MonitorCheck::create([
            'monitor_id' => $monitor->id,
            'result' => 'up',
            'http_status_code' => 200,
            'response_time_ms' => 100,
            'checked_at' => now()->subDays(5),
        ]);

        Incident::create([
            'monitor_id' => $monitor->id,
            'started_by_check_id' => $oldCheck->id,
            'status' => 'resolved',
            'reason' => 'Old outage',
            'started_at' => now()->subDays(120),
            'resolved_at' => now()->subDays(120)->addMinutes(5),
            'duration_seconds' => 300,
        ]);

        $this->artisan('monitors:prune-checks --days=90')
            ->expectsOutputToContain('Pruned 1 check record(s)')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('monitor_checks', ['id' => $oldCheck->id]);
        $this->assertDatabaseHas('monitor_checks', ['id' => $recentCheck->id]);
    }

    public function test_cron_dispatch_endpoint_requires_valid_secret(): void
    {
        config(['app.cron_secret' => 'super-secret-cron-token']);

        $this->get('/cron/dispatch')->assertForbidden();
        $this->withHeader('Authorization', 'Bearer wrong-token')->get('/cron/dispatch')->assertForbidden();

        $this->withHeader('Authorization', 'Bearer super-secret-cron-token')
            ->getJson('/cron/dispatch')
            ->assertOk()
            ->assertJsonPath('ok', true);
    }
}
