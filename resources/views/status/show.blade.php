<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $monitor->name }} · Public Status</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            background: radial-gradient(circle at top right, rgba(79, 70, 229, 0.08), transparent 45%), #f3f6fb;
            color: #0f172a;
            font-family: 'Inter', ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
        }
        .card {
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            box-shadow: 0 4px 18px rgba(15, 23, 42, 0.04);
        }
        .uptime-bars {
            display: flex;
            align-items: center;
            gap: 4px;
            flex-wrap: wrap;
        }
        .uptime-bar {
            display: inline-block;
            width: 10px;
            height: 28px;
            border-radius: 4px;
            background: #cbd5e1;
        }
        .uptime-bar-up { background: #16a34a; }
        .uptime-bar-down { background: #dc2626; }
    </style>
</head>
<body>
<main class="container py-5" style="max-width: 900px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <x-brand-logo :size="36" />
        <span class="small text-muted">Updated {{ $monitor->last_checked_at?->diffForHumans() ?? 'recently' }}</span>
    </div>

    <div class="card p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h1 class="h3 fw-bold mb-1">{{ $monitor->name }}</h1>
                <div class="text-muted small">{{ parse_url($monitor->url, PHP_URL_HOST) }}</div>
            </div>
            <div>
                @if (! $monitor->is_active)
                    <span class="badge text-bg-secondary fs-6 px-3 py-2">Monitoring Paused</span>
                @elseif ($monitor->current_status?->value === 'up')
                    <span class="badge text-bg-success fs-6 px-3 py-2"><i class="bi bi-check-circle me-1"></i>All Systems Operational</span>
                @elseif ($monitor->current_status?->value === 'down')
                    <span class="badge text-bg-danger fs-6 px-3 py-2"><i class="bi bi-exclamation-octagon me-1"></i>Service Disruption</span>
                @else
                    <span class="badge text-bg-light border text-secondary fs-6 px-3 py-2">Awaiting Initial Check</span>
                @endif
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card p-4 h-100">
                <div class="small text-muted mb-1">30-Day Uptime</div>
                <div class="fs-2 fw-bold text-primary">{{ $uptime['total'] ? number_format($uptime['percentage'], 2) . '%' : '—' }}</div>
                <div class="small text-muted">{{ $uptime['up'] }} / {{ $uptime['total'] }} checks up</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card p-4 h-100">
                <div class="small text-muted mb-1">Average Response</div>
                <div class="fs-2 fw-bold">{{ $uptime['avg_response_ms'] !== null ? $uptime['avg_response_ms'] . ' ms' : '—' }}</div>
                <div class="small text-muted">30-day average latency</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card p-4 h-100">
                @php $sslDays = $monitor->sslDaysRemaining(); @endphp
                <div class="small text-muted mb-1">SSL Certificate</div>
                <div class="fs-4 fw-bold">{{ $sslDays !== null ? ($sslDays > 0 ? $sslDays . ' days left' : 'Expired') : '—' }}</div>
                <div class="small text-muted">{{ $monitor->ssl_issuer ?? 'TLS status' }}</div>
            </div>
        </div>
    </div>

    <div class="card p-4 mb-4">
        <h2 class="h5 fw-bold mb-3">Recent Uptime &amp; Response Time</h2>
        <div class="uptime-bars mb-4">
            @forelse ($chronologicalChecks as $bar)
                <span class="uptime-bar {{ $bar->result === 'up' ? 'uptime-bar-up' : 'uptime-bar-down' }}"
                      title="{{ strtoupper($bar->result) }} · {{ $bar->response_time_ms ?? '—' }} ms"></span>
            @empty
                <span class="text-muted small">No checks recorded yet.</span>
            @endforelse
        </div>

        @if ($chronologicalChecks->count())
            <div style="height: 200px;">
                <canvas id="publicLatencyChart"></canvas>
            </div>
        @endif
    </div>

    <div class="card overflow-hidden">
        <div class="p-3 border-bottom">
            <h2 class="h5 fw-bold mb-0">Recent Incidents</h2>
        </div>
        <div class="list-group list-group-flush">
            @forelse ($monitor->incidents as $incident)
                <div class="list-group-item p-3">
                    <div class="d-flex justify-content-between">
                        <span class="fw-semibold">
                            <span class="badge {{ $incident->status === 'open' ? 'text-bg-danger' : 'text-bg-success' }} me-1">
                                {{ ucfirst($incident->status) }}
                            </span>
                            {{ $incident->reason }}
                        </span>
                        <span class="small text-muted">{{ $incident->started_at->diffForHumans() }}</span>
                    </div>
                </div>
            @empty
                <div class="p-4 text-center text-muted">No recent incidents reported.</div>
            @endforelse
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
    const ctx = document.getElementById('publicLatencyChart');
    if (ctx && typeof Chart !== 'undefined') {
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: @json($chartLabels),
                datasets: [{
                    label: 'Latency (ms)',
                    data: @json($chartLatencies),
                    borderColor: '#405cf5',
                    backgroundColor: 'rgba(64, 92, 245, 0.08)',
                    tension: 0.25,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true } }
            }
        });
    }
</script>
</body>
</html>
