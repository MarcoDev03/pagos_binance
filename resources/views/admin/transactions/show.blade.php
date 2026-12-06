@extends('layouts.admin')

@section('title', 'Detalle de Transacción #' . $transaction->id)
@section('page-title', 'Detalle de Transacción #' . $transaction->id)
@section('page-subtitle', 'Información normalizada, detalle específico del módulo y payload JSON auditado')

@section('page-actions')
    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('admin.transactions.index') }}" class="btn btn-dark-outline btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Volver
    </a>
@endsection

@section('content')
    <div class="row g-4">
        <div class="col-12 col-lg-6">
            <div class="bn-card h-100">
                <div class="bn-card-header">
                    <h2 class="bn-card-title">Datos generales</h2>
                    <x-admin.status-badge :status="$transaction->status" />
                </div>
                <div class="bn-card-body">
                    <dl class="row mb-0 small g-2">
                        <dt class="col-5 text-secondary">Conexión</dt>
                        <dd class="col-7 text-white">{{ $transaction->binanceConnection?->name }}</dd>

                        <dt class="col-5 text-secondary">Módulo</dt>
                        <dd class="col-7"><span class="badge badge-soft-yellow text-uppercase">{{ $transaction->module }}</span></dd>

                        <dt class="col-5 text-secondary">ID Externo</dt>
                        <dd class="col-7 font-mono-num text-white">{{ $transaction->external_id }}</dd>

                        <dt class="col-5 text-secondary">Número de orden</dt>
                        <dd class="col-7 font-mono-num text-white">{{ $transaction->order_number ?? '-' }}</dd>

                        <dt class="col-5 text-secondary">Tipo / Dirección</dt>
                        <dd class="col-7">{{ $transaction->transaction_type }} ({{ $transaction->direction }})</dd>

                        <dt class="col-5 text-secondary">Activo</dt>
                        <dd class="col-7 fw-bold text-warning">{{ $transaction->asset?->symbol ?? '-' }}</dd>

                        <dt class="col-5 text-secondary">Importe</dt>
                        <dd class="col-7 font-mono-num text-white">{{ number_format((float) $transaction->amount, 8) }}</dd>

                        <dt class="col-5 text-secondary">Precio / Total</dt>
                        <dd class="col-7 font-mono-num">
                            {{ $transaction->price !== null ? number_format((float) $transaction->price, 8) : '-' }}
                            / {{ $transaction->total !== null ? number_format((float) $transaction->total, 8) : '-' }}
                        </dd>

                        <dt class="col-5 text-secondary">Fiat</dt>
                        <dd class="col-7 font-mono-num">
                            {{ $transaction->fiat_amount !== null ? number_format((float) $transaction->fiat_amount, 2).' '.$transaction->fiat_currency : '-' }}
                        </dd>

                        <dt class="col-5 text-secondary">Comisión</dt>
                        <dd class="col-7 font-mono-num">{{ number_format((float) $transaction->fee, 8) }}</dd>

                        <dt class="col-5 text-secondary">Fecha operación</dt>
                        <dd class="col-7 font-mono-num">{{ $transaction->transaction_date?->format('Y-m-d H:i:s') ?? '-' }}</dd>

                        <dt class="col-5 text-secondary">Fecha completada</dt>
                        <dd class="col-7 font-mono-num">{{ $transaction->completed_at?->format('Y-m-d H:i:s') ?? '-' }}</dd>
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="bn-card h-100">
                <div class="bn-card-header">
                    <h2 class="bn-card-title">Detalle específico del módulo</h2>
                </div>
                <div class="bn-card-body small">
                    @if ($transaction->p2pOrder)
                        @php $d = $transaction->p2pOrder; @endphp
                        <dl class="row g-2 mb-0">
                            <dt class="col-5 text-secondary">Orden P2P</dt><dd class="col-7 font-mono-num">{{ $d->order_number }}</dd>
                            <dt class="col-5 text-secondary">Operación</dt><dd class="col-7">{{ $d->trade_type }}</dd>
                            <dt class="col-5 text-secondary">Cripto / Fiat</dt><dd class="col-7">{{ $d->asset }} / {{ $d->fiat }}</dd>
                            <dt class="col-5 text-secondary">Precio unitario</dt><dd class="col-7 font-mono-num">{{ $d->unit_price }}</dd>
                            <dt class="col-5 text-secondary">Total Fiat</dt><dd class="col-7 font-mono-num">{{ $d->total_price }} {{ $d->fiat }}</dd>
                            <dt class="col-5 text-secondary">Medio de pago</dt><dd class="col-7">{{ $d->payment_method ?? '-' }}</dd>
                            <dt class="col-5 text-secondary">Contraparte</dt><dd class="col-7">{{ $d->counterparty_reference ?? '-' }}</dd>
                            <dt class="col-5 text-secondary">Estado P2P</dt><dd class="col-7">{{ $d->order_status }}</dd>
                        </dl>
                    @elseif ($transaction->payOrder)
                        @php $d = $transaction->payOrder; @endphp
                        <dl class="row g-2 mb-0">
                            <dt class="col-5 text-secondary">Tipo de operación</dt><dd class="col-7"><span class="badge badge-soft-yellow">{{ $d->order_type ?? $transaction->transaction_type }}</span></dd>
                            <dt class="col-5 text-secondary">transactionId</dt><dd class="col-7 font-mono-num">{{ $d->transaction_id_external ?? $transaction->external_id }}</dd>
                            <dt class="col-5 text-secondary">Order ID / Merchant Trade</dt><dd class="col-7 font-mono-num">{{ $d->merchant_trade_no ?? $transaction->order_number ?? '—' }}</dd>
                            <dt class="col-5 text-secondary">Prepay ID</dt><dd class="col-7 font-mono-num">{{ $d->prepay_id ?? '—' }}</dd>
                            <dt class="col-5 text-secondary">Remitente</dt><dd class="col-7 text-white">{{ $d->payerNameDisplay() }}</dd>
                            <dt class="col-5 text-secondary">ID del remitente</dt><dd class="col-7 font-mono-num">{{ $d->payerIdDisplay() }}</dd>
                            <dt class="col-5 text-secondary">Destinatario</dt><dd class="col-7 text-white">{{ $d->receiverNameDisplay() }}</dd>
                            <dt class="col-5 text-secondary">ID del destinatario</dt><dd class="col-7 font-mono-num">{{ $d->receiverIdDisplay() }}</dd>
                            <dt class="col-5 text-secondary">Importe / Moneda</dt><dd class="col-7 font-mono-num">{{ $transaction->direction === 'OUT' ? '-' : '+' }}{{ $d->amount }} {{ $d->currency }}</dd>
                            <dt class="col-5 text-secondary">Comisión</dt><dd class="col-7 font-mono-num">{{ $d->total_payment_fee ?? $transaction->fee }}</dd>
                            <dt class="col-5 text-secondary">Billetera</dt><dd class="col-7">{{ $d->wallet_type ?? '—' }}</dd>
                            <dt class="col-5 text-secondary">Nota / Producto</dt><dd class="col-7">{{ $d->note ?? $d->product_name ?? '—' }}</dd>
                            <dt class="col-5 text-secondary">Estado Pay</dt><dd class="col-7">{{ $d->order_status ?? 'No informado por endpoint' }}</dd>
                            <dt class="col-5 text-secondary">Fecha y hora</dt><dd class="col-7 font-mono-num">{{ $d->paid_at?->format('Y-m-d H:i:s') ?? '—' }}</dd>
                        </dl>
                    @elseif ($transaction->spotOrder)
                        @php $d = $transaction->spotOrder; @endphp
                        <dl class="row g-2 mb-0">
                            <dt class="col-5 text-secondary">Par</dt><dd class="col-7 fw-semibold">{{ $d->symbol }}</dd>
                            <dt class="col-5 text-secondary">Order ID</dt><dd class="col-7 font-mono-num">{{ $d->order_id_external }}</dd>
                            <dt class="col-5 text-secondary">Tipo / Lado</dt><dd class="col-7">{{ $d->order_type }} / {{ $d->side }}</dd>
                            <dt class="col-5 text-secondary">Cantidad</dt><dd class="col-7 font-mono-num">{{ $d->quantity }}</dd>
                            <dt class="col-5 text-secondary">Ejecutada</dt><dd class="col-7 font-mono-num">{{ $d->executed_quantity }}</dd>
                            <dt class="col-5 text-secondary">Comisión</dt><dd class="col-7 font-mono-num">{{ $d->commission }}</dd>
                            <dt class="col-5 text-secondary">Estado Spot</dt><dd class="col-7">{{ $d->order_status }}</dd>
                        </dl>
                    @elseif ($transaction->walletMovement)
                        @php $d = $transaction->walletMovement; @endphp
                        <dl class="row g-2 mb-0">
                            <dt class="col-5 text-secondary">Tipo movimiento</dt><dd class="col-7">{{ $d->movement_type }}</dd>
                            <dt class="col-5 text-secondary">Moneda</dt><dd class="col-7">{{ $d->coin }}</dd>
                            <dt class="col-5 text-secondary">Red</dt><dd class="col-7">{{ $d->network ?? '-' }}</dd>
                            <dt class="col-5 text-secondary">Dirección</dt><dd class="col-7 font-mono-num text-break">{{ $d->address ?? '-' }}</dd>
                            <dt class="col-5 text-secondary">TXID</dt><dd class="col-7 font-mono-num text-break">{{ $d->txid ?? '-' }}</dd>
                            <dt class="col-5 text-secondary">Tipo billetera</dt><dd class="col-7">{{ $d->wallet_type ?? '-' }}</dd>
                            <dt class="col-5 text-secondary">Estado original</dt><dd class="col-7">{{ $d->movement_status }}</dd>
                        </dl>
                    @else
                        <p class="text-secondary mb-0">No existe registro de detalle adicional asociado.</p>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="bn-card">
                <div class="bn-card-header">
                    <h2 class="bn-card-title">Respuesta JSON original (sin credenciales)</h2>
                </div>
                <div class="bn-card-body">
                    <pre class="mb-0 p-3 rounded font-mono-num small" style="background: #0b0e11; border: 1px solid var(--border-subtle); max-height: 320px; overflow: auto;">{{ json_encode($transaction->raw_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                </div>
            </div>
        </div>
    </div>
@endsection
