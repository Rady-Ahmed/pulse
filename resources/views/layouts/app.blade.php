<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'PulseCheck') · PulseCheck</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --pc-ink: #0f172a;
            --pc-muted: #64748b;
            --pc-bg: #f3f6fb;
            --pc-blue: #4f46e5;
            --pc-blue-hover: #4338ca;
            --pc-border: #e2e8f0;
            --pc-sidebar-bg: #0f172a;
            --pc-sidebar-w: 264px;
        }
        body {
            background: var(--pc-bg);
            color: var(--pc-ink);
            font-family: 'Inter', ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        .app-shell {
            min-height: 100vh;
            display: flex;
        }
        .pc-sidebar {
            width: var(--pc-sidebar-w);
            background: linear-gradient(180deg, #0f172a 0%, #111c33 100%);
            color: #cbd5e1;
            display: flex;
            flex-direction: column;
            flex-shrink: 0;
            border-right: 1px solid rgba(255, 255, 255, 0.06);
        }
        .pc-sidebar-sticky {
            position: sticky;
            top: 0;
            height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .pc-nav-link {
            display: flex;
            align-items: center;
            gap: .75rem;
            padding: .7rem .95rem;
            border-radius: 11px;
            color: #94a3b8;
            font-weight: 500;
            font-size: .93rem;
            text-decoration: none;
            transition: all .16s ease;
        }
        .pc-nav-link:hover {
            background: rgba(255, 255, 255, 0.07);
            color: #f8fafc;
        }
        .pc-nav-link.active {
            background: linear-gradient(90deg, rgba(79, 70, 229, 0.92), rgba(59, 130, 246, 0.85));
            color: #ffffff;
            font-weight: 600;
            box-shadow: 0 6px 18px rgba(79, 70, 229, 0.3);
        }
        .pc-main {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
        }
        .pc-topbar {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid var(--pc-border);
            padding: .85rem 1.75rem;
        }
        .card {
            border: 1px solid var(--pc-border);
            border-radius: 16px;
            background: #ffffff;
            box-shadow: 0 4px 18px rgba(15, 23, 42, 0.035);
            transition: transform .15s ease, box-shadow .15s ease;
        }
        .kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.06);
        }
        .kpi-icon {
            width: 38px;
            height: 38px;
            border-radius: 11px;
            display: inline-grid;
            place-items: center;
            font-size: 1.05rem;
        }
        .btn-primary {
            background: linear-gradient(135deg, #4f46e5, #3b82f6);
            border: none;
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.22);
        }
        .btn-primary:hover {
            background: linear-gradient(135deg, #4338ca, #2563eb);
            box-shadow: 0 6px 16px rgba(79, 70, 229, 0.28);
        }
        .text-muted {
            color: var(--pc-muted) !important;
        }
        .stat {
            font-size: 1.75rem;
            font-weight: 800;
            letter-spacing: -.03em;
            line-height: 1.15;
            font-variant-numeric: tabular-nums;
        }
        .status-dot {
            width: 8px;
            height: 8px;
            display: inline-block;
            border-radius: 50%;
            margin-right: 6px;
        }
        .dot-up {
            background: #16a34a;
            box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.18);
        }
        .dot-down {
            background: #dc2626;
            box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.18);
        }
        .dot-pending { background: #94a3b8; }
        .live-pulse {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #22c55e;
            display: inline-block;
            animation: pcPulse 2s infinite;
        }
        @keyframes pcPulse {
            0% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0.55); }
            70% { box-shadow: 0 0 0 7px rgba(34, 197, 94, 0); }
            100% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0); }
        }
        .uptime-bars {
            display: inline-flex;
            align-items: center;
            gap: 3px;
        }
        .uptime-bar {
            display: inline-block;
            width: 6px;
            height: 20px;
            border-radius: 3px;
            background: #cbd5e1;
        }
        .uptime-bar-up { background: #16a34a; }
        .uptime-bar-down { background: #dc2626; }
        .table > :not(caption) > * > * {
            padding: .9rem .9rem;
            border-bottom-color: var(--pc-border);
        }
        .form-control, .form-select {
            border-color: #cbd5e1;
            border-radius: 10px;
            padding: .65rem .85rem;
        }
        .form-control:focus, .form-select:focus {
            border-color: #6366f1;
            box-shadow: 0 0 0 .2rem rgba(79, 70, 229, 0.14);
        }
        .small-kicker {
            font-size: .74rem;
            letter-spacing: .08em;
            text-transform: uppercase;
            font-weight: 700;
            color: var(--pc-blue);
        }
        .auth-wrap {
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 1.5rem;
            background: radial-gradient(circle at top right, rgba(79, 70, 229, 0.12), transparent 40%),
                        radial-gradient(circle at bottom left, rgba(6, 182, 212, 0.1), transparent 40%),
                        #f3f6fb;
        }
        .avatar-badge {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            background: rgba(99, 102, 241, 0.22);
            color: #e0e7ff;
            display: inline-grid;
            place-items: center;
            font-weight: 700;
            font-size: .85rem;
            flex-shrink: 0;
        }
    </style>
    @stack('head')
</head>
<body>
@auth
    <div class="app-shell">
        <aside class="pc-sidebar d-none d-lg-block">
            <div class="pc-sidebar-sticky p-3">
                <a href="{{ route('dashboard') }}" class="text-decoration-none px-2 py-2 mb-3 d-block">
                    <x-brand-logo :dark="true" :size="36" />
                </a>

                <div class="small text-uppercase fw-semibold px-2 mb-2" style="font-size:.68rem;letter-spacing:.1em;color:#64748b">
                    Workspace
                </div>

                <nav class="d-flex flex-column gap-1">
                    <a href="{{ route('dashboard') }}" class="pc-nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                        <i class="bi bi-grid-1x2-fill"></i>
                        <span>Dashboard</span>
                    </a>
                    <a href="{{ route('monitors.index') }}" class="pc-nav-link {{ request()->routeIs('monitors.index', 'monitors.show', 'monitors.edit') ? 'active' : '' }}">
                        <i class="bi bi-hdd-network-fill"></i>
                        <span>Monitors</span>
                    </a>
                    <a href="{{ route('monitors.create') }}" class="pc-nav-link {{ request()->routeIs('monitors.create') ? 'active' : '' }}">
                        <i class="bi bi-plus-circle-fill"></i>
                        <span>Add Monitor</span>
                    </a>
                    <a href="{{ route('alert-settings.index') }}" class="pc-nav-link {{ request()->routeIs('alert-settings.*') ? 'active' : '' }}">
                        <i class="bi bi-bell-fill"></i>
                        <span>Alert Settings</span>
                    </a>
                </nav>

                <div class="mt-auto pt-3 border-top border-secondary-subtle">
                    <div class="d-flex align-items-center gap-2 px-2 mb-3">
                        <span class="avatar-badge">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
                        <div class="min-w-0">
                            <div class="fw-semibold small text-white text-truncate">{{ auth()->user()->name }}</div>
                            <div class="text-truncate" style="font-size:.75rem;color:#94a3b8">{{ auth()->user()->email }}</div>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="btn btn-sm btn-outline-light w-100 opacity-75">
                            <i class="bi bi-box-arrow-right me-1"></i> Sign out
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        <div class="offcanvas offcanvas-start text-bg-dark" tabindex="-1" id="mobileSidebar" style="background:#0f172a">
            <div class="offcanvas-header border-bottom border-secondary-subtle">
                <a href="{{ route('dashboard') }}" class="text-decoration-none">
                    <x-brand-logo :dark="true" :size="34" />
                </a>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
            </div>
            <div class="offcanvas-body d-flex flex-column">
                <nav class="d-flex flex-column gap-1">
                    <a href="{{ route('dashboard') }}" class="pc-nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                        <i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span>
                    </a>
                    <a href="{{ route('monitors.index') }}" class="pc-nav-link {{ request()->routeIs('monitors.index', 'monitors.show', 'monitors.edit') ? 'active' : '' }}">
                        <i class="bi bi-hdd-network-fill"></i><span>Monitors</span>
                    </a>
                    <a href="{{ route('monitors.create') }}" class="pc-nav-link {{ request()->routeIs('monitors.create') ? 'active' : '' }}">
                        <i class="bi bi-plus-circle-fill"></i><span>Add Monitor</span>
                    </a>
                    <a href="{{ route('alert-settings.index') }}" class="pc-nav-link {{ request()->routeIs('alert-settings.*') ? 'active' : '' }}">
                        <i class="bi bi-bell-fill"></i><span>Alert Settings</span>
                    </a>
                </nav>
                <div class="mt-auto pt-3 border-top border-secondary-subtle">
                    <div class="fw-semibold small text-white">{{ auth()->user()->name }}</div>
                    <div class="small mb-2" style="color:#94a3b8">{{ auth()->user()->email }}</div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="btn btn-sm btn-outline-light w-100">Sign out</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="pc-main">
            <header class="pc-topbar d-flex align-items-center justify-content-between gap-3 sticky-top">
                <div class="d-flex align-items-center gap-3">
                    <button class="btn btn-light btn-sm d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                    <span class="fw-semibold text-muted small d-none d-sm-inline">@yield('title', 'Dashboard')</span>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <span class="badge bg-success-subtle text-success border border-success-subtle d-none d-md-inline-flex align-items-center gap-2 py-2 px-3 rounded-pill">
                        <span class="live-pulse"></span>
                        <span>Monitoring Engine Active</span>
                    </span>
                    <a href="{{ route('monitors.create') }}" class="btn btn-primary btn-sm px-3 py-2 rounded-3 fw-semibold">
                        <i class="bi bi-plus-lg me-1"></i> Add Monitor
                    </a>
                </div>
            </header>

            <main class="container-fluid px-3 px-lg-4 py-4">
                @if (session('status'))
                    <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm" role="alert">
                        <i class="bi bi-check-circle-fill me-2"></i>{{ session('status') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                @endif

                @if ($errors->any())
                    <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm" role="alert">
                        <strong><i class="bi bi-exclamation-triangle-fill me-1"></i> Please check the form.</strong>
                        <ul class="mb-0 mt-1">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>
@else
    <main class="auth-wrap">
        <div style="width:min(100%, 470px)">
            @if (session('status'))
                <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm" role="alert">
                    {{ session('status') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger border-0 shadow-sm">
                    <strong>Please check the form.</strong>
                    <ul class="mb-0 mt-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @yield('content')
        </div>
    </main>
@endauth

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.addEventListener('submit', function (event) {
        const form = event.target;
        if (!form.classList.contains('js-check-now-form')) {
            return;
        }
        const btn = form.querySelector('.js-check-now-btn');
        if (!btn || btn.disabled) {
            return;
        }
        btn.disabled = true;
        btn.dataset.originalHtml = btn.innerHTML;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Checking...';
    });
</script>
@stack('scripts')
</body>
</html>
