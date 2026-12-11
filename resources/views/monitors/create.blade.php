@extends('layouts.app')
@section('title', 'Add monitor')

@section('content')
    <div class="mb-4">
        <a href="{{ route('monitors.index') }}" class="small text-decoration-none text-muted">
            <i class="bi bi-arrow-left"></i> Back to monitors
        </a>
        <div class="small-kicker mt-3">New endpoint</div>
        <h1 class="h2 fw-bold">Add a monitor</h1>
        <p class="text-muted">Configure how PulseCheck should monitor your website or API endpoint.</p>
    </div>

    <div class="card p-4 p-lg-5" style="max-width: 820px">
        <form method="POST" action="{{ route('monitors.store') }}">
            @csrf
            @include('monitors._form')
            <div class="d-flex justify-content-end gap-2 mt-4">
                <a href="{{ route('monitors.index') }}" class="btn btn-light">Cancel</a>
                <button class="btn btn-primary px-4">Create monitor</button>
            </div>
        </form>
    </div>
@endsection
