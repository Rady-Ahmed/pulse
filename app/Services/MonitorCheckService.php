<?php

namespace App\Services;

use App\Enums\MonitorStatus;
use App\Models\Incident;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Notifications\MonitorIncidentNotification;
use App\Notifications\SslExpiringNotification;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Throwable;

class MonitorCheckService
{
    public function __construct(
        private PublicUrlValidator $urlValidator,
        private SslCertificateInspector $sslInspector
    ) {
    }

    /**
     * Execute a single HTTP uptime check (plus keyword & SSL inspection) and persist its result.
     */
    public function check(Monitor $monitor): MonitorCheck
    {
        return Cache::lock('monitor-check:' . $monitor->id, 45)->block(10, function () use ($monitor): MonitorCheck {
            $started = microtime(true);
            $statusCode = null;
            $errorType = null;
            $errorMessage = null;
            $isUp = false;
            $sslInfo = null;

            try {
                $resolved = $this->urlValidator->resolveAndAssertSafe($monitor->url);

                $options = [
                    'allow_redirects' => false,
                ];

                if (defined('CURLOPT_RESOLVE')) {
                    $options['curl'] = [
                        CURLOPT_RESOLVE => ["{$resolved['host']}:{$resolved['port']}:{$resolved['primary_ip']}"],
                    ];
                }

                $userAgent = config('app.monitor_user_agent', config('app.name') . '/1.0 (+uptime monitoring)');

                $response = Http::connectTimeout(min(5, $monitor->timeout_seconds))
                    ->timeout($monitor->timeout_seconds)
                    ->withOptions($options)
                    ->withUserAgent($userAgent)
                    ->accept('*/*')
                    ->send($monitor->method, $monitor->url);

                $statusCode = $response->status();
                $isUp = $statusCode === (int) $monitor->expected_status_code;

                if (! $isUp) {
                    $errorType = 'unexpected_status';
                    $errorMessage = 'Expected HTTP ' . $monitor->expected_status_code . ', received ' . $statusCode;
                } elseif (! empty($monitor->expected_keyword)) {
                    $body = $response->body();
                    if (! str_contains($body, $monitor->expected_keyword)) {
                        $isUp = false;
                        $errorType = 'keyword_missing';
                        $errorMessage = 'Expected keyword "' . mb_substr($monitor->expected_keyword, 0, 80) . '" not found in response body.';
                    }
                }

                if ($isUp && str_starts_with(strtolower($monitor->url), 'https://')) {
                    $needsSslCheck = $monitor->ssl_checked_at === null || $monitor->ssl_checked_at->lt(now()->subHours(6));
                    if ($needsSslCheck) {
                        $sslInfo = $this->sslInspector->inspect($monitor->url, $resolved['primary_ip']);
                    }
                }
            } catch (Throwable $e) {
                $errorType = class_basename($e);
                $errorMessage = $this->sanitizeErrorMessage($e->getMessage());
            }

            $elapsedMs = max(1, (int) round((microtime(true) - $started) * 1000));
            $checkedAt = now();

            return DB::transaction(function () use (
                $monitor,
                $isUp,
                $statusCode,
                $errorType,
                $errorMessage,
                $elapsedMs,
                $checkedAt,
                $sslInfo
            ): MonitorCheck {
                $locked = Monitor::query()->lockForUpdate()->findOrFail($monitor->id);

                $check = $locked->checks()->create([
                    'result' => $isUp ? 'up' : 'down',
                    'http_status_code' => $statusCode,
                    'response_time_ms' => $elapsedMs,
                    'error_type' => $errorType,
                    'error_message' => $errorMessage,
                    'checked_at' => $checkedAt,
                ]);

                $updates = [
                    'last_checked_at' => $checkedAt,
                    'next_check_at' => $checkedAt->copy()->addSeconds($locked->interval_seconds),
                ];

                $sslAlertDays = null;

                if ($sslInfo !== null) {
                    $updates['ssl_expires_at'] = $sslInfo['expires_at'];
                    $updates['ssl_issuer'] = $sslInfo['issuer'];
                    $updates['ssl_checked_at'] = $checkedAt;

                    $days = $sslInfo['days_remaining'];
                    if ($days > 14) {
                        $updates['ssl_last_alert_days'] = null;
                    } else {
                        $tier = $days <= 7 ? 7 : 14;
                        if ($locked->ssl_last_alert_days === null || $locked->ssl_last_alert_days > $tier) {
                            $updates['ssl_last_alert_days'] = $tier;
                            $sslAlertDays = $days;
                        }
                    }
                }

                $locked->forceFill($updates)->save();

                if ($sslAlertDays !== null) {
                    $this->notifySslExpiring($locked, $sslAlertDays);
                }

                if ($isUp) {
                    $this->resolveOpenIncident($locked, $check, $checkedAt);
                    $locked->update(['current_status' => MonitorStatus::Up]);

                    return $check;
                }

                $latestResults = $locked->checks()
                    ->orderByDesc('id')
                    ->limit($locked->failure_threshold)
                    ->pluck('result');

                $confirmedDown = $latestResults->count() === $locked->failure_threshold
                    && $latestResults->every(fn (string $result): bool => $result === 'down');

                if ($confirmedDown) {
                    $hasOpenIncident = $locked->incidents()->where('status', 'open')->exists();
                    $locked->update(['current_status' => MonitorStatus::Down]);

                    if (! $hasOpenIncident) {
                        $this->openIncident(
                            $locked,
                            $check,
                            $errorMessage ?? 'Health check failed consecutively',
                            $checkedAt
                        );
                    }
                }

                return $check;
            });
        });
    }

    private function openIncident(Monitor $monitor, MonitorCheck $check, string $reason, CarbonInterface $at): void
    {
        $incident = $monitor->incidents()->create([
            'started_by_check_id' => $check->id,
            'status' => 'open',
            'reason' => mb_substr($reason, 0, 500),
            'started_at' => $at,
        ]);

        $this->notifyChannels($monitor, $incident, 'incident_opened');
    }

    private function resolveOpenIncident(Monitor $monitor, MonitorCheck $check, CarbonInterface $at): void
    {
        $incident = $monitor->incidents()
            ->where('status', 'open')
            ->latest('started_at')
            ->first();

        if (! $incident) {
            return;
        }

        $incident->update([
            'resolved_by_check_id' => $check->id,
            'status' => 'resolved',
            'resolved_at' => $at,
            'duration_seconds' => $incident->started_at->diffInSeconds($at),
        ]);

        $this->notifyChannels($monitor, $incident, 'incident_resolved');
    }

    private function notifyChannels(Monitor $monitor, Incident $incident, string $event): void
    {
        DB::afterCommit(function () use ($monitor, $incident, $event): void {
            $channels = $monitor->alertChannels()->where('is_enabled', true)->get();

            if ($channels->isEmpty()) {
                return;
            }

            Notification::send($channels, new MonitorIncidentNotification($incident->fresh('monitor'), $event));
        });
    }

    private function notifySslExpiring(Monitor $monitor, int $daysRemaining): void
    {
        DB::afterCommit(function () use ($monitor, $daysRemaining): void {
            $channels = $monitor->alertChannels()->where('is_enabled', true)->get();

            if ($channels->isEmpty()) {
                return;
            }

            try {
                Notification::send($channels, new SslExpiringNotification($monitor->fresh(), $daysRemaining));
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    private function sanitizeErrorMessage(string $message): string
    {
        $sanitized = preg_replace('/bot[0-9]+:[A-Za-z0-9_-]+/', 'bot[REDACTED]', $message) ?? $message;

        return mb_substr($sanitized, 0, 500);
    }
}
