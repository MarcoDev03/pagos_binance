@extends('layouts.admin')

@section('title', 'Pedido ' . $order->order_number)
@section('page-title', 'Detalle de Pedido ' . $order->order_number)
@section('page-subtitle', 'Verificación respaldada por la respuesta oficial de Binance Pay')

@section('page-actions')
    <a href="{{ route('admin.orders.index') }}" class="btn btn-dark-outline btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Volver
    </a>
    @if (! $order->isPaid())
        <form method="POST" action="{{ route('admin.orders.retry', $order) }}" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-binance btn-sm">
                <i class="bi bi-shield-check me-1"></i> Reintentar verificación contra MySQL/Binance
            </button>
        </form>
    @endif
@endsection

@section('content')
    <div class="row g-4">
        <div class="col-12 col-lg-6">
            <div class="bn-card mb-4">
                <div class="bn-card-header">
                    <h2 class="bn-card-title">Información del pedido</h2>
                    <x-admin.status-badge :status="$order->status" />
                </div>
                <div class="bn-card-body small">
                    <dl class="row g-2 mb-0">
                        <dt class="col-5 text-secondary">Nº Pedido</dt><dd class="col-7 font-mono-num text-white">{{ $order->order_number }}</dd>
                        <dt class="col-5 text-secondary">Cliente</dt><dd class="col-7">{{ $order->user?->name }} ({{ $order->user?->email }})</dd>
                        <dt class="col-5 text-secondary">Total USDT</dt><dd class="col-7 font-mono-num text-warning fw-bold">{{ rtrim(rtrim((string) $order->total_usdt, '0'), '.') }} USDT</dd>
                        <dt class="col-5 text-secondary">Código enviado</dt><dd class="col-7 font-mono-num">{{ $order->submitted_transaction_code ?? '—' }}</dd>
                        <dt class="col-5 text-secondary">Fecha compra</dt><dd class="col-7 font-mono-num">{{ $order->created_at?->format('Y-m-d H:i:s') }}</dd>
                        <dt class="col-5 text-secondary">Fecha pago</dt><dd class="col-7 font-mono-num">{{ $order->paid_at?->format('Y-m-d H:i:s') ?? '—' }}</dd>
                        <dt class="col-5 text-secondary">Fecha verificación</dt><dd class="col-7 font-mono-num">{{ $order->verified_at?->format('Y-m-d H:i:s') ?? '—' }}</dd>
                        <dt class="col-5 text-secondary">Notas</dt><dd class="col-7">{{ $order->verification_notes ?? '—' }}</dd>
                    </dl>
                </div>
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
            <div class="bn-card mb-4">
                <div class="bn-card-header">
                    <h2 class="bn-card-title">Transacción oficial de Binance asociada</h2>
                </div>
                <div class="bn-card-body small">
                    @if ($order->payTransaction)
                        @php $tx = $order->payTransaction; $po = $tx->payOrder; @endphp
                        <dl class="row g-2 mb-3">
                            <dt class="col-5 text-secondary">transactionId</dt><dd class="col-7 font-mono-num text-white">{{ $po?->transaction_id_external ?? $tx->external_id }}</dd>
                            <dt class="col-5 text-secondary">Order ID</dt><dd class="col-7 font-mono-num">{{ $po?->merchant_trade_no ?? $tx->order_number ?? '—' }}</dd>
                            <dt class="col-5 text-secondary">Remitente</dt><dd class="col-7">{{ $po?->payerNameDisplay() }} ({{ $po?->payerIdDisplay() }})</dd>
                            <dt class="col-5 text-secondary">Destinatario</dt><dd class="col-7">{{ $po?->receiverIdDisplay() }}</dd>
                            <dt class="col-5 text-secondary">Importe recibido</dt><dd class="col-7 font-mono-num text-success">+{{ number_format((float) $tx->amount, 8) }} {{ $po?->currency ?? $tx->asset?->symbol }}</dd>
                            <dt class="col-5 text-secondary">Fecha Binance</dt><dd class="col-7 font-mono-num">{{ $tx->transaction_date?->format('Y-m-d H:i:s') }}</dd>
                        </dl>
                        <a href="{{ route('admin.transactions.show', $tx) }}" class="btn btn-dark-outline btn-sm">
                            <i class="bi bi-box-arrow-up-right me-1"></i> Ver transacción completa y JSON
                        </a>
                    @else
                        <p class="text-secondary mb-0">Este pedido aún no tiene una transacción verificada asociada.</p>
                    @endif
                </div>
            </div>

            <div class="bn-card mb-4">
                <div class="bn-card-header">
                    <h2 class="bn-card-title">Historial de solicitudes de verificación</h2>
                </div>
                <div class="bn-card-body">
                    @forelse ($order->verificationRequests as $vr)
                        <div class="p-3 rounded border border-secondary mb-2" style="background: #12161c;">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="font-mono-num small text-white">{{ $vr->submitted_code }}</span>
                                <x-admin.status-badge :status="$vr->status" />
                            </div>
                            <div class="small text-secondary">
                                Solicitado: <span class="font-mono-num">{{ $vr->created_at?->format('Y-m-d H:i:s') }}</span>
                                @if ($vr->checked_at)
                                    · Revisado: <span class="font-mono-num">{{ $vr->checked_at->format('Y-m-d H:i:s') }}</span>
                                @endif
                            </div>
                            @if ($vr->failure_reason)
                                <div class="small text-warning mt-1">{{ $vr->failure_reason }}</div>
                            @endif
                        </div>
                    @empty
                        <p class="small text-secondary mb-0">Sin solicitudes de verificación registradas.</p>
                    @endforelse
                </div>
            </div>

            @if (! $order->isPaid())
                <div class="bn-card">
                    <div class="bn-card-header">
                        <h2 class="bn-card-title text-danger">Rechazar manualmente pedido</h2>
                    </div>
                    <div class="bn-card-body">
                        <form method="POST" action="{{ route('admin.orders.reject', $order) }}">
                            @csrf
                            <div class="mb-2">
                                <label class="form-label">Motivo de rechazo</label>
                                <input type="text" name="reason" class="form-control form-control-sm" placeholder="Ej. Código inexistente o monto inválido" required>
                            </div>
                            <button type="submit" class="btn btn-outline-danger btn-sm">Marcar como RECHAZADO</button>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
