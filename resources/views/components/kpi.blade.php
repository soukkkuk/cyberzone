{{-- Thẻ KPI nền gradient. tone: orange | blue | teal | pink | green | red | violet --}}
@props(['label', 'value', 'icon' => 'bar-chart-fill', 'tone' => 'blue', 'sub' => null])
<div {{ $attributes->merge(['class' => 'kpi-grad kpi-'.$tone]) }}>
    <div class="min-w-0">
        <div class="kpi-value">{{ $value }}</div>
        <div class="kpi-label">{{ $label }}</div>
        @if ($sub)<div class="kpi-sub">{{ $sub }}</div>@endif
    </div>
    <i class="bi bi-{{ $icon }} kpi-icon"></i>
</div>
