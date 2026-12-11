<?php

namespace App\Notifications;

use App\Channels\TelegramChannel;
use App\Models\AlertChannel;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountSummaryReportNotification extends Notification
{
    use Queueable;

    /**
     * @param  array{total: int, up: int, down: int, paused: int, avg_response_ms: int|null, uptime_percentage: float|null}  $summary
     * @param  list<array{name: string, url: string, status: string, uptime: float|null, avg_ms: int|null}>  $rows
     */
    public function __construct(
        public User $user,
        public array $summary,
        public array $rows,
        public string $periodLabel = 'Daily'
    ) {
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        if ($notifiable instanceof AlertChannel) {
            return match ($notifiable->type) {
                'email' => ['mail'],
                'telegram' => [TelegramChannel::class],
                default => [],
            };
        }

        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $uptime = $this->summary['uptime_percentage'] !== null
            ? number_format($this->summary['uptime_percentage'], 2) . '%'
            : 'N/A';

        $avgMs = $this->summary['avg_response_ms'] !== null
            ? $this->summary['avg_response_ms'] . ' ms'
            : 'N/A';

        $mail = (new MailMessage())
            ->subject("[PulseCheck] {$this->periodLabel} Account Summary — {$this->summary['up']}/{$this->summary['total']} Operational")
            ->greeting("PulseCheck {$this->periodLabel} Summary for {$this->user->name}")
            ->line("Total Monitors: {$this->summary['total']} (Operational: {$this->summary['up']}, Down: {$this->summary['down']}, Paused: {$this->summary['paused']})")
            ->line("Overall Uptime: {$uptime} | Avg Response Time: {$avgMs}");

        foreach (array_slice($this->rows, 0, 15) as $row) {
            $rowUptime = $row['uptime'] !== null ? number_format($row['uptime'], 2) . '%' : 'N/A';
            $rowLatency = $row['avg_ms'] !== null ? $row['avg_ms'] . ' ms' : 'N/A';
            $mail->line("• {$row['name']} [{$row['status']}] — Uptime: {$rowUptime}, Latency: {$rowLatency}");
        }

        return $mail->action('Open Dashboard', route('dashboard'));
    }

    /**
     * @return array{chat_id: string, text: string}
     */
    public function toTelegram(object $notifiable): array
    {
        $uptime = $this->summary['uptime_percentage'] !== null
            ? number_format($this->summary['uptime_percentage'], 2) . '%'
            : 'N/A';

        $avgMs = $this->summary['avg_response_ms'] !== null
            ? $this->summary['avg_response_ms'] . ' ms'
            : 'N/A';

        $lines = [
            "📋 PulseCheck {$this->periodLabel} Summary",
            "Monitors: {$this->summary['total']} | UP: {$this->summary['up']} | DOWN: {$this->summary['down']} | Paused: {$this->summary['paused']}",
            "Uptime: {$uptime} | Avg Latency: {$avgMs}",
            '---',
        ];

        foreach (array_slice($this->rows, 0, 10) as $row) {
            $icon = match ($row['status']) {
                'UP' => '🟢',
                'DOWN' => '🔴',
                'PAUSED' => '⏸️',
                default => '⚪',
            };
            $rowUptime = $row['uptime'] !== null ? number_format($row['uptime'], 1) . '%' : 'N/A';
            $lines[] = "{$icon} {$row['name']} ({$rowUptime})";
        }

        return [
            'chat_id' => $notifiable->destination,
            'text' => implode("\n", $lines),
        ];
    }
}
