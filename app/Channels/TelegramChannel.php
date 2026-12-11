<?php

namespace App\Channels;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class TelegramChannel
{
    public function send(object $notifiable, object $notification): void
    {
        $token = $notifiable->secret;

        if (! $token) {
            throw new RuntimeException('Telegram bot token is missing.');
        }

        $payload = $notification->toTelegram($notifiable);

        try {
            $response = Http::asForm()
                ->timeout(10)
                ->post("https://api.telegram.org/bot{$token}/sendMessage", $payload);
        } catch (\Throwable $e) {
            $safeMessage = str_replace($token, '[REDACTED]', $e->getMessage());
            throw new RuntimeException('Telegram request failed: ' . mb_substr($safeMessage, 0, 300), 0, $e);
        }

        if (! $response->successful() || ! $response->json('ok')) {
            $safeBody = str_replace($token, '[REDACTED]', $response->body());
            throw new RuntimeException('Telegram delivery failed: ' . mb_substr($safeBody, 0, 300));
        }
    }
}
