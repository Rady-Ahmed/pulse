<?php

namespace App\Listeners;

use App\Models\AlertChannel;
use App\Models\NotificationLog;
use App\Notifications\MonitorIncidentNotification;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSent;

class LogNotificationAttempt
{
    public function handleSent(NotificationSent $event): void
    {
        if (! $event->notification instanceof MonitorIncidentNotification) {
            return;
        }

        if (! $event->notifiable instanceof AlertChannel) {
            return;
        }

        NotificationLog::create([
            'incident_id' => $event->notification->incident->id,
            'alert_channel_id' => $event->notifiable->id,
            'event' => $event->notification->event,
            'status' => 'sent',
            'error_message' => null,
            'sent_at' => now(),
        ]);
    }

    public function handleFailed(NotificationFailed $event): void
    {
        if (! $event->notification instanceof MonitorIncidentNotification) {
            return;
        }

        if (! $event->notifiable instanceof AlertChannel) {
            return;
        }

        $rawMessage = '';
        $exception = $event->data['exception'] ?? null;

        if ($exception instanceof \Throwable) {
            $rawMessage = $exception->getMessage();
        } elseif (is_string($event->data['message'] ?? null)) {
            $rawMessage = $event->data['message'];
        }

        $sanitized = preg_replace('/bot[0-9]+:[A-Za-z0-9_-]+/', 'bot[REDACTED]', $rawMessage) ?? $rawMessage;

        NotificationLog::create([
            'incident_id' => $event->notification->incident->id,
            'alert_channel_id' => $event->notifiable->id,
            'event' => $event->notification->event,
            'status' => 'failed',
            'error_message' => mb_substr($sanitized ?: 'Notification delivery failed.', 0, 1000),
            'sent_at' => now(),
        ]);
    }
}
