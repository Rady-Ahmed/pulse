@props([
    'dark' => false,
    'size' => 38,
])

<span class="d-inline-flex align-items-center gap-2 text-decoration-none">
    <svg xmlns="http://www.w3.org/2000/svg" width="{{ $size }}" height="{{ $size }}" viewBox="0 0 64 64" fill="none" aria-hidden="true">
        <defs>
            <linearGradient id="pcBrandGrad" x1="6" y1="6" x2="58" y2="58" gradientUnits="userSpaceOnUse">
                <stop offset="0%" stop-color="#4F46E5"/>
                <stop offset="55%" stop-color="#3B82F6"/>
                <stop offset="100%" stop-color="#06B6D4"/>
            </linearGradient>
        </defs>
        <rect x="4" y="4" width="56" height="56" rx="16" fill="url(#pcBrandGrad)"/>
        <rect x="5" y="5" width="54" height="54" rx="15" stroke="white" stroke-opacity="0.2" stroke-width="1.5"/>
        <path d="M12 34H20.5L25.5 20L32.5 44L38.5 27L42.5 34H52" stroke="#FFFFFF" stroke-width="4.4" stroke-linecap="round" stroke-linejoin="round"/>
        <circle cx="50" cy="15" r="5" fill="#22C55E" stroke="{{ $dark ? '#0F172A' : '#FFFFFF' }}" stroke-width="2"/>
    </svg>
    <span class="fw-bold tracking-tight" style="font-size:1.18rem;letter-spacing:-0.03em;color:{{ $dark ? '#F8FAFC' : '#0F172A' }}">
        Pulse<span style="color:{{ $dark ? '#60A5FA' : '#4F46E5' }}">Check</span>
    </span>
</span>
