<?php

namespace App\Notifications;

use App\Channels\TelegramChannel;
use App\Models\Monitor;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MonitorStatusReportNotification extends Notification
{
    use Queueable;

    /**
     * @param  array{total: int, up: int, down: int, percentage: float, avg_response_ms: int|null}  $uptime
     */
    public function __construct(
        public Monitor $monitor,
        public array $uptime,
        public string $periodLabel = '30-Day'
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
        $status = $this->monitor->is_active
            ? strtoupper($this->monitor->current_status?->value ?? 'pending')
            : 'PAUSED';

        $latestCheck = $this->monitor->checks()->latest('id')->first();
        $openIncidents = $this->monitor->incidents()->where('status', 'open')->count();

        return (new MailMessage())
            ->subject('[PulseCheck Report] ' . $this->monitor->name . ' — ' . $status)
            ->greeting('PulseCheck ' . $this->periodLabel . ' Status Report')
            ->line('Monitor: ' . $this->monitor->name . ' (' . $this->monitor->url . ')')
            ->line('Current Status: ' . $status)
            ->line($this->periodLabel . ' Uptime: ' . ($this->uptime['total'] > 0 ? number_format($this->uptime['percentage'], 2) . '%' : 'N/A') . " ({$this->uptime['up']}/{$this->uptime['total']} checks passed)")
            ->line('Average Response Time: ' . ($this->uptime['avg_response_ms'] !== null ? $this->uptime['avg_response_ms'] . ' ms' : 'N/A'))
            ->line('Last HTTP Status: ' . ($latestCheck?->http_status_code ?? 'N/A'))
            ->line('Open Incidents: ' . $openIncidents)
            ->action('Open Monitor Details', route('monitors.show', $this->monitor));
    }

    /**
     * @return array{chat_id: string, text: string}
     */
    public function toTelegram(object $notifiable): array
    {
        $status = $this->monitor->is_active
            ? strtoupper($this->monitor->current_status?->value ?? 'pending')
            : 'PAUSED';

        $latestCheck = $this->monitor->checks()->latest('id')->first();
        $openIncidents = $this->monitor->incidents()->where('status', 'open')->count();
        $uptimeText = $this->uptime['total'] > 0
            ? number_format($this->uptime['percentage'], 2) . "% ({$this->uptime['up']}/{$this->uptime['total']})"
            : 'N/A';

        $lines = [
            "📊 PulseCheck {$this->periodLabel} Report",
            'Monitor: ' . $this->monitor->name,
            'URL: ' . $this->monitor->url,
            'Status: ' . $status,
            'Uptime: ' . $uptimeText,
            'Avg Response: ' . ($this->uptime['avg_response_ms'] !== null ? $this->uptime['avg_response_ms'] . ' ms' : 'N/A'),
            'Last HTTP Code: ' . ($latestCheck?->http_status_code ?? 'N/A'),
            'Open Incidents: ' . $openIncidents,
            'Generated: ' . now()->toDateTimeString() . ' UTC',
        ];

        return [
            'chat_id' => $notifiable->destination,
            'text' => implode("\n", $lines),
        ];
    }
}
