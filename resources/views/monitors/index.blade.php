@extends('layouts.app')
@section('title', 'Monitors')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
        <div>
            <div class="small-kicker mb-1">Endpoints</div>
            <h1 class="h2 fw-bold mb-1">Monitors</h1>
            <p class="text-muted mb-0">Manage your websites, APIs, check intervals, and pause/resume controls.</p>
        </div>
        <a href="{{ route('monitors.create') }}" class="btn btn-primary px-3">
            <i class="bi bi-plus-lg me-1"></i> Add monitor
        </a>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="card p-3">
                <div class="text-muted small">Total</div>
                <div class="stat">{{ $stats['total'] }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card p-3">
                <div class="text-muted small">Operational</div>
                <div class="stat text-success">{{ $stats['up'] }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card p-3">
                <div class="text-muted small">Down</div>
                <div class="stat text-danger">{{ $stats['down'] }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card p-3">
                <div class="text-muted small">Paused</div>
                <div class="stat text-secondary">{{ $stats['paused'] }}</div>
            </div>
        </div>
    </div>

    <div class="card p-3 mb-4">
        <form method="GET" action="{{ route('monitors.index') }}" class="row g-2 align-items-center">
            <div class="col-md-6">
                <input type="search" name="search" value="{{ $search }}" class="form-control" placeholder="Search by monitor name or URL...">
            </div>
            <div class="col-md-4">
                <select name="status" class="form-select">
                    <option value="">All statuses</option>
                    <option value="up" @selected($status === 'up')>Operational (UP)</option>
                    <option value="down" @selected($status === 'down')>Down</option>
                    <option value="pending" @selected($status === 'pending')>Pending</option>
                    <option value="paused" @selected($status === 'paused')>Paused</option>
                </select>
            </div>
            <div class="col-md-2 d-grid">
                <button class="btn btn-outline-primary">Filter</button>
            </div>
        </form>
    </div>

    <div class="card overflow-hidden">
        <div class="p-3 p-lg-4 border-bottom d-flex justify-content-between align-items-center">
            <h2 class="h5 fw-bold mb-0">All monitors</h2>
            <span class="badge text-bg-light">{{ $monitors->total() }} total</span>
        </div>

        @if ($monitors->count())
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr class="small text-muted">
                            <th>MONITOR</th>
                            <th>STATUS</th>
                            <th>HISTORY</th>
                            <th>INTERVAL</th>
                            <th>RESPONSE</th>
                            <th class="text-end">ACTIONS</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($monitors as $monitor)
                            <tr>
                                <td>
                                    <a class="fw-semibold text-decoration-none text-dark" href="{{ route('monitors.show', $monitor) }}">
                                        {{ $monitor->name }}
                                    </a>
                                    @if ($monitor->is_public && $monitor->public_slug)
                                        <a href="{{ route('status.public', $monitor->public_slug) }}" target="_blank" class="badge bg-info-subtle text-info-emphasis border border-info-subtle text-decoration-none ms-1">
                                            Public
                                        </a>
                                    @endif
                                    <div class="small text-muted text-truncate" style="max-width:260px">{{ $monitor->url }}</div>
                                </td>
                                <td>
                                    @if (! $monitor->is_active)
                                        <span class="badge text-bg-secondary">Paused</span>
                                    @elseif ($monitor->current_status?->value === 'up')
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">
                                            <i class="status-dot dot-up"></i>Operational
                                        </span>
                                    @elseif ($monitor->current_status?->value === 'down')
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                            <i class="status-dot dot-down"></i>Down
                                        </span>
                                    @else
                                        <span class="badge bg-light text-secondary border">
                                            <i class="status-dot dot-pending"></i>Pending
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    <div class="uptime-bars">
                                        @forelse ($monitor->checks->reverse() as $bar)
                                            <span class="uptime-bar {{ $bar->result === 'up' ? 'uptime-bar-up' : 'uptime-bar-down' }}"
                                                  title="{{ strtoupper($bar->result) }} · {{ $bar->response_time_ms }} ms"></span>
                                        @empty
                                            <span class="small text-muted">—</span>
                                        @endforelse
                                    </div>
                                </td>
                                <td class="small">
                                    {{ $monitor->interval_seconds >= 60 ? ($monitor->interval_seconds / 60) . ' min' : $monitor->interval_seconds . ' sec' }}
                                </td>
                                <td class="small">
                                    {{ $monitor->latestCheck?->response_time_ms ? $monitor->latestCheck->response_time_ms . ' ms' : '—' }}
                                    <div class="text-muted" style="font-size:.75rem">{{ $monitor->last_checked_at?->diffForHumans() ?? 'Not yet' }}</div>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <form method="POST" action="{{ route('monitors.check', $monitor) }}" class="js-check-now-form">
                                            @csrf
                                            <button class="btn btn-sm btn-outline-primary js-check-now-btn" {{ ! $monitor->is_active ? 'disabled' : '' }}>
                                                <i class="bi bi-arrow-clockwise me-1"></i>Check
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('monitors.toggle', $monitor) }}">
                                            @csrf
                                            <button class="btn btn-sm btn-outline-secondary">
                                                {{ $monitor->is_active ? 'Pause' : 'Resume' }}
                                            </button>
                                        </form>
                                        <a href="{{ route('monitors.show', $monitor) }}" class="btn btn-sm btn-light">
                                            Details <i class="bi bi-arrow-right"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3">{{ $monitors->links() }}</div>
        @else
            <div class="text-center py-5 px-3">
                <div class="display-6 text-primary mb-3"><i class="bi bi-radar"></i></div>
                <h3 class="h5 fw-bold">No matching monitors</h3>
                <p class="text-muted">Create a monitor or adjust your search filters.</p>
                <a href="{{ route('monitors.create') }}" class="btn btn-primary">Add monitor</a>
            </div>
        @endif
    </div>
@endsection
