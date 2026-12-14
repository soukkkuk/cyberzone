{{--
    Biểu đồ cột SVG (không cần thư viện, chạy offline).
    labels: nhãn trục X; series: [['name' => ..., 'values' => [...], 'from' => '#màu', 'to' => '#màu'], ...]
    stacked: cột chồng; height: chiều cao khung vẽ (đơn vị viewBox, chiều rộng 600).
--}}
@props(['labels' => [], 'series' => [], 'stacked' => false, 'height' => 220])
@php
    $labels = array_values(collect($labels)->all());
    $n = count($labels);
    $W = 600; $H = (int) $height; $L = 46; $B = 24; $T = 10; $R = 6;
    $pw = $W - $L - $R; $ph = $H - $T - $B;
    $vals = fn ($s) => array_map('floatval', array_values(collect($s['values'])->all()));
    if ($stacked) {
        $sums = array_fill(0, $n, 0);
        foreach ($series as $s) { foreach ($vals($s) as $i => $v) { $sums[$i] += max(0, $v); } }
        $max = max([1, ...$sums]); $min = 0;
    } else {
        $all = []; foreach ($series as $s) { $all = [...$all, ...$vals($s)]; }
        $max = max([1, ...$all]); $min = min([0, ...$all]);
    }
    $range = ($max - $min) ?: 1;
    $y = fn ($v) => $T + $ph - ($v - $min) * $ph / $range;
    $short = function ($v) {
        $a = abs($v); $sign = $v < 0 ? '−' : '';
        return $sign.($a >= 1e6 ? round($a / 1e6, 1).'M' : ($a >= 1e3 ? round($a / 1e3).'K' : round($a)));
    };
    $gw = $n ? $pw / $n : $pw;
    // cột không quá to khi chỉ có ít nhóm (vd. 2 tháng)
    $bw = min($stacked ? 48 : 34, $stacked ? $gw * 0.62 : $gw * 0.7 / max(1, count($series)));
    $every = max(1, (int) ceil($n / 12));
    $uid = 'cb'.substr(md5(uniqid('', true)), 0, 8);
@endphp
<div {{ $attributes->merge(['class' => 'chart-wrap']) }}>
    <svg viewBox="0 0 {{ $W }} {{ $H }}" class="w-100 d-block" role="img">
        <defs>
            @foreach ($series as $k => $s)
                <linearGradient id="{{ $uid }}-{{ $k }}" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stop-color="{{ $s['to'] ?? $s['from'] }}"/><stop offset="1" stop-color="{{ $s['from'] }}" stop-opacity=".85"/>
                </linearGradient>
            @endforeach
        </defs>
        {{-- lưới ngang --}}
        @for ($g = 0; $g <= 4; $g++)
            @php $gv = $min + $range * $g / 4; $gy = $y($gv); @endphp
            <line x1="{{ $L }}" x2="{{ $W - $R }}" y1="{{ $gy }}" y2="{{ $gy }}" class="chart-grid"/>
            <text x="{{ $L - 6 }}" y="{{ $gy + 3 }}" text-anchor="end" class="chart-axis">{{ $short($gv) }}</text>
        @endfor
        @if ($min < 0)<line x1="{{ $L }}" x2="{{ $W - $R }}" y1="{{ $y(0) }}" y2="{{ $y(0) }}" class="chart-zero"/>@endif
        {{-- cột --}}
        @for ($i = 0; $i < $n; $i++)
            @php $acc = 0; $gx = $L + $gw * $i + ($gw - ($stacked ? $bw : $bw * count($series))) / 2; @endphp
            @foreach ($series as $k => $s)
                @php
                    $v = $vals($s)[$i] ?? 0;
                    if ($stacked) { $top = $y($acc + max(0, $v)); $bot = $y($acc); $acc += max(0, $v); $x = $gx; }
                    else { $top = $y(max(0, $v)); $bot = $y(min(0, $v)); $x = $gx + $bw * $k; }
                    $h = max(0, $bot - $top);
                @endphp
                @if ($h > 0)
                    <rect x="{{ round($x, 1) }}" y="{{ round($top, 1) }}" width="{{ round(max(1, $bw - 1.5), 1) }}" height="{{ round($h, 1) }}" rx="{{ min(3, $bw / 3) }}"
                          fill="{{ $v < 0 ? '#f43f5e' : 'url(#'.$uid.'-'.$k.')' }}"><title>{{ $labels[$i] }} · {{ $s['name'] }}: {{ number_format($v) }}</title></rect>
                @endif
            @endforeach
            @if ($i % $every === 0)
                <text x="{{ $L + $gw * ($i + 0.5) }}" y="{{ $H - 6 }}" text-anchor="middle" class="chart-axis">{{ $labels[$i] }}</text>
            @endif
        @endfor
    </svg>
    @if (count($series) > 1)
        <div class="chart-legend">
            @foreach ($series as $s)<span><i style="background:linear-gradient(135deg, {{ $s['from'] }}, {{ $s['to'] ?? $s['from'] }})"></i>{{ $s['name'] }}</span>@endforeach
        </div>
    @endif
</div>
