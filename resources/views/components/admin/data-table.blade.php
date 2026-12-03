@props(['title' => null])

<div class="bn-card">
    @if ($title || isset($actions))
        <div class="bn-card-header">
            <h2 class="bn-card-title">{{ $title }}</h2>
            <div class="d-flex gap-2">{{ $actions ?? '' }}</div>
        </div>
    @endif

    <div class="table-responsive">
        <table class="table table-binance">
            <thead>
                {{ $head }}
            </thead>
            <tbody>
                {{ $slot }}
            </tbody>
        </table>
    </div>

    @if (isset($footer))
        <div class="px-3 py-3 border-top border-secondary">
            {{ $footer }}
        </div>
    @endif
</div>
