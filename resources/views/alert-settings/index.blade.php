@extends('layouts.app')
@section('title', 'Alert Settings')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
        <div>
            <div class="small-kicker mb-1">Notifications &amp; Reports</div>
            <h1 class="h2 fw-bold mb-1">Alert Settings</h1>
            <p class="text-muted mb-0">Configure Email/Telegram channels, unified summary report preferences, and inspect delivery logs.</p>
        </div>
        <form method="POST" action="{{ route('alert-settings.summary') }}">
            @csrf
            <button class="btn btn-primary" {{ $monitors->isEmpty() ? 'disabled' : '' }}>
                <i class="bi bi-envelope-paper-fill me-1"></i> Send Unified Summary Now
            </button>
        </form>
    </div>

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card p-4 mb-4">
                <h2 class="h5 fw-bold mb-2">Summary report schedule</h2>
                <p class="small text-muted mb-3">
                    Receive a consolidated report across all your monitors via email and enabled Telegram channels.
                </p>
                <form method="POST" action="{{ route('alert-settings.preferences') }}" class="d-flex gap-2">
                    @csrf
                    <select name="report_frequency" class="form-select">
                        <option value="daily" @selected(($user->report_frequency ?? 'daily') === 'daily')>Daily summary (08:00 UTC)</option>
                        <option value="weekly" @selected(($user->report_frequency ?? 'daily') === 'weekly')>Weekly summary</option>
                        <option value="off" @selected(($user->report_frequency ?? 'daily') === 'off')>Disabled (manual only)</option>
                    </select>
                    <button class="btn btn-outline-primary flex-shrink-0">Save</button>
                </form>
            </div>

            <div class="card p-4 mb-4">
                <h2 class="h5 fw-bold mb-3">Add alert channel</h2>

                @if ($monitors->count())
                    <form method="POST" action="{{ route('alert-settings.store') }}">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="monitor_id">Monitor</label>
                            <select name="monitor_id" id="monitor_id" class="form-select" required>
                                @foreach ($monitors as $monitor)
                                    <option value="{{ $monitor->id }}">{{ $monitor->name }} ({{ $monitor->url }})</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="alertChannelType">Channel type</label>
                            <select name="type" id="alertChannelType" class="form-select">
                                <option value="email">Email (Laravel Mail)</option>
                                <option value="telegram">Telegram Bot</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="alertDestination">Destination (Email or Chat ID)</label>
                            <input name="destination" id="alertDestination" class="form-control" placeholder="alerts@example.com" required>
                        </div>

                        <div class="mb-3" id="telegramSecretWrap">
                            <label class="form-label fw-semibold" for="alertSecret">Telegram Bot Token</label>
                            <input name="secret" id="alertSecret" type="password" class="form-control" placeholder="123456789:ABCdef..." autocomplete="off">
                            <div class="form-text">Stored encrypted in the database using your Laravel APP_KEY.</div>
                        </div>

                        <button class="btn btn-primary w-100">Save alert channel</button>
                    </form>
                @else
                    <p class="text-muted mb-3">Create a monitor first before configuring alert channels.</p>
                    <a href="{{ route('monitors.create') }}" class="btn btn-primary">Add monitor</a>
                @endif
            </div>

            <div class="card p-4">
                <h2 class="h5 fw-bold mb-2">Delivery configuration</h2>
                <p class="small text-muted mb-2">
                    <strong>Email:</strong> Default mailer is <code>{{ config('mail.default') }}</code>. In local testing with <code>MAIL_MAILER=log</code>, welcome emails, reports, and outage alerts are written to <code>storage/logs/laravel.log</code>. Set SMTP settings in <code>.env</code> for live inbox delivery.
                </p>
                <p class="small text-muted mb-0">
                    <strong>Telegram:</strong> Create a bot with <code>@BotFather</code>, send <code>/start</code> to your bot, and enter your numeric Chat ID and Bot Token above. A welcome confirmation is sent immediately upon saving.
                </p>

                @if (count($loggedMailPreview))
                    <div class="border-top pt-3 mt-3">
                        <div class="small fw-semibold mb-2">Recent local logged emails (<code>MAIL_MAILER=log</code>)</div>
                        <div class="bg-light rounded-3 p-2 small font-monospace" style="max-height: 170px; overflow-y: auto;">
                            @foreach ($loggedMailPreview as $line)
                                <div class="text-truncate" title="{{ $line }}">{{ $line }}</div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card overflow-hidden mb-4">
                <div class="p-3 p-lg-4 border-bottom">
                    <h2 class="h5 fw-bold mb-0">Configured channels by monitor</h2>
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($monitors as $monitor)
                        <div class="list-group-item p-3">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <a href="{{ route('monitors.show', $monitor) }}" class="fw-semibold text-decoration-none text-dark">
                                    {{ $monitor->name }}
                                </a>
                                <span class="small text-muted">{{ $monitor->alertChannels->count() }} channel(s)</span>
                            </div>

                            @forelse ($monitor->alertChannels as $channel)
                                <div class="d-flex justify-content-between align-items-center bg-light rounded-3 px-3 py-2 mb-2">
                                    <div>
                                        <span class="badge {{ $channel->type === 'telegram' ? 'text-bg-info' : 'text-bg-primary' }} me-1">
                                            {{ ucfirst($channel->type) }}
                                        </span>
                                        <span class="small fw-semibold">{{ $channel->destination }}</span>
                                        @if ($channel->type === 'telegram')
                                            <span class="small text-muted ms-1">(token encrypted)</span>
                                        @endif
                                        @if (! $channel->is_enabled)
                                            <span class="badge text-bg-secondary ms-1">Disabled</span>
                                        @endif
                                    </div>
                                    <div class="d-flex gap-1">
                                        <form method="POST" action="{{ route('channels.test', [$monitor, $channel->id]) }}">
                                            @csrf
                                            <button class="btn btn-sm btn-outline-primary">Test</button>
                                        </form>
                                        <form method="POST" action="{{ route('channels.toggle', [$monitor, $channel->id]) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button class="btn btn-sm btn-white border">
                                                {{ $channel->is_enabled ? 'Disable' : 'Enable' }}
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('channels.destroy', [$monitor, $channel->id]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger">Remove</button>
                                        </form>
                                    </div>
                                </div>
                            @empty
                                <div class="small text-muted">No alert channels attached to this monitor.</div>
                            @endforelse
                        </div>
                    @empty
                        <div class="p-4 text-center text-muted">No monitors found.</div>
                    @endforelse
                </div>
            </div>

            <div class="card overflow-hidden">
                <div class="p-3 p-lg-4 border-bottom">
                    <h2 class="h5 fw-bold mb-0">Notification delivery logs</h2>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr class="small text-muted">
                                <th>MONITOR</th>
                                <th>CHANNEL</th>
                                <th>EVENT</th>
                                <th>STATUS</th>
                                <th>TIME</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($notificationLogs as $log)
                                <tr>
                                    <td class="small fw-semibold">{{ $log->incident?->monitor?->name ?? '—' }}</td>
                                    <td class="small">
                                        {{ ucfirst($log->alertChannel?->type ?? '—') }}:
                                        {{ $log->alertChannel?->destination ?? 'deleted' }}
                                    </td>
                                    <td class="small">{{ $log->event === 'incident_opened' ? 'Down' : 'Recovered' }}</td>
                                    <td>
                                        <span class="badge {{ $log->status === 'sent' ? 'text-bg-success' : 'text-bg-danger' }}">
                                            {{ ucfirst($log->status) }}
                                        </span>
                                    </td>
                                    <td class="small text-muted">{{ $log->sent_at?->diffForHumans() }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">No notifications have been logged yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    const alertType = document.getElementById('alertChannelType');
    const secretWrap = document.getElementById('telegramSecretWrap');
    const secretInput = document.getElementById('alertSecret');
    const destInput = document.getElementById('alertDestination');

    if (alertType) {
        function toggleTelegramInputs() {
            const isTelegram = alertType.value === 'telegram';
            secretWrap.style.display = isTelegram ? 'block' : 'none';
            secretInput.required = isTelegram;
            destInput.placeholder = isTelegram ? 'Telegram numeric Chat ID (e.g. 123456789)' : 'alerts@example.com';
        }
        alertType.addEventListener('change', toggleTelegramInputs);
        toggleTelegramInputs();
    }
</script>
@endpush
