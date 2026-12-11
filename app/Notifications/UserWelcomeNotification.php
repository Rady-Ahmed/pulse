<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UserWelcomeNotification extends Notification
{
    use Queueable;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject('Welcome to PulseCheck — Monitoring Workspace Ready')
            ->greeting('Welcome, ' . $notifiable->name . '!')
            ->line('Your PulseCheck uptime monitoring account has been created successfully.')
            ->line('You can now add websites or APIs, configure Email or Telegram alert channels, run instant checks, and track 30-day uptime and incidents.')
            ->action('Open Dashboard', route('dashboard'))
            ->line('Need to customize alerts? Visit Alert Settings in your sidebar at any time.');
    }
}
