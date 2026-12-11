<?php

namespace App\Notifications;

use App\Channels\TelegramChannel;
use App\Models\Monitor;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SslExpiringNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Monitor $monitor,
        public int $daysRemaining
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
        $label = $this->daysRemaining <= 0
            ? 'SSL Certificate EXPIRED'
            : "SSL Certificate Expiring in {$this->daysRemaining} day(s)";

        return (new MailMessage())
            ->subject("[PulseCheck SSL] {$label} — {$this->monitor->name}")
            ->greeting('SSL Certificate Warning')
            ->line("Monitor: {$this->monitor->name} ({$this->monitor->url})")
            ->line("Days Remaining: {$this->daysRemaining}")
            ->line('Expires At: ' . ($this->monitor->ssl_expires_at?->toDateTimeString() ?? 'Unknown') . ' UTC')
            ->line('Issuer: ' . ($this->monitor->ssl_issuer ?? 'Unknown CA'))
            ->action('Inspect Monitor', route('monitors.show', $this->monitor));
    }

    /**
     * @return array{chat_id: string, text: string}
     */
    public function toTelegram(object $notifiable): array
    {
        $status = $this->daysRemaining <= 0
            ? '❌ SSL EXPIRED'
            : "⚠️ SSL Expiring in {$this->daysRemaining} day(s)";

        return [
            'chat_id' => $notifiable->destination,
            'text' => implode("\n", [
                $status . ': ' . $this->monitor->name,
                'URL: ' . $this->monitor->url,
                'Expires: ' . ($this->monitor->ssl_expires_at?->format('Y-m-d H:i') ?? 'Unknown') . ' UTC',
                'Issuer: ' . ($this->monitor->ssl_issuer ?? 'Unknown CA'),
            ]),
        ];
    }
}
