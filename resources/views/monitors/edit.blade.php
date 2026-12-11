@extends('layouts.app')
@section('title', 'Edit ' . $monitor->name)

@section('content')
    <div class="mb-4">
        <a href="{{ route('monitors.show', $monitor) }}" class="small text-decoration-none text-muted">
            <i class="bi bi-arrow-left"></i> Back to monitor details
        </a>
        <div class="small-kicker mt-3">Configuration</div>
        <h1 class="h2 fw-bold">Edit monitor</h1>
        <p class="text-muted">Update check frequency, timeout, expected HTTP status, or failure threshold.</p>
    </div>

    <div class="card p-4 p-lg-5" style="max-width: 820px">
        <form method="POST" action="{{ route('monitors.update', $monitor) }}">
            @csrf
            @method('PUT')
            @include('monitors._form', ['monitor' => $monitor])
            <div class="d-flex justify-content-end gap-2 mt-4">
                <a href="{{ route('monitors.show', $monitor) }}" class="btn btn-light">Cancel</a>
                <button class="btn btn-primary px-4">Save changes</button>
            </div>
        </form>
    </div>
@endsection
