<a href="{{ route('admin.orders.index') }}" class="btn btn-dark-outline btn-sm">
    <i class="bi bi-arrow-left me-1"></i> Volver
</a>
@if ($order->status === \App\Models\Order::STATUS_VERIFICADO)
    <form method="POST" action="{{ route('admin.orders.complete', $order) }}" class="d-inline">
        @csrf
        <button type="submit" class="btn btn-success btn-sm">
            <i class="bi bi-check2-circle me-1"></i> Marcar como COMPLETADO
        </button>
    </form>
@endif
@if (! $order->isPaid() && ! $order->isCancelled())
    <form method="POST" action="{{ route('admin.orders.retry', $order) }}" class="d-inline">
        @csrf
        <button type="submit" class="btn btn-binance btn-sm">
            <i class="bi bi-shield-check me-1"></i> Reintentar verificación contra MySQL/Binance
        </button>
    </form>
@endif
