<?php

namespace Tests\Feature;

use App\Enums\MonitorStatus;
use App\Models\AlertChannel;
use App\Models\Monitor;
use App\Models\User;
use App\Services\PublicUrlValidator;
use App\Services\SslCertificateInspector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MonitorManagementTest extends TestCase
{
    use RefreshDatabase;

    private function mockSafeUrlValidator(): void
    {
        $this->app->instance(PublicUrlValidator::class, new class extends PublicUrlValidator {
            public function resolveAndAssertSafe(string $url): array
            {
                $parts = parse_url($url);
                $scheme = strtolower($parts['scheme'] ?? 'https');
                $host = strtolower($parts['host'] ?? 'example.com');

                if (in_array($host, ['localhost', '127.0.0.1', '10.0.0.1', '192.168.1.1'], true)) {
                    return parent::resolveAndAssertSafe($url);
                }

                if (isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && ! in_array((int) $parts['port'], [80, 443], true))) {
                    return parent::resolveAndAssertSafe($url);
                }

                return [
                    'host' => $host,
                    'port' => isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80),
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

    public function test_authenticated_user_can_create_view_pause_resume_and_delete_monitor(): void
    {
        $this->mockSafeUrlValidator();
        $user = User::factory()->create();

        $createResponse = $this->actingAs($user)->post('/monitors', [
            'name' => 'Example Site',
            'url' => 'https://example.com',
            'method' => 'GET',
            'interval_seconds' => 300,
            'timeout_seconds' => 10,
            'expected_status_code' => 200,
            'failure_threshold' => 2,
        ]);

        $monitor = Monitor::firstOrFail();
        $createResponse->assertRedirect(route('monitors.show', $monitor));

        $this->assertDatabaseHas('monitors', [
            'id' => $monitor->id,
            'user_id' => $user->id,
            'name' => 'Example Site',
            'url' => 'https://example.com',
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('alert_channels', [
            'monitor_id' => $monitor->id,
            'type' => 'email',
            'destination' => $user->email,
        ]);

        $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee('Example Site');
        $this->actingAs($user)->get(route('monitors.show', $monitor))->assertOk()->assertSee('https://example.com');

        // Pause
        $this->actingAs($user)->post(route('monitors.toggle', $monitor))->assertRedirect();
        $this->assertFalse($monitor->fresh()->is_active);

        // Resume
        $this->actingAs($user)->post(route('monitors.toggle', $monitor))->assertRedirect();
        $this->assertTrue($monitor->fresh()->is_active);

        // Delete
        $this->actingAs($user)->delete(route('monitors.destroy', $monitor))->assertRedirect(route('monitors.index'));
        $this->assertDatabaseMissing('monitors', ['id' => $monitor->id]);
    }

    public function test_user_cannot_access_or_modify_another_users_monitor(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $monitor = Monitor::create([
            'user_id' => $owner->id,
            'name' => 'Private Monitor',
            'url' => 'https://example.com',
            'method' => 'GET',
            'interval_seconds' => 300,
            'timeout_seconds' => 10,
            'expected_status_code' => 200,
            'failure_threshold' => 2,
            'is_active' => true,
            'current_status' => MonitorStatus::Pending,
        ]);

        $channel = AlertChannel::create([
            'monitor_id' => $monitor->id,
            'type' => 'email',
            'destination' => $owner->email,
            'is_enabled' => true,
        ]);

        $this->actingAs($intruder)->get(route('monitors.show', $monitor))->assertForbidden();
        $this->actingAs($intruder)->get(route('monitors.edit', $monitor))->assertForbidden();
        $this->actingAs($intruder)->put(route('monitors.update', $monitor), [
            'name' => 'Hacked',
            'url' => 'https://example.com',
            'method' => 'GET',
            'interval_seconds' => 300,
            'timeout_seconds' => 10,
            'expected_status_code' => 200,
            'failure_threshold' => 2,
        ])->assertForbidden();
        $this->actingAs($intruder)->post(route('monitors.toggle', $monitor))->assertForbidden();
        $this->actingAs($intruder)->post(route('monitors.check', $monitor))->assertForbidden();
        $this->actingAs($intruder)->delete(route('monitors.destroy', $monitor))->assertForbidden();
        $this->actingAs($intruder)->post(route('channels.store', $monitor), [
            'type' => 'email',
            'destination' => 'attacker@example.com',
        ])->assertForbidden();
        $this->actingAs($intruder)->delete(route('channels.destroy', [$monitor, $channel]))->assertForbidden();
    }

    public function test_check_now_executes_check_and_records_status_and_response_time(): void
    {
        $this->mockSafeUrlValidator();

        Http::fake([
            'https://example.com*' => Http::response('OK', 200),
        ]);

        $user = User::factory()->create();
        $monitor = Monitor::create([
            'user_id' => $user->id,
            'name' => 'Example Health',
            'url' => 'https://example.com',
            'method' => 'GET',
            'interval_seconds' => 300,
            'timeout_seconds' => 10,
            'expected_status_code' => 200,
            'failure_threshold' => 2,
            'is_active' => true,
            'current_status' => MonitorStatus::Pending,
        ]);

        $response = $this->actingAs($user)->post(route('monitors.check', $monitor));
        $response->assertRedirect();

        $monitor->refresh();
        $this->assertSame(MonitorStatus::Up, $monitor->current_status);
        $this->assertNotNull($monitor->last_checked_at);

        $this->assertDatabaseHas('monitor_checks', [
            'monitor_id' => $monitor->id,
            'result' => 'up',
            'http_status_code' => 200,
        ]);

        $check = $monitor->checks()->firstOrFail();
        $this->assertGreaterThan(0, $check->response_time_ms);

        // JSON Check Now response and paused monitor guard
        $jsonResponse = $this->actingAs($user)->postJson(route('monitors.check', $monitor));
        $jsonResponse->assertOk()->assertJsonPath('result', 'up')->assertJsonPath('http_status_code', 200);

        $this->actingAs($user)->post(route('monitors.toggle', $monitor));
        $this->actingAs($user)->post(route('monitors.check', $monitor))->assertStatus(422);
    }

    public function test_user_can_edit_monitor_and_view_dashboard_metrics(): void
    {
        $this->mockSafeUrlValidator();
        Http::fake([
            'https://example.com*' => Http::response('OK', 200),
        ]);

        $user = User::factory()->create();
        $monitor = Monitor::create([
            'user_id' => $user->id,
            'name' => 'Initial Name',
            'url' => 'https://example.com',
            'method' => 'GET',
            'interval_seconds' => 300,
            'timeout_seconds' => 10,
            'expected_status_code' => 200,
            'failure_threshold' => 2,
            'is_active' => true,
            'current_status' => MonitorStatus::Pending,
        ]);

        $this->actingAs($user)->get(route('monitors.edit', $monitor))->assertOk()->assertSee('Initial Name');

        $this->actingAs($user)->put(route('monitors.update', $monitor), [
            'name' => 'Updated Monitor',
            'url' => 'https://example.com',
            'method' => 'HEAD',
            'interval_seconds' => 60,
            'timeout_seconds' => 15,
            'expected_status_code' => 200,
            'failure_threshold' => 3,
        ])->assertRedirect(route('monitors.show', $monitor));

        $this->assertDatabaseHas('monitors', [
            'id' => $monitor->id,
            'name' => 'Updated Monitor',
            'method' => 'HEAD',
            'interval_seconds' => 60,
            'failure_threshold' => 3,
        ]);

        $this->actingAs($user)->post(route('monitors.check', $monitor))->assertRedirect();

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSee('Updated Monitor')
            ->assertSee('100.00%');
    }

    public function test_ssrf_and_validation_rules_reject_unsafe_urls_and_invalid_inputs(): void
    {
        $user = User::factory()->create();

        $unsafeUrls = [
            'http://localhost/admin',
            'http://127.0.0.1/status',
            'http://10.0.0.5/internal',
            'http://192.168.1.10/router',
            'http://169.254.169.254/latest/meta-data/',
            'http://100.64.0.1/cgnat',
            'https://user:pass@example.com',
            'https://example.com:8443/api',
            'ftp://example.com/file',
        ];

        foreach ($unsafeUrls as $badUrl) {
            $response = $this->actingAs($user)->post('/monitors', [
                'name' => 'Unsafe',
                'url' => $badUrl,
                'method' => 'GET',
                'interval_seconds' => 300,
                'timeout_seconds' => 10,
                'expected_status_code' => 200,
                'failure_threshold' => 2,
            ]);

            $response->assertSessionHasErrors('url');
        }

        $invalidPayload = $this->actingAs($user)->post('/monitors', [
            'name' => '',
            'url' => 'not-a-url',
            'method' => 'DELETE',
            'interval_seconds' => 45,
            'timeout_seconds' => 999,
            'expected_status_code' => 999,
            'failure_threshold' => 20,
        ]);

        $invalidPayload->assertSessionHasErrors([
            'name',
            'url',
            'method',
            'interval_seconds',
            'timeout_seconds',
            'expected_status_code',
            'failure_threshold',
        ]);
    }
}
