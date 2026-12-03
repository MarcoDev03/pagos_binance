@props(['title', 'subtitle' => null, 'canvasId', 'height' => '260'])

<div class="bn-card h-100">
    <div class="bn-card-header">
        <div>
            <h3 class="bn-card-title">{{ $title }}</h3>
            @if ($subtitle)
                <div class="small text-secondary">{{ $subtitle }}</div>
            @endif
        </div>
        {{ $actions ?? '' }}
    </div>
    <div class="bn-card-body">
        <div style="position: relative; height: {{ $height }}px;">
            <canvas id="{{ $canvasId }}"></canvas>
        </div>
    </div>
</div>
