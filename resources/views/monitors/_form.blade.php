@php
    $monitor ??= null;
@endphp

<div class="row g-3">
    <div class="col-12">
        <label class="form-label fw-semibold" for="name">Monitor name</label>
        <input id="name" name="name" class="form-control" value="{{ old('name', $monitor?->name) }}" placeholder="Production website" required>
    </div>

    <div class="col-12">
        <label class="form-label fw-semibold" for="url">URL</label>
        <input id="url" name="url" type="url" class="form-control" value="{{ old('url', $monitor?->url) }}" placeholder="https://example.com" required>
        <div class="form-text">
            Only public HTTP/HTTPS URLs on standard ports (80/443) are permitted. Localhost, private IPs, and embedded credentials are blocked.
        </div>
    </div>

    <div class="col-md-4">
        <label class="form-label fw-semibold" for="method">HTTP method</label>
        <select id="method" name="method" class="form-select">
            @foreach (['GET', 'HEAD'] as $method)
                <option value="{{ $method }}" @selected(old('method', $monitor?->method ?? 'GET') === $method)>{{ $method }}</option>
            @endforeach
        </select>
    </div>

    <div class="col-md-4">
        <label class="form-label fw-semibold" for="interval_seconds">Check interval</label>
        <select id="interval_seconds" name="interval_seconds" class="form-select">
            @foreach ([60 => 'Every 1 minute', 300 => 'Every 5 minutes', 600 => 'Every 10 minutes', 1800 => 'Every 30 minutes', 3600 => 'Every 60 minutes'] as $seconds => $label)
                <option value="{{ $seconds }}" @selected((int) old('interval_seconds', $monitor?->interval_seconds ?? 300) === $seconds)>{{ $label }}</option>
            @endforeach
        </select>
    </div>

    <div class="col-md-4">
        <label class="form-label fw-semibold" for="timeout_seconds">Timeout</label>
        <select id="timeout_seconds" name="timeout_seconds" class="form-select">
            @foreach ([3, 5, 10, 15, 20, 30] as $seconds)
                <option value="{{ $seconds }}" @selected((int) old('timeout_seconds', $monitor?->timeout_seconds ?? 10) === $seconds)>{{ $seconds }} seconds</option>
            @endforeach
        </select>
    </div>

    <div class="col-md-6">
        <label class="form-label fw-semibold" for="expected_status_code">Expected HTTP status code</label>
        <input id="expected_status_code" name="expected_status_code" type="number" min="100" max="599" class="form-control" value="{{ old('expected_status_code', $monitor?->expected_status_code ?? 200) }}" required>
    </div>

    <div class="col-md-6">
        <label class="form-label fw-semibold" for="failure_threshold">Consecutive failures before DOWN</label>
        <select id="failure_threshold" name="failure_threshold" class="form-select">
            @foreach ([1, 2, 3, 4, 5] as $count)
                <option value="{{ $count }}" @selected((int) old('failure_threshold', $monitor?->failure_threshold ?? 2) === $count)>
                    {{ $count }} {{ $count === 1 ? 'failure' : 'consecutive failures' }}
                </option>
            @endforeach
        </select>
    </div>

    <div class="col-12">
        <label class="form-label fw-semibold" for="expected_keyword">Expected response keyword <span class="text-muted fw-normal">(optional)</span></label>
        <input id="expected_keyword" name="expected_keyword" class="form-control" value="{{ old('expected_keyword', $monitor?->expected_keyword) }}" placeholder="e.g. Example Domain or &quot;status&quot;:&quot;ok&quot;">
        <div class="form-text">If set (with GET), the check fails if this exact text is missing from the response body even when HTTP 200 is returned.</div>
    </div>

    <div class="col-12 border-top pt-3 mt-2">
        <div class="form-check form-switch mb-2">
            <input class="form-check-input" type="checkbox" role="switch" id="is_public" name="is_public" value="1" @checked(old('is_public', $monitor?->is_public ?? false))>
            <label class="form-check-label fw-semibold" for="is_public">Enable Public Status Page</label>
        </div>
        <div class="row g-2 align-items-center">
            <div class="col-md-6">
                <label class="form-label small text-muted mb-1" for="public_slug">Custom public slug (optional)</label>
                <input id="public_slug" name="public_slug" class="form-control form-control-sm" value="{{ old('public_slug', $monitor?->public_slug) }}" placeholder="my-service-status">
            </div>
            <div class="col-md-6">
                <div class="form-text mt-md-4">Shareable URL without login at <code>/status/{slug}</code>. Leave blank to auto-generate.</div>
            </div>
        </div>
    </div>
</div>
