@extends('layouts.app')
@section('title', $monitor->name)

@section('content')
    <div class="mb-4">
        <a href="{{ route('monitors.index') }}" class="small text-decoration-none text-muted">
            <i class="bi bi-arrow-left"></i> Back to monitors
        </a>

        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mt-3">
            <div>
                <div class="small-kicker mb-1">Monitor details</div>
                <h1 class="h2 fw-bold mb-1">{{ $monitor->name }}</h1>
                <a href="{{ $monitor->url }}" target="_blank" rel="noopener noreferrer" class="text-muted text-decoration-none">
                    {{ $monitor->url }} <i class="bi bi-box-arrow-up-right small"></i>
                </a>
                <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                    @if (! $monitor->is_active)
                        <span class="badge text-bg-secondary">Paused</span>
                    @elseif ($monitor->current_status?->value === 'up')
                        <span class="badge text-bg-success"><i class="bi bi-check-circle me-1"></i>Operational (UP)</span>
                    @elseif ($monitor->current_status?->value === 'down')
                        <span class="badge text-bg-danger"><i class="bi bi-x-circle me-1"></i>Down</span>
                    @else
                        <span class="badge text-bg-light border text-secondary">Pending first check</span>
                    @endif

                    @if ($monitor->expected_keyword)
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                            <i class="bi bi-search me-1"></i>Keyword: {{ \Illuminate\Support\Str::limit($monitor->expected_keyword, 24) }}
                        </span>
                    @endif

                    @if ($monitor->is_public && $monitor->public_slug)
                        <a href="{{ route('status.public', $monitor->public_slug) }}" target="_blank" rel="noopener noreferrer"
                           class="badge bg-info-subtle text-info-emphasis border border-info-subtle text-decoration-none">
                            <i class="bi bi-globe2 me-1"></i>Public Status Page <i class="bi bi-box-arrow-up-right ms-1"></i>
                        </a>
                    @endif
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <form method="POST" action="{{ route('monitors.check', $monitor) }}" class="js-check-now-form">
                    @csrf
                    <button class="btn btn-primary js-check-now-btn" {{ ! $monitor->is_active ? 'disabled' : '' }}>
                        <i class="bi bi-arrow-clockwise me-1"></i> Check Now
                    </button>
                </form>

                <form method="POST" action="{{ route('monitors.toggle', $monitor) }}">
                    @csrf
                    <button class="btn btn-outline-secondary">
                        <i class="bi {{ $monitor->is_active ? 'bi-pause-fill' : 'bi-play-fill' }} me-1"></i>
                        {{ $monitor->is_active ? 'Pause' : 'Resume' }}
                    </button>
                </form>

                <form method="POST" action="{{ route('monitors.report', $monitor) }}">
                    @csrf
                    <button class="btn btn-outline-info">
                        <i class="bi bi-send-check me-1"></i> Send Report
                    </button>
                </form>

                <a href="{{ route('monitors.edit', $monitor) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-sliders me-1"></i> Edit
                </a>

                <form method="POST" action="{{ route('monitors.destroy', $monitor) }}" onsubmit="return confirm('Delete this monitor and all its check/incident history?')">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-outline-danger">
                        <i class="bi bi-trash me-1"></i> Delete
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="card p-4 h-100">
                <div class="text-muted small mb-1">30-day uptime</div>
                <div class="stat text-primary">{{ $uptime['total'] ? number_format($uptime['percentage'], 2) . '%' : '—' }}</div>
                <div class="small text-muted mt-1">{{ $uptime['up'] }} / {{ $uptime['total'] }} checks passed</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card p-4 h-100">
                <div class="text-muted small mb-1">Last response time</div>
                <div class="stat">
                    {{ $monitor->checks->first()?->response_time_ms ?? '—' }}
                    @if ($monitor->checks->first()?->response_time_ms)
                        <span class="fs-6 fw-normal text-muted">ms</span>
                    @endif
                </div>
                <div class="small text-muted mt-1">
                    Avg: {{ $uptime['avg_response_ms'] !== null ? $uptime['avg_response_ms'] . ' ms' : '—' }}
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card p-4 h-100">
                <div class="text-muted small mb-1">Last check</div>
                <div class="stat" style="font-size:1.3rem">{{ $monitor->last_checked_at?->diffForHumans() ?? 'Not yet' }}</div>
                <div class="small text-muted mt-1">{{ $monitor->last_checked_at?->format('Y-m-d H:i:s') ?? 'Awaiting check' }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card p-4 h-100">
                @php
                    $sslDays = $monitor->sslDaysRemaining();
                @endphp
                <div class="text-muted small mb-1">SSL certificate</div>
                @if ($sslDays !== null)
                    <div class="stat {{ $sslDays <= 7 ? 'text-danger' : ($sslDays <= 14 ? 'text-warning' : 'text-success') }}" style="font-size:1.35rem">
                        {{ $sslDays > 0 ? $sslDays . ' days left' : 'Expired' }}
                    </div>
                    <div class="small text-muted mt-1 text-truncate" title="{{ $monitor->ssl_issuer }}">
                        {{ $monitor->ssl_expires_at->format('M d, Y') }} · {{ $monitor->ssl_issuer ?? 'TLS' }}
                    </div>
                @else
                    <div class="stat" style="font-size:1.35rem">
                        {{ str_starts_with(strtolower($monitor->url), 'https://') ? 'Pending' : 'HTTP' }}
                    </div>
                    <div class="small text-muted mt-1">
                        {{ str_starts_with(strtolower($monitor->url), 'https://') ? 'Checked on next UP run' : 'TLS not applicable' }}
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="card p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
            <div>
                <h2 class="h5 fw-bold mb-1">Response time &amp; uptime history</h2>
                <p class="small text-muted mb-0">Last {{ $chronologicalChecks->count() }} checks recorded for this endpoint.</p>
            </div>
            <div class="uptime-bars" title="Oldest to newest">
                @forelse ($chronologicalChecks as $bar)
                    <span class="uptime-bar {{ $bar->result === 'up' ? 'uptime-bar-up' : 'uptime-bar-down' }}"
                          title="{{ strtoupper($bar->result) }} · HTTP {{ $bar->http_status_code ?? '—' }} · {{ $bar->response_time_ms ?? '—' }} ms ({{ $bar->checked_at->format('H:i:s') }})"></span>
                @empty
                    <span class="small text-muted">No samples yet</span>
                @endforelse
            </div>
        </div>

        @if ($chronologicalChecks->count())
            <div style="height: 220px;">
                <canvas id="responseTimeChart"></canvas>
            </div>
        @else
            <div class="text-center text-muted py-4 small">Run "Check Now" to populate the response time chart.</div>
        @endif
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card overflow-hidden mb-4">
                <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h2 class="h5 fw-bold mb-0">Check history</h2>
                        <span class="small text-muted">Latest 30 checks</span>
                    </div>
                    <a href="{{ route('monitors.export-checks', $monitor) }}" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-download me-1"></i> Export CSV
                    </a>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr class="small text-muted">
                                <th>RESULT</th>
                                <th>HTTP</th>
                                <th>RESPONSE</th>
                                <th>DETAILS</th>
                                <th>TIME</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($monitor->checks as $check)
                                <tr>
                                    <td>
                                        @if ($check->result === 'up')
                                            <span class="badge text-bg-success">UP</span>
                                        @else
                                            <span class="badge text-bg-danger">DOWN</span>
                                        @endif
                                    </td>
                                    <td class="small">{{ $check->http_status_code ?? '—' }}</td>
                                    <td class="small">{{ $check->response_time_ms !== null ? $check->response_time_ms . ' ms' : '—' }}</td>
                                    <td class="small text-muted text-truncate" style="max-width:220px" title="{{ $check->error_message }}">
                                        {{ $check->error_message ?? 'OK' }}
                                    </td>
                                    <td class="small text-muted">{{ $check->checked_at->format('M d, H:i:s') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">
                                        No checks recorded yet. Click <strong>Check Now</strong> or wait for the scheduler.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card overflow-hidden">
                <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                    <h2 class="h5 fw-bold mb-0">Incident history</h2>
                    <a href="{{ route('monitors.export-incidents', $monitor) }}" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-download me-1"></i> Export CSV
                    </a>
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($monitor->incidents as $incident)
                        <div class="list-group-item p-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <strong>
                                    @if ($incident->status === 'open')
                                        <span class="badge text-bg-danger me-1">Open</span> Service outage
                                    @else
                                        <span class="badge text-bg-success me-1">Resolved</span> Outage recovered
                                    @endif
                                </strong>
                                <span class="small text-muted">{{ $incident->started_at->format('M d, H:i:s') }}</span>
                            </div>
                            <div class="small text-muted mt-1">{{ $incident->reason }}</div>
                            @if ($incident->resolved_at)
                                <div class="small text-success mt-1">
                                    Resolved {{ $incident->resolved_at->diffForHumans() }} · Duration {{ gmdate('H:i:s', $incident->duration_seconds ?? 0) }}
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="p-4 text-center text-muted">No incidents recorded for this monitor.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card p-4 mb-4">
                <h2 class="h5 fw-bold">Alert channels</h2>
                <p class="small text-muted">Notifications fire when an incident opens after {{ $monitor->failure_threshold }} failure(s), on recovery, and on SSL expiry warnings.</p>

                @forelse ($monitor->alertChannels as $channel)
                    <div class="d-flex justify-content-between align-items-center border rounded-3 p-2 mb-2">
                        <div class="min-w-0">
                            <div class="fw-semibold small text-capitalize">
                                {{ $channel->type }}
                                @if (! $channel->is_enabled)
                                    <span class="badge text-bg-secondary ms-1">Disabled</span>
                                @endif
                            </div>
                            <div class="small text-muted text-truncate">{{ $channel->destination }}</div>
                        </div>
                        <div class="d-flex gap-1">
                            <form method="POST" action="{{ route('channels.test', [$monitor, $channel->id]) }}">
                                @csrf
                                <button class="btn btn-sm btn-light text-primary" title="Send Test Alert">
                                    <i class="bi bi-send"></i>
                                </button>
                            </form>
                            <form method="POST" action="{{ route('channels.toggle', [$monitor, $channel->id]) }}">
                                @csrf
                                @method('PATCH')
                                <button class="btn btn-sm btn-light" title="{{ $channel->is_enabled ? 'Disable' : 'Enable' }}">
                                    <i class="bi {{ $channel->is_enabled ? 'bi-toggle-on text-success' : 'bi-toggle-off text-muted' }}"></i>
                                </button>
                            </form>
                            <form method="POST" action="{{ route('channels.destroy', [$monitor, $channel->id]) }}">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-light text-danger" title="Remove">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                @empty
                    <div class="text-muted small mb-3">No alert channels configured yet.</div>
                @endforelse

                <form method="POST" action="{{ route('channels.store', $monitor) }}" class="border-top pt-3 mt-3">
                    @csrf
                    <label class="form-label small fw-semibold" for="channelType">Add alert channel</label>
                    <select name="type" id="channelType" class="form-select mb-2">
                        <option value="email">Email</option>
                        <option value="telegram">Telegram</option>
                    </select>
                    <input name="destination" id="channelDestination" class="form-control mb-2" placeholder="Email address or Telegram Chat ID" required>
                    <input name="secret" id="channelSecret" type="password" class="form-control mb-2" placeholder="Telegram bot token (encrypted at rest)" autocomplete="off">
                    <div class="form-text mb-2">
                        For Telegram, create a bot via @BotFather, send /start to your bot, then enter your numeric Chat ID and Bot Token.
                    </div>
                    <button class="btn btn-sm btn-outline-primary">Save channel</button>
                </form>
            </div>

            <div class="card p-4 mb-4">
                <h2 class="h5 fw-bold mb-3">Monitor configuration</h2>
                <dl class="row small mb-0">
                    <dt class="col-6 text-muted">HTTP method</dt>
                    <dd class="col-6 text-end">{{ $monitor->method }}</dd>
                    <dt class="col-6 text-muted">Interval</dt>
                    <dd class="col-6 text-end">{{ (int) ($monitor->interval_seconds / 60) }} min</dd>
                    <dt class="col-6 text-muted">Timeout</dt>
                    <dd class="col-6 text-end">{{ $monitor->timeout_seconds }} sec</dd>
                    <dt class="col-6 text-muted">Expected status</dt>
                    <dd class="col-6 text-end">{{ $monitor->expected_status_code }}</dd>
                    <dt class="col-6 text-muted">Expected keyword</dt>
                    <dd class="col-6 text-end">{{ $monitor->expected_keyword ?? '—' }}</dd>
                    <dt class="col-6 text-muted">Failure threshold</dt>
                    <dd class="col-6 text-end">{{ $monitor->failure_threshold }} check(s)</dd>
                    <dt class="col-6 text-muted">Next scheduled check</dt>
                    <dd class="col-6 text-end">{{ $monitor->next_check_at?->diffForHumans() ?? 'Paused' }}</dd>
                    <dt class="col-6 text-muted">Created</dt>
                    <dd class="col-6 text-end">{{ $monitor->created_at->format('M d, Y') }}</dd>
                </dl>
            </div>

            <div class="card p-4">
                <h2 class="h5 fw-bold mb-3">Recent notification logs</h2>
                @forelse ($notificationLogs as $log)
                    <div class="border-bottom py-2 small">
                        <div class="d-flex justify-content-between">
                            <span class="fw-semibold">{{ $log->event === 'incident_opened' ? 'Down alert' : 'Recovery alert' }}</span>
                            <span class="badge {{ $log->status === 'sent' ? 'text-bg-success' : 'text-bg-danger' }}">
                                {{ ucfirst($log->status) }}
                            </span>
                        </div>
                        <div class="text-muted">
                            {{ ucfirst($log->alertChannel?->type ?? 'channel') }} · {{ $log->alertChannel?->destination ?? 'deleted' }}
                        </div>
                        @if ($log->error_message)
                            <div class="text-danger mt-1">{{ $log->error_message }}</div>
                        @endif
                    </div>
                @empty
                    <div class="text-muted small">No notifications dispatched for this monitor yet.</div>
                @endforelse
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
    const channelType = document.getElementById('channelType');
    const channelSecret = document.getElementById('channelSecret');
    const channelDestination = document.getElementById('channelDestination');

    function syncChannelFields() {
        const isTelegram = channelType.value === 'telegram';
        channelSecret.style.display = isTelegram ? 'block' : 'none';
        channelSecret.required = isTelegram;
        channelDestination.placeholder = isTelegram ? 'Telegram numeric Chat ID (e.g. 123456789)' : 'alerts@example.com';
    }

    channelType.addEventListener('change', syncChannelFields);
    syncChannelFields();

    const chartCanvas = document.getElementById('responseTimeChart');
    if (chartCanvas && typeof Chart !== 'undefined') {
        const labels = @json($chartLabels);
        const latencies = @json($chartLatencies);
        const results = @json($chartResults);
        const pointColors = results.map(r => r === 'up' ? '#16a34a' : '#dc2626');

        new Chart(chartCanvas, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Response Time (ms)',
                    data: latencies,
                    borderColor: '#405cf5',
                    backgroundColor: 'rgba(64, 92, 245, 0.08)',
                    pointBackgroundColor: pointColors,
                    pointBorderColor: pointColors,
                    pointRadius: 4,
                    tension: 0.28,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: value => value + ' ms'
                        }
                    }
                }
            }
        });
    }
</script>
@endpush
