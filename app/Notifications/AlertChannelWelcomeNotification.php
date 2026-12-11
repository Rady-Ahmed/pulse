<?php

namespace App\Notifications;

use App\Channels\TelegramChannel;
use App\Models\Monitor;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AlertChannelWelcomeNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Monitor $monitor,
        public bool $isManualTest = false
    ) {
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
        $title = $this->isManualTest
            ? 'Test Alert Confirmed'
            : 'Welcome to PulseCheck Alerts';

        return (new MailMessage())
            ->subject('[PulseCheck] ' . $title . ' — ' . $this->monitor->name)
            ->greeting($title)
            ->line('This email channel has been successfully connected to monitor:')
            ->line('Monitor: ' . $this->monitor->name . ' (' . $this->monitor->url . ')')
            ->line('Check interval: every ' . max(1, (int) ($this->monitor->interval_seconds / 60)) . ' minute(s)')
            ->line('You will automatically receive outage alerts, recovery notices, and status reports for this endpoint.')
            ->action('View Monitor Details', route('monitors.show', $this->monitor));
    }

    /**
     * @return array{chat_id: string, text: string}
     */
    public function toTelegram(object $notifiable): array
    {
        $header = $this->isManualTest
            ? '✅ PulseCheck Test Alert'
            : '👋 Welcome to PulseCheck Alerts!';

        $lines = [
            $header,
            'Your Telegram channel is connected and ready.',
            'Monitor: ' . $this->monitor->name,
            'URL: ' . $this->monitor->url,
            'Interval: every ' . max(1, (int) ($this->monitor->interval_seconds / 60)) . ' min',
            'Current status: ' . strtoupper($this->monitor->current_status?->value ?? 'pending'),
            'You will receive DOWN, RECOVERY, and status report notifications here.',
        ];

        return [
            'chat_id' => $notifiable->destination,
            'text' => implode("\n", $lines),
        ];
    }
}
