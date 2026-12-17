@props([
    'label',
    'value',
    'sub' => null,
    'icon' => 'bi-activity',
    'tone' => 'yellow',
    'valueId' => null,
    'subId' => null,
])

@php
    $toneClasses = match ($tone) {
        'green' => 'background: rgba(14,203,129,0.14); color: #0ecb81;',
        'red' => 'background: rgba(246,70,93,0.14); color: #f6465d;',
        'blue' => 'background: rgba(59,130,246,0.14); color: #60a5fa;',
        'amber' => 'background: rgba(245,158,11,0.14); color: #fbbf24;',
        default => 'background: rgba(252,213,53,0.14); color: #fcd535;',
    };
@endphp

<div class="kpi-card">
    <div class="kpi-label">
        <span>{{ $label }}</span>
        <span class="kpi-icon" style="{{ $toneClasses }}"><i class="bi {{ $icon }}"></i></span>
    </div>
    <div @if($valueId) id="{{ $valueId }}" @endif class="kpi-value font-mono-num">{{ $value }}</div>
    @if ($sub)
        <div @if($subId) id="{{ $subId }}" @endif class="kpi-sub">{{ $sub }}</div>
    @endif
</div>
