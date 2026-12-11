<?php

namespace Tests\Feature;

use App\Enums\MonitorStatus;
use App\Models\Monitor;
use App\Models\User;
use App\Services\PublicUrlValidator;
use App\Services\UptimeCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PublicUrlValidatorAndUptimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_url_validator_blocks_private_loopback_cgnat_and_credentials(): void
    {
        $validator = app(PublicUrlValidator::class);

        $blocked = [
            'http://localhost',
            'http://sub.localhost',
            'http://mybox.local',
            'http://service.internal',
            'http://127.0.0.1',
            'http://[::1]',
            'http://[::ffff:127.0.0.1]',
            'http://10.1.2.3',
            'http://172.16.0.1',
            'http://192.168.0.1',
            'http://169.254.169.254/latest/meta-data',
            'http://100.64.0.5',
            'https://user:secret@example.com',
            'https://example.com:8080',
        ];

        foreach ($blocked as $url) {
            $threw = false;
            try {
                $validator->resolveAndAssertSafe($url);
            } catch (ValidationException) {
                $threw = true;
            }
            $this->assertTrue($threw, "Expected URL to be blocked: {$url}");
        }
    }

    public function test_uptime_calculator_computes_percentage_and_average_latency(): void
    {
        $user = User::factory()->create();
        $monitor = Monitor::create([
            'user_id' => $user->id,
            'name' => 'Latency Monitor',
            'url' => 'https://example.com',
            'method' => 'GET',
            'interval_seconds' => 300,
            'timeout_seconds' => 10,
            'expected_status_code' => 200,
            'failure_threshold' => 2,
            'is_active' => true,
            'current_status' => MonitorStatus::Up,
        ]);

        $monitor->checks()->createMany([
            ['result' => 'up', 'http_status_code' => 200, 'response_time_ms' => 100, 'checked_at' => now()->subDays(2)],
            ['result' => 'up', 'http_status_code' => 200, 'response_time_ms' => 200, 'checked_at' => now()->subDay()],
            ['result' => 'down', 'http_status_code' => 500, 'response_time_ms' => 300, 'checked_at' => now()->subHours(5)],
            ['result' => 'up', 'http_status_code' => 200, 'response_time_ms' => 200, 'checked_at' => now()->subHour()],
        ]);

        $stats = app(UptimeCalculator::class)->forPeriod($monitor, now()->subDays(30), now());

        $this->assertSame(4, $stats['total']);
        $this->assertSame(3, $stats['up']);
        $this->assertSame(1, $stats['down']);
        $this->assertSame(75.0, $stats['percentage']);
        $this->assertSame(200, $stats['avg_response_ms']);
    }
}
