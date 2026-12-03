@props(['paginator'])

@if ($paginator && $paginator->hasPages())
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="small text-secondary">
            Mostrando {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} de {{ $paginator->total() }} registros
        </div>
        <div>
            {{ $paginator->links() }}
        </div>
    </div>
@endif
