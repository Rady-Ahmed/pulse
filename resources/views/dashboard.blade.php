@extends('layouts.app')
@section('title', 'Dashboard')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
        <div>
            <div class="small-kicker mb-1">Monitoring overview</div>
            <h1 class="h2 fw-bold mb-1">Dashboard</h1>
            <p class="text-muted mb-0">Live status, latency, uptime, and recent incidents across your monitored endpoints.</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="form-check form-switch me-2">
                <input class="form-check-input" type="checkbox" role="switch" id="autoRefreshToggle" checked>
                <label class="form-check-label small text-muted" for="autoRefreshToggle">
                    Auto-refresh (30s) · <span id="lastSyncTime">{{ now()->format('H:i:s') }}</span>
                </label>
            </div>
            <a href="{{ route('monitors.index') }}" class="btn btn-outline-secondary">All monitors</a>
            <a href="{{ route('monitors.create') }}" class="btn btn-primary">
                <i class="bi bi-plus-lg me-1"></i> Add monitor
            </a>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card kpi-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small">Total monitors</span>
                    <span class="kpi-icon bg-light text-secondary"><i class="bi bi-hdd-stack"></i></span>
                </div>
                <div class="stat" id="statTotal">{{ $stats['total'] }}</div>
                <div class="small text-muted mt-1" id="statPaused">{{ $stats['paused'] }} paused</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card kpi-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small">Operational</span>
                    <span class="kpi-icon bg-success-subtle text-success"><i class="bi bi-check2-circle"></i></span>
                </div>
                <div class="stat text-success" id="statUp">{{ $stats['up'] }}</div>
                <div class="small text-muted mt-1">Currently UP</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card kpi-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small">Down</span>
                    <span class="kpi-icon bg-danger-subtle text-danger"><i class="bi bi-exclamation-triangle"></i></span>
                </div>
                <div class="stat text-danger" id="statDown">{{ $stats['down'] }}</div>
                <div class="small text-muted mt-1">Active outages</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-3">
            <div class="card kpi-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small">Avg response time</span>
                    <span class="kpi-icon bg-info-subtle text-info-emphasis"><i class="bi bi-speedometer2"></i></span>
                </div>
                <div class="stat" id="statAvgMs">
                    {{ $stats['avg_response_ms'] !== null ? $stats['avg_response_ms'] . ' ms' : '—' }}
                </div>
                <div class="small text-muted mt-1">30-day average latency</div>
            </div>
        </div>
        <div class="col-12 col-md-8 col-xl-3">
            <div class="card kpi-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small">30-day uptime</span>
                    <span class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-graph-up-arrow"></i></span>
                </div>
                <div class="stat text-primary" id="statUptime">
                    {{ $stats['uptime_percentage'] !== null ? number_format($stats['uptime_percentage'], 2) . '%' : '—' }}
                </div>
                <div class="small text-muted mt-1">Sampled across all monitors</div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card overflow-hidden mb-4">
                <div class="p-3 p-lg-4 border-bottom d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="h5 fw-bold mb-1">Monitors &amp; status</h2>
                        <p class="small text-muted mb-0">Quick overview with recent uptime history bars.</p>
                    </div>
                    <a href="{{ route('monitors.index') }}" class="btn btn-sm btn-light">View all</a>
                </div>

                @if ($monitors->count())
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr class="small text-muted">
                                    <th>MONITOR</th>
                                    <th>STATUS</th>
                                    <th>HISTORY</th>
                                    <th>RESPONSE</th>
                                    <th class="text-end">ACTIONS</th>
                                </tr>
                            </thead>
                            <tbody id="dashboardMonitorsBody">
                                @foreach ($monitors as $monitor)
                                    <tr data-monitor-id="{{ $monitor->id }}">
                                        <td>
                                            <a class="fw-semibold text-decoration-none text-dark" href="{{ route('monitors.show', $monitor) }}">
                                                {{ $monitor->name }}
                                            </a>
                                            <div class="small text-muted text-truncate" style="max-width:210px">{{ $monitor->url }}</div>
                                        </td>
                                        <td class="js-monitor-status">
                                            @if (! $monitor->is_active)
                                                <span class="badge text-bg-secondary">Paused</span>
                                            @elseif ($monitor->current_status?->value === 'up')
                                                <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                    <i class="status-dot dot-up"></i>UP
                                                </span>
                                            @elseif ($monitor->current_status?->value === 'down')
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                                    <i class="status-dot dot-down"></i>DOWN
                                                </span>
                                            @else
                                                <span class="badge bg-light text-secondary border">
                                                    <i class="status-dot dot-pending"></i>Pending
                                                </span>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="uptime-bars js-monitor-bars" title="Recent checks">
                                                @forelse ($monitor->checks->reverse() as $bar)
                                                    <span class="uptime-bar {{ $bar->result === 'up' ? 'uptime-bar-up' : 'uptime-bar-down' }}"
                                                          title="{{ strtoupper($bar->result) }} · {{ $bar->response_time_ms }} ms"></span>
                                                @empty
                                                    <span class="small text-muted">—</span>
                                                @endforelse
                                            </div>
                                        </td>
                                        <td class="small js-monitor-latency">
                                            {{ $monitor->latestCheck?->response_time_ms ? $monitor->latestCheck->response_time_ms . ' ms' : '—' }}
                                            <div class="text-muted js-monitor-checked" style="font-size:.75rem">
                                                {{ $monitor->last_checked_at?->diffForHumans() ?? 'Not yet' }}
                                            </div>
                                        </td>
                                        <td class="text-end">
                                            <div class="d-inline-flex gap-1">
                                                <form method="POST" action="{{ route('monitors.check', $monitor) }}" class="js-check-now-form">
                                                    @csrf
                                                    <button class="btn btn-sm btn-outline-primary js-check-now-btn" {{ ! $monitor->is_active ? 'disabled' : '' }} title="Check Now">
                                                        <i class="bi bi-arrow-clockwise"></i>
                                                    </button>
                                                </form>
                                                <a href="{{ route('monitors.show', $monitor) }}" class="btn btn-sm btn-light">Details</a>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="text-center py-5 px-3">
                        <div class="display-6 text-primary mb-3"><i class="bi bi-radar"></i></div>
                        <h3 class="h5 fw-bold">No monitors yet</h3>
                        <p class="text-muted">Add your first website or API endpoint to start monitoring.</p>
                        <a href="{{ route('monitors.create') }}" class="btn btn-primary">Add first monitor</a>
                    </div>
                @endif
            </div>

            <div class="card overflow-hidden">
                <div class="p-3 p-lg-4 border-bottom">
                    <h2 class="h5 fw-bold mb-1">Latest check results</h2>
                    <p class="small text-muted mb-0">Most recent HTTP checks recorded in the database.</p>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr class="small text-muted">
                                <th>MONITOR</th>
                                <th>RESULT</th>
                                <th>HTTP</th>
                                <th>LATENCY</th>
                                <th>TIME</th>
                            </tr>
                        </thead>
                        <tbody id="recentChecksBody">
                            @forelse ($recentChecks as $check)
                                <tr>
                                    <td class="small fw-semibold">
                                        @if ($check->monitor)
                                            <a href="{{ route('monitors.show', $check->monitor) }}" class="text-decoration-none text-dark">
                                                {{ $check->monitor->name }}
                                            </a>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td>
                                        @if ($check->result === 'up')
                                            <span class="badge text-bg-success">UP</span>
                                        @else
                                            <span class="badge text-bg-danger">DOWN</span>
                                        @endif
                                    </td>
                                    <td class="small">{{ $check->http_status_code ?? '—' }}</td>
                                    <td class="small">{{ $check->response_time_ms ? $check->response_time_ms . ' ms' : '—' }}</td>
                                    <td class="small text-muted">{{ $check->checked_at?->diffForHumans() }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">No checks have run yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card overflow-hidden">
                <div class="p-3 p-lg-4 border-bottom d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="h5 fw-bold mb-1">Latest incidents</h2>
                        <p class="small text-muted mb-0">Confirmed outages and automatic recoveries.</p>
                    </div>
                    <a href="{{ route('alert-settings.index') }}" class="btn btn-sm btn-light">Alerts</a>
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($latestIncidents as $incident)
                        <div class="list-group-item p-3">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <div class="fw-semibold">
                                        @if ($incident->monitor)
                                            <a href="{{ route('monitors.show', $incident->monitor) }}" class="text-decoration-none text-dark">
                                                {{ $incident->monitor->name }}
                                            </a>
                                        @endif
                                    </div>
                                    <div class="small text-muted mt-1">{{ $incident->reason }}</div>
                                </div>
                                @if ($incident->status === 'open')
                                    <span class="badge text-bg-danger">Open</span>
                                @else
                                    <span class="badge text-bg-success">Resolved</span>
                                @endif
                            </div>
                            <div class="small text-muted mt-2">
                                Started {{ $incident->started_at->diffForHumans() }}
                                @if ($incident->resolved_at)
                                    · Resolved in {{ gmdate('H:i:s', $incident->duration_seconds ?? 0) }}
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="p-4 text-center text-muted">
                            <i class="bi bi-shield-check fs-3 text-success d-block mb-2"></i>
                            No incidents recorded. All monitored systems look healthy.
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    (function () {
        const toggle = document.getElementById('autoRefreshToggle');
        const syncEl = document.getElementById('lastSyncTime');
        if (!toggle) return;

        function statusBadgeHtml(status) {
            if (status === 'paused') return '<span class="badge text-bg-secondary">Paused</span>';
            if (status === 'up') return '<span class="badge bg-success-subtle text-success border border-success-subtle"><i class="status-dot dot-up"></i>UP</span>';
            if (status === 'down') return '<span class="badge bg-danger-subtle text-danger border border-danger-subtle"><i class="status-dot dot-down"></i>DOWN</span>';
            return '<span class="badge bg-light text-secondary border"><i class="status-dot dot-pending"></i>Pending</span>';
        }

        async function refreshDashboard() {
            if (!toggle.checked || document.hidden) return;
            try {
                const res = await fetch('{{ route('dashboard.live') }}', { headers: { 'Accept': 'application/json' } });
                if (!res.ok) return;
                const data = await res.json();

                document.getElementById('statTotal').textContent = data.stats.total;
                document.getElementById('statPaused').textContent = data.stats.paused + ' paused';
                document.getElementById('statUp').textContent = data.stats.up;
                document.getElementById('statDown').textContent = data.stats.down;
                document.getElementById('statAvgMs').textContent = data.stats.avg_response_ms !== null ? data.stats.avg_response_ms + ' ms' : '—';
                document.getElementById('statUptime').textContent = data.stats.uptime_percentage !== null ? Number(data.stats.uptime_percentage).toFixed(2) + '%' : '—';

                data.monitors.forEach(function (m) {
                    const row = document.querySelector(`tr[data-monitor-id="${m.id}"]`);
                    if (!row) return;
                    const statusCell = row.querySelector('.js-monitor-status');
                    const barsCell = row.querySelector('.js-monitor-bars');
                    const latCell = row.querySelector('.js-monitor-latency');

                    if (statusCell) statusCell.innerHTML = statusBadgeHtml(m.status);
                    if (barsCell) {
                        barsCell.innerHTML = m.bars.length
                            ? m.bars.map(b => `<span class="uptime-bar ${b.result === 'up' ? 'uptime-bar-up' : 'uptime-bar-down'}" title="${b.result.toUpperCase()} · ${b.ms ?? '—'} ms"></span>`).join('')
                            : '<span class="small text-muted">—</span>';
                    }
                    if (latCell) {
                        const msText = m.response_time_ms ? m.response_time_ms + ' ms' : '—';
                        latCell.innerHTML = `${msText}<div class="text-muted js-monitor-checked" style="font-size:.75rem">${m.last_checked_human}</div>`;
                    }
                });

                const checksBody = document.getElementById('recentChecksBody');
                if (checksBody && data.recent_checks.length) {
                    checksBody.innerHTML = data.recent_checks.map(c => `
                        <tr>
                            <td class="small fw-semibold"><a href="/monitors/${c.monitor_id}" class="text-decoration-none text-dark">${c.monitor_name}</a></td>
                            <td><span class="badge ${c.result === 'up' ? 'text-bg-success' : 'text-bg-danger'}">${c.result.toUpperCase()}</span></td>
                            <td class="small">${c.http_status_code ?? '—'}</td>
                            <td class="small">${c.response_time_ms ? c.response_time_ms + ' ms' : '—'}</td>
                            <td class="small text-muted">${c.checked_human ?? ''}</td>
                        </tr>
                    `).join('');
                }

                if (syncEl) syncEl.textContent = data.updated_at;
            } catch (e) {
                // Keep UI quiet on transient polling error
            }
        }

        setInterval(refreshDashboard, 30000);
    })();
</script>
@endpush
