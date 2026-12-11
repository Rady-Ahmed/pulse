@extends('layouts.app')
@section('title', 'Sign in')

@section('content')
    <div class="card p-4 p-md-5 shadow-sm border-0">
        <div class="mb-4">
            <x-brand-logo :size="40" />
        </div>
        <div class="small-kicker mb-2">Welcome back</div>
        <h1 class="h3 fw-bold mb-1">Sign in to your workspace</h1>
        <p class="text-muted mb-4">Real-time website monitoring, SSL alerts &amp; instant notifications.</p>

        <form method="POST" action="{{ route('login.store') }}">
            @csrf
            <div class="mb-3">
                <label class="form-label fw-semibold" for="email">Email address</label>
                <input id="email" class="form-control" type="email" name="email" value="{{ old('email') }}" placeholder="you@company.com" required autofocus>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold" for="password">Password</label>
                <input id="password" class="form-control" type="password" name="password" placeholder="••••••••" required>
            </div>
            <div class="form-check mb-4">
                <input class="form-check-input" type="checkbox" name="remember" value="1" id="remember">
                <label class="form-check-label small" for="remember">Remember me</label>
            </div>
            <button class="btn btn-primary w-100 py-2 fw-semibold">Sign in</button>
        </form>

        <div class="d-flex flex-wrap justify-content-center gap-2 mt-4 pt-3 border-top small text-muted">
            <span><i class="bi bi-check2-circle text-success me-1"></i>1-min checks</span>
            <span>·</span>
            <span><i class="bi bi-shield-lock text-primary me-1"></i>SSL expiry</span>
            <span>·</span>
            <span><i class="bi bi-telegram text-info me-1"></i>Telegram &amp; Email</span>
        </div>

        <p class="text-center text-muted small mt-3 mb-0">
            New to PulseCheck? <a href="{{ route('register') }}" class="text-decoration-none fw-semibold">Create an account</a>
        </p>
    </div>
@endsection
