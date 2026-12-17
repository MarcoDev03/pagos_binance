<div class="bn-card-header">
    <h2 class="bn-card-title">Información del pedido</h2>
    <x-admin.status-badge :status="$order->status" />
</div>
<div class="bn-card-body small">
    <dl class="row g-2 mb-0">
        <dt class="col-5 text-secondary">Nº Pedido</dt><dd class="col-7 font-mono-num text-white">{{ $order->order_number }}</dd>
        <dt class="col-5 text-secondary">Cliente</dt><dd class="col-7">{{ $order->user?->name }} ({{ $order->user?->email }})</dd>
        <dt class="col-5 text-secondary">Total</dt><dd class="col-7 font-mono-num text-warning fw-bold">{{ rtrim(rtrim((string) $order->total_usdt, '0'), '.') }} {{ $order->currency ?: 'USDT' }}</dd>
        <dt class="col-5 text-secondary">Estado del pago</dt><dd class="col-7"><x-admin.status-badge :status="$order->paymentStatusLabel()" /></dd>
        <dt class="col-5 text-secondary">Intentos utilizados</dt><dd class="col-7 font-mono-num text-white">{{ $order->verificationAttemptsUsed() }} / {{ $order->maxVerificationAttempts() }}</dd>
        <dt class="col-5 text-secondary">Intentos restantes</dt>
        <dd class="col-7 font-mono-num">
            {{ $order->remainingVerificationAttempts() }}
            @if ($order->hasExhaustedVerificationAttempts())
                <span class="badge badge-soft-danger ms-1">Agotados</span>
            @endif
        </dd>
        <dt class="col-5 text-secondary">Código enviado</dt><dd class="col-7 font-mono-num">{{ $order->submitted_transaction_code ?? '—' }}</dd>
        <dt class="col-5 text-secondary">Fecha compra</dt><dd class="col-7 font-mono-num">{{ $order->created_at?->format('Y-m-d H:i:s') }}</dd>
        <dt class="col-5 text-secondary">Fecha pago</dt><dd class="col-7 font-mono-num">{{ $order->paid_at?->format('Y-m-d H:i:s') ?? '—' }}</dd>
        <dt class="col-5 text-secondary">Fecha verificación</dt><dd class="col-7 font-mono-num">{{ $order->verified_at?->format('Y-m-d H:i:s') ?? '—' }}</dd>
        <dt class="col-5 text-secondary">Fecha cancelación</dt><dd class="col-7 font-mono-num">{{ $order->cancelled_at?->format('Y-m-d H:i:s') ?? '—' }}</dd>
        <dt class="col-5 text-secondary">Notas</dt><dd class="col-7">{{ $order->verification_notes ?? '—' }}</dd>
    </dl>
</div>
