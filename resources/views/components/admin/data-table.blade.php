@props(['title' => null, 'topScroll' => false, 'tbodyId' => null, 'footerId' => null])

<div class="bn-card">
    @if ($title || isset($actions))
        <div class="bn-card-header">
            <h2 class="bn-card-title">{{ $title }}</h2>
            <div class="d-flex gap-2">{{ $actions ?? '' }}</div>
        </div>
    @endif

    @if ($topScroll)
        <div class="bn-top-scrollbar d-none" data-bn-top-scroll aria-label="Desplazamiento horizontal superior de la tabla">
            <div class="bn-top-scrollbar-inner"></div>
        </div>
    @endif

    <div class="table-responsive {{ $topScroll ? 'bn-scroll-top-only' : '' }}" @if($topScroll) data-bn-scroll-body @endif>
        <table class="table table-binance">
            <thead>
                {{ $head }}
            </thead>
            <tbody @if($tbodyId) id="{{ $tbodyId }}" @endif>
                {{ $slot }}
            </tbody>
        </table>
    </div>

    @if (isset($footer))
        <div @if($footerId) id="{{ $footerId }}" @endif class="px-3 py-3 border-top border-secondary">
            {{ $footer }}
        </div>
    @endif
</div>

@if ($topScroll)
    @once
        @push('scripts')
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    document.querySelectorAll('[data-bn-top-scroll]').forEach((topBar) => {
                        const card = topBar.closest('.bn-card');
                        const bodyWrap = card?.querySelector('[data-bn-scroll-body]');
                        const inner = topBar.querySelector('.bn-top-scrollbar-inner');
                        const table = bodyWrap?.querySelector('table');
                        if (!bodyWrap || !inner || !table) return;

                        let syncingTop = false;
                        let syncingBody = false;

                        const updateDimensions = () => {
                            const scrollW = table.scrollWidth;
                            const clientW = bodyWrap.clientWidth;
                            inner.style.width = scrollW + 'px';
                            topBar.classList.toggle('d-none', scrollW <= clientW + 1);
                            if (topBar.scrollLeft !== bodyWrap.scrollLeft) {
                                topBar.scrollLeft = bodyWrap.scrollLeft;
                            }
                        };

                        topBar.addEventListener('scroll', () => {
                            if (syncingBody) return;
                            syncingTop = true;
                            bodyWrap.scrollLeft = topBar.scrollLeft;
                            requestAnimationFrame(() => { syncingTop = false; });
                        });

                        bodyWrap.addEventListener('scroll', () => {
                            if (syncingTop) return;
                            syncingBody = true;
                            topBar.scrollLeft = bodyWrap.scrollLeft;
                            requestAnimationFrame(() => { syncingBody = false; });
                        });

                        updateDimensions();
                        window.addEventListener('resize', updateDimensions);
                        if (typeof ResizeObserver !== 'undefined') {
                            new ResizeObserver(updateDimensions).observe(table);
                            new ResizeObserver(updateDimensions).observe(bodyWrap);
                        }
                    });
                });
            </script>
        @endpush
    @endonce
@endif
