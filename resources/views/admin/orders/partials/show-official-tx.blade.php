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
