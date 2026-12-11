@extends('layouts.app')
@section('title', 'Create account')

@section('content')
    <div class="card p-4 p-md-5 shadow-sm border-0">
        <div class="mb-4">
            <x-brand-logo :size="40" />
        </div>
        <div class="small-kicker mb-2">Get started</div>
        <h1 class="h3 fw-bold mb-1">Create your account</h1>
        <p class="text-muted mb-4">Start monitoring your websites, APIs &amp; SSL certificates in seconds.</p>

        <form method="POST" action="{{ route('register.store') }}">
            @csrf
            <div class="mb-3">
                <label class="form-label fw-semibold" for="name">Full name</label>
                <input id="name" class="form-control" name="name" value="{{ old('name') }}" placeholder="Enter your full name" required autofocus>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold" for="email">Email address</label>
                <input id="email" class="form-control" type="email" name="email" value="{{ old('email') }}" placeholder="you@company.com" required>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold" for="password">Password</label>
                <input id="password" class="form-control" type="password" name="password" placeholder="Minimum 8 characters" required minlength="8">
            </div>
            <div class="mb-4">
                <label class="form-label fw-semibold" for="password_confirmation">Confirm password</label>
                <input id="password_confirmation" class="form-control" type="password" name="password_confirmation" placeholder="Repeat password" required>
            </div>
            <button class="btn btn-primary w-100 py-2 fw-semibold">Create account</button>
        </form>

        <p class="text-center text-muted small mt-4 mb-0">
            Already registered? <a href="{{ route('login') }}" class="text-decoration-none fw-semibold">Sign in</a>
        </p>
    </div>
@endsection
