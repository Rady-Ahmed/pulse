<?php

namespace App\Notifications;

use App\Channels\TelegramChannel;
use App\Models\Incident;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MonitorIncidentNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Incident $incident,
        public string $event
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return match ($notifiable->type) {
            'email' => ['mail'],
            'telegram' => [TelegramChannel::class],
            default => [],
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        $monitor = $this->incident->monitor;
        $isDown = $this->event === 'incident_opened';
        $subjectPrefix = $isDown ? '[DOWN] ' : '[RECOVERED] ';

        $mail = (new MailMessage())
            ->subject($subjectPrefix . $monitor->name)
            ->greeting('PulseCheck Alert')
            ->line($monitor->name . ' (' . $monitor->url . ') ' . ($isDown ? 'appears to be DOWN.' : 'is responding again.'))
            ->line('Reason: ' . ($this->incident->reason ?? 'Health check status changed'));

        if (! $isDown && $this->incident->duration_seconds !== null) {
            $mail->line('Downtime duration: ' . gmdate('H:i:s', $this->incident->duration_seconds));
        }

        return $mail
            ->line('Time: ' . now()->toDateTimeString() . ' UTC')
            ->action('View Monitor', route('monitors.show', $monitor));
    }

    /**
     * @return array{chat_id: string, text: string}
     */
    public function toTelegram(object $notifiable): array
    {
        $monitor = $this->incident->monitor;
        $isDown = $this->event === 'incident_opened';

        $lines = [
            ($isDown ? '🔴 DOWN: ' : '🟢 RECOVERED: ') . $monitor->name,
            'URL: ' . $monitor->url,
            'Reason: ' . ($this->incident->reason ?? 'Status changed'),
        ];

        if (! $isDown && $this->incident->duration_seconds !== null) {
            $lines[] = 'Duration: ' . gmdate('H:i:s', $this->incident->duration_seconds);
        }

        $lines[] = 'Time: ' . now()->toDateTimeString() . ' UTC';

        return [
            'chat_id' => $notifiable->destination,
            'text' => implode("\n", $lines),
        ];
    }
}
