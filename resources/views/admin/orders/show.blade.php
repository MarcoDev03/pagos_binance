@extends('layouts.admin')

@section('title', 'Pedido ' . $order->order_number)
@section('page-title', 'Detalle de Pedido ' . $order->order_number)
@section('page-subtitle', 'Verificación respaldada por la respuesta oficial de Binance Pay')

@section('page-actions')
    <div id="orderPageActionsContainer" class="d-flex flex-wrap align-items-center gap-2">
        @include('admin.orders.partials.show-actions', ['order' => $order])
    </div>
@endsection

@section('content')
    <div
        data-live-channel="{{ \App\Services\LiveUpdates\AdminLiveStateService::CHANNEL_ORDER_SHOW }}"
        data-live-order-id="{{ $order->id }}"
        data-live-url="{{ route('admin.live-updates.snapshot') }}"
        data-live-version="{{ app(\App\Services\LiveUpdates\AdminLiveStateService::class)->versionForChannel(auth()->user(), \App\Services\LiveUpdates\AdminLiveStateService::CHANNEL_ORDER_SHOW, $order->id) }}"
    >
    <div class="row g-4">
        <div class="col-12 col-lg-6">
            <div id="orderShowInfoSection" class="bn-card mb-4">
                @include('admin.orders.partials.show-info', ['order' => $order])
            </div>

            <div class="bn-card">
                <div class="bn-card-header">
                    <h2 class="bn-card-title">Productos adquiridos</h2>
                </div>
                <div class="table-responsive">
                    <table class="table table-binance">
                        <thead>
                            <tr>
                                <th>Producto</th>
                                <th class="text-center">Cant.</th>
                                <th class="text-end">Precio Unit.</th>
                                <th class="text-end">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($order->items as $item)
                                <tr>
                                    <td class="text-white">{{ $item->product_name }}</td>
                                    <td class="text-center font-mono-num">{{ $item->quantity }}</td>
                                    <td class="text-end font-mono-num">{{ rtrim(rtrim((string) $item->unit_price_usdt, '0'), '.') }} USDT</td>
                                    <td class="text-end font-mono-num text-warning">{{ rtrim(rtrim((string) $item->subtotal_usdt, '0'), '.') }} USDT</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div id="orderShowOfficialTxSection" class="bn-card mb-4">
                @include('admin.orders.partials.show-official-tx', ['order' => $order])
            </div>

            <div id="orderShowHistorySection" class="bn-card mb-4">
                @include('admin.orders.partials.show-history', ['order' => $order])
            </div>

            <div id="orderShowModalsSection">
                @include('admin.orders.partials.show-receipt-modals', ['order' => $order])
            </div>

            @if (! $order->isPaid() && ! $order->isCancelled())
                <div id="adminOrderActionsCard" class="bn-card">
                    <div class="bn-card-header">
                        <h2 class="bn-card-title text-danger">Acciones administrativas sobre el pedido</h2>
                    </div>
                    <div class="bn-card-body">
                        <form method="POST" action="{{ route('admin.orders.reject', $order) }}" class="mb-3">
                            @csrf
                            <div class="mb-2">
                                <label class="form-label">Motivo de rechazo</label>
                                <input type="text" name="reason" class="form-control form-control-sm" placeholder="Ej. Código inexistente o monto inválido" required>
                            </div>
                            <button type="submit" class="btn btn-outline-danger btn-sm">Marcar como RECHAZADO</button>
                        </form>
                        @if ($order->status !== \App\Models\Order::STATUS_CANCELADO)
                            <div class="border-top border-secondary pt-3">
                                <form method="POST" action="{{ route('admin.orders.cancel', $order) }}" onsubmit="return confirm('¿Cancelar este pedido no pagado?');">
                                    @csrf
                                    <input type="hidden" name="reason" value="Cancelado manualmente por el administrador.">
                                    <button type="submit" class="btn btn-dark-outline btn-sm text-secondary">
                                        <i class="bi bi-slash-circle me-1"></i> Cancelar pedido
                                    </button>
                                </form>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>
    </div>
@endsection
