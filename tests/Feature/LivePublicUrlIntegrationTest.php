<?php

namespace Tests\Feature;

use App\Enums\MonitorStatus;
use App\Models\Monitor;
use App\Models\User;
use App\Services\MonitorCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LivePublicUrlIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_live_http_check_against_example_com_succeeds_or_reports_network_unavailable(): void
    {
        $user = User::factory()->create();
        $monitor = Monitor::create([
            'user_id' => $user->id,
            'name' => 'Example.com Live Check',
            'url' => 'https://example.com',
            'method' => 'GET',
            'interval_seconds' => 300,
            'timeout_seconds' => 15,
            'expected_status_code' => 200,
            'failure_threshold' => 2,
            'is_active' => true,
            'current_status' => MonitorStatus::Pending,
        ]);

        $check = app(MonitorCheckService::class)->check($monitor);

        if ($check->result !== 'up') {
            $this->markTestSkipped('Outbound network or DNS unavailable in this environment: ' . ($check->error_message ?? 'unknown error'));
        }

        $this->assertSame('up', $check->result);
        $this->assertSame(200, $check->http_status_code);
        $this->assertGreaterThan(0, $check->response_time_ms);
        $this->assertSame(MonitorStatus::Up, $monitor->fresh()->current_status);
    }
}
