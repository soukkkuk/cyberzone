{{-- Vòng phần trăm (gauge). percent: 0-100 (có thể âm: vẽ màu đỏ); value: chữ giữa vòng; label: tên bên dưới. --}}
@props(['percent' => 0, 'value' => null, 'label' => '', 'from' => '#3b82f6', 'to' => '#06b6d4'])
@php
    $p = max(0, min(100, abs((float) $percent)));
    $neg = $percent < 0;
    $r = 44; $c = 2 * M_PI * $r;
    $uid = 'rg'.substr(md5(uniqid('', true)), 0, 8);
@endphp
<div {{ $attributes->merge(['class' => 'ring-wrap']) }}>
    <svg viewBox="0 0 110 110" class="ring-svg" role="img">
        <defs><linearGradient id="{{ $uid }}" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" stop-color="{{ $neg ? '#f43f5e' : $from }}"/><stop offset="1" stop-color="{{ $neg ? '#fb7185' : $to }}"/>
        </linearGradient></defs>
        <circle cx="55" cy="55" r="{{ $r }}" class="ring-track"/>
        <circle cx="55" cy="55" r="{{ $r }}" fill="none" stroke="url(#{{ $uid }})" stroke-width="9" stroke-linecap="round"
                stroke-dasharray="{{ round($c * $p / 100, 2) }} {{ round($c, 2) }}" transform="rotate(-90 55 55)"/>
        <text x="55" y="60" text-anchor="middle" class="ring-value">{{ $value ?? round($percent, 1).'%' }}</text>
    </svg>
    <div class="ring-label">{{ $label }}</div>
    @if (trim($slot) !== '')<div class="ring-sub">{{ $slot }}</div>@endif
</div>
