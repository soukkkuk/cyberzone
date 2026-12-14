{{--
    Biểu đồ vòng (donut) SVG. items: [['label' => ..., 'value' => số, 'color' => '#màu'], ...]
    center / sub: chữ ở giữa vòng.
--}}
@props(['items' => [], 'center' => null, 'sub' => null, 'format' => null])
@php
    $items = collect($items)->filter(fn ($i) => $i['value'] > 0)->values();
    $total = max(1, $items->sum('value'));
    $r = 52; $c = 2 * M_PI * $r; $offset = 0;
    $fmt = $format ?? fn ($v) => number_format($v);
@endphp
<div {{ $attributes->merge(['class' => 'donut-wrap']) }}>
    <svg viewBox="0 0 140 140" class="donut-svg" role="img">
        <circle cx="70" cy="70" r="{{ $r }}" class="donut-track"/>
        @foreach ($items as $it)
            @php $len = $c * $it['value'] / $total; @endphp
            <circle cx="70" cy="70" r="{{ $r }}" fill="none" stroke="{{ $it['color'] }}" stroke-width="14" stroke-linecap="butt"
                    stroke-dasharray="{{ round(max(0, $len - 1.5), 2) }} {{ round($c, 2) }}" stroke-dashoffset="{{ round(-$offset, 2) }}"
                    transform="rotate(-90 70 70)"><title>{{ $it['label'] }}: {{ $fmt($it['value']) }}</title></circle>
            @php $offset += $len; @endphp
        @endforeach
        @if ($center !== null)<text x="70" y="{{ $sub ? 70 : 75 }}" text-anchor="middle" class="donut-center">{{ $center }}</text>@endif
        @if ($sub)<text x="70" y="88" text-anchor="middle" class="donut-sub">{{ $sub }}</text>@endif
    </svg>
    <ul class="donut-legend">
        @forelse ($items as $it)
            <li><i style="background: {{ $it['color'] }}"></i><span class="flex-grow-1">{{ $it['label'] }}</span>
                <span class="fw-semibold">{{ $fmt($it['value']) }}</span><span class="text-muted ms-2">{{ round($it['value'] * 100 / $total) }}%</span></li>
        @empty
            <li class="text-muted">No data in this period.</li>
        @endforelse
    </ul>
</div>
