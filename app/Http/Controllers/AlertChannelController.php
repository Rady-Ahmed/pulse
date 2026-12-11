<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAlertChannelRequest;
use App\Models\AlertChannel;
use App\Models\Monitor;
use App\Notifications\AlertChannelWelcomeNotification;
use Illuminate\Http\RedirectResponse;
use Throwable;

class AlertChannelController extends Controller
{
    public function store(StoreAlertChannelRequest $request, Monitor $monitor): RedirectResponse
    {
        $this->authorize('update', $monitor);

        $data = $request->validated();

        $channel = $monitor->alertChannels()->updateOrCreate(
            [
                'type' => $data['type'],
                'destination' => $data['destination'],
            ],
            [
                'secret' => $data['type'] === 'telegram' ? $data['secret'] : null,
                'is_enabled' => true,
            ]
        );

        try {
            $channel->notify(new AlertChannelWelcomeNotification($monitor));

            return back()->with('status', 'Alert channel saved and a welcome confirmation message was sent.');
        } catch (Throwable $e) {
            report($e);

            return back()->with('status', 'Alert channel saved, but welcome message delivery failed: ' . $this->redactSecret($e->getMessage(), $channel->secret));
        }
    }

    public function test(Monitor $monitor, AlertChannel $channel): RedirectResponse
    {
        $this->authorize('update', $monitor);
        abort_unless($channel->monitor_id === $monitor->id, 404);

        try {
            $channel->notify(new AlertChannelWelcomeNotification($monitor, isManualTest: true));

            return back()->with('status', "Test alert sent to {$channel->type} ({$channel->destination}).");
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors([
                'channel_test' => 'Test alert failed: ' . $this->redactSecret($e->getMessage(), $channel->secret),
            ]);
        }
    }

    public function toggle(Monitor $monitor, AlertChannel $channel): RedirectResponse
    {
        $this->authorize('update', $monitor);
        abort_unless($channel->monitor_id === $monitor->id, 404);

        $channel->update(['is_enabled' => ! $channel->is_enabled]);

        return back()->with('status', $channel->is_enabled ? 'Alert channel enabled.' : 'Alert channel disabled.');
    }

    public function destroy(Monitor $monitor, AlertChannel $channel): RedirectResponse
    {
        $this->authorize('update', $monitor);
        abort_unless($channel->monitor_id === $monitor->id, 404);

        $channel->delete();

        return back()->with('status', 'Alert channel removed.');
    }

    private function redactSecret(string $message, ?string $secret): string
    {
        if ($secret) {
            $message = str_replace($secret, '[REDACTED]', $message);
        }

        return preg_replace('/bot[0-9]+:[A-Za-z0-9_-]+/', 'bot[REDACTED]', $message) ?? $message;
    }
}
