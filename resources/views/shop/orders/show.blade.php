@extends('layouts.admin')

@section('title', 'Pedido ' . $order->order_number)
@section('page-title', 'Detalle de Pedido ' . $order->order_number)
@section('page-subtitle', 'Resumen de compra y verificación mediante Binance Pay')

@section('page-actions')
    <a href="{{ route('compras.orders.index') }}" class="btn btn-dark-outline btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Volver a Mis pedidos
    </a>
@endsection

@section('content')
    <div class="row g-4">
        <div class="col-12 col-lg-7">
            <div class="bn-card mb-4">
                <div class="bn-card-header">
                    <h2 class="bn-card-title">Productos del pedido</h2>
                    <span id="orderDetailStatusBadge"><x-admin.status-badge :status="$order->status" /></span>
                </div>
                <div class="table-responsive">
                    <table class="table table-binance">
                        <thead>
                            <tr>
                                <th>Producto</th>
                                <th class="text-center">Cantidad</th>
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
                        <tfoot>
                            <tr>
                                <th colspan="3" class="text-end text-secondary">Total del pedido:</th>
                                <th class="text-end font-mono-num text-warning fs-6">{{ rtrim(rtrim((string) $order->total_usdt, '0'), '.') }} USDT</th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <div class="bn-card">
                <div class="bn-card-header">
                    <h2 class="bn-card-title">Solicitudes de verificación enviadas</h2>
                </div>
                <div class="bn-card-body">
                    @forelse ($order->verificationRequests as $vr)
                        <div class="p-3 rounded border border-secondary mb-2" style="background: #12161c;">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="font-mono-num small text-white">Código: {{ $vr->submitted_code }}</span>
                                <x-admin.status-badge :status="$vr->status" />
                            </div>
                            <div class="small text-secondary">
                                Enviado: <span class="font-mono-num">{{ $vr->created_at?->format('Y-m-d H:i:s') }}</span>
                                @if ($vr->verified_at)
                                    · Verificado: <span class="font-mono-num text-success">{{ $vr->verified_at->format('Y-m-d H:i:s') }}</span>
                                @endif
                            </div>
                            @if ($vr->status === \App\Models\PaymentVerificationRequest::STATUS_RECHAZADA)
                                @php
                                    $safeOutcomeMsg = match ($vr->verification_outcome) {
                                        \App\Models\PaymentVerificationRequest::OUTCOME_NO_PAYMENTS => 'No se recibió ningún pago',
                                        \App\Models\PaymentVerificationRequest::OUTCOME_API_ERROR => 'No fue posible verificar el pago',
                                        default => 'Error en la verificación',
                                    };
                                @endphp
                                <div class="small text-warning mt-1">{{ $safeOutcomeMsg }}</div>
                            @endif
                        </div>
                    @empty
                        <p class="small text-secondary mb-0">Aún no has enviado un código de transacción para este pedido.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            @if (! $order->isPaid())
                <div id="orderPaymentCard" class="bn-card mb-4">
                    <div class="bn-card-header">
                        <h2 class="bn-card-title text-warning">Opciones de pago Binance Pay</h2>
                    </div>
                    <div class="bn-card-body">
                        <div class="mb-3 text-center p-3 rounded border border-secondary" style="background: #12161c;">
                            <div class="small fw-semibold text-white mb-2">Opción A: Binance Pay QR</div>
                            @if ($paymentSetting?->hasQrImage())
                                <img src="{{ route('compras.qr-image', ['v' => $paymentSetting->updated_at?->timestamp ?? 1]) }}" alt="QR Binance Pay" class="img-fluid rounded bg-white p-2" style="max-height: 190px;">
                            @else
                                <div class="small text-warning">QR no configurado por el administrador.</div>
                            @endif
                        </div>

                        <div class="mb-3 p-3 rounded border border-secondary" style="background: #12161c;">
                            <div class="small fw-semibold text-white mb-2">Opción B: Identificador Binance Pay</div>
                            @if ($paymentSetting?->hasPayId())
                                <div class="input-group input-group-sm">
                                    <input type="text" id="detailPayId" class="form-control font-mono-num text-warning fw-bold" value="{{ $paymentSetting->binance_pay_id }}" readonly>
                                    <button type="button" class="btn btn-dark-outline" onclick="navigator.clipboard?.writeText('{{ $paymentSetting->binance_pay_id }}')">Copiar</button>
                                </div>
                            @else
                                <div class="small text-warning">Identificador numérico no configurado por el administrador.</div>
                            @endif
                        </div>

                        <div id="orderVerifyFeedback" class="alert border-0 small d-none" role="alert"></div>

                        <form id="orderVerifyForm" method="POST" action="{{ route('compras.orders.verify', $order) }}">
                            @csrf
                            <label for="orderTransactionCodeInput" class="form-label">Enviar código de transacción (Order ID o transactionId)</label>
                            <input type="text" id="orderTransactionCodeInput" name="transaction_code" value="{{ old('transaction_code', $order->submitted_transaction_code) }}" class="form-control font-mono-num mb-2" placeholder="Ej. P_A2624PQ47W571114" required>
                            <div class="form-text text-secondary mb-3">
                                Encuentra este código en Binance → Binance Pay → Historial de transacciones → Detalles del pago.
                            </div>
                            <button type="submit" id="btnOrderDetailVerify" class="btn btn-binance w-100">
                                <i class="bi bi-shield-check me-1"></i> Verificar compra
                            </button>
                        </form>
                    </div>
                </div>

                <div id="orderVerifiedSuccessCard" class="bn-card d-none">
                    <div class="bn-card-header">
                        <h2 class="bn-card-title text-success"><i class="bi bi-patch-check-fill me-2"></i>¡Pago exitoso y verificado!</h2>
                    </div>
                    <div class="bn-card-body small">
                        <p class="text-success fw-semibold mb-2">Tu pago fue verificado directamente con Binance Pay.</p>
                        <dl class="row g-2 mb-0">
                            <dt class="col-5 text-secondary">Estado</dt><dd class="col-7"><span class="badge badge-soft-success fw-semibold">VERIFICADO</span></dd>
                            <dt class="col-5 text-secondary">Total verificado</dt><dd class="col-7 font-mono-num text-success">{{ rtrim(rtrim((string) $order->total_usdt, '0'), '.') }} USDT</dd>
                            <dt class="col-5 text-secondary">Código enviado</dt><dd class="col-7 font-mono-num" id="verifiedSuccessCode">{{ $order->submitted_transaction_code }}</dd>
                            <dt class="col-5 text-secondary">Fecha verificación</dt><dd class="col-7 font-mono-num" id="verifiedSuccessAt">—</dd>
                        </dl>
                    </div>
                </div>
            @else
                <div class="bn-card">
                    <div class="bn-card-header">
                        <h2 class="bn-card-title text-success"><i class="bi bi-patch-check-fill me-2"></i>Pago verificado con Binance</h2>
                    </div>
                    <div class="bn-card-body small">
                        <dl class="row g-2 mb-0">
                            <dt class="col-5 text-secondary">Estado</dt><dd class="col-7"><x-admin.status-badge :status="$order->status" /></dd>
                            <dt class="col-5 text-secondary">Total verificado</dt><dd class="col-7 font-mono-num text-success">{{ rtrim(rtrim((string) $order->total_usdt, '0'), '.') }} USDT</dd>
                            <dt class="col-5 text-secondary">Código enviado</dt><dd class="col-7 font-mono-num">{{ $order->submitted_transaction_code }}</dd>
                            <dt class="col-5 text-secondary">Fecha pago</dt><dd class="col-7 font-mono-num">{{ $order->paid_at?->format('Y-m-d H:i:s') ?? '—' }}</dd>
                            <dt class="col-5 text-secondary">Fecha verificación</dt><dd class="col-7 font-mono-num">{{ $order->verified_at?->format('Y-m-d H:i:s') ?? '—' }}</dd>
                        </dl>
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection

@push('scripts')
@if (! $order->isPaid())
<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('orderVerifyForm');
    if (!form) return;

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const input = document.getElementById('orderTransactionCodeInput');
    const submitBtn = document.getElementById('btnOrderDetailVerify');
    const feedback = document.getElementById('orderVerifyFeedback');
    const statusBadgeWrap = document.getElementById('orderDetailStatusBadge');
    const paymentCard = document.getElementById('orderPaymentCard');
    const successCard = document.getElementById('orderVerifiedSuccessCard');
    const statusUrl = @json(route('compras.orders.status', $order));
    let hideErrorTimer = null;
    let pollTimer = null;

    const setBadge = (status) => {
        if (!statusBadgeWrap) return;
        const cls = status === 'VERIFICADO' ? 'badge-soft-success'
            : status === 'RECHAZADO' ? 'badge-soft-danger'
            : status === 'VERIFICANDO' ? 'badge-soft-info'
            : 'badge-soft-warning';
        statusBadgeWrap.innerHTML = `<span class="badge ${cls} fw-semibold">${status}</span>`;
    };

    const showFeedback = (tone, message) => {
        if (!feedback) return;
        if (hideErrorTimer) {
            clearTimeout(hideErrorTimer);
            hideErrorTimer = null;
        }
        feedback.className = 'alert border-0 small mb-3';
        if (tone === 'error') {
            feedback.style.background = 'rgba(246,70,93,0.14)';
            feedback.style.color = '#f6465d';
        } else if (tone === 'warning') {
            feedback.style.background = 'rgba(245,158,11,0.14)';
            feedback.style.color = '#fbbf24';
        } else {
            feedback.style.background = 'rgba(14,203,129,0.14)';
            feedback.style.color = '#0ecb81';
        }
        feedback.textContent = message;
        feedback.classList.remove('d-none');
    };

    const setControlsEnabled = (enabled) => {
        submitBtn.disabled = !enabled;
        input.disabled = !enabled;
        submitBtn.innerHTML = enabled
            ? '<i class="bi bi-shield-check me-1"></i> Verificar compra'
            : '<span class="spinner-border spinner-border-sm me-1"></span> Verificando compra...';
    };

    const showSuccessState = (data) => {
        if (pollTimer) clearInterval(pollTimer);
        setBadge('VERIFICADO');
        if (paymentCard) paymentCard.classList.add('d-none');
        if (successCard) {
            document.getElementById('verifiedSuccessCode').textContent = input.value.trim();
            document.getElementById('verifiedSuccessAt').textContent = data.verified_at || 'Ahora';
            successCard.classList.remove('d-none');
        }
    };

    const showPendingRetryOutcome = (outcome) => {
        if (pollTimer) clearInterval(pollTimer);
        setBadge('PENDIENTE DE VERIFICACIÓN');

        if (outcome === 'api_error') {
            showFeedback('warning', 'No fue posible verificar el pago');
            setControlsEnabled(true);
            return;
        }

        const msg = outcome === 'no_payments'
            ? 'No se recibió ningún pago'
            : 'Error en la verificación';
        const tone = outcome === 'no_payments' ? 'warning' : 'error';

        showFeedback(tone, msg);
        hideErrorTimer = setTimeout(() => {
            feedback.classList.add('d-none');
            setControlsEnabled(true);
            input.focus();
            input.select();
        }, 3000);
    };

    const startPolling = () => {
        if (pollTimer) clearInterval(pollTimer);
        pollTimer = setInterval(async () => {
            try {
                const resp = await fetch(statusUrl, { headers: { 'Accept': 'application/json' } });
                if (!resp.ok) return;
                const state = await resp.json();
                if (state.status === 'VERIFICANDO') return;
                clearInterval(pollTimer);
                if (state.is_paid || state.status === 'VERIFICADO' || state.outcome === 'verified') {
                    showSuccessState(state);
                } else {
                    showPendingRetryOutcome(state.outcome || 'mismatch');
                }
            } catch (_) {}
        }, 1200);
    };

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const code = input.value.trim();
        if (!code) {
            showFeedback('error', 'Ingresa el Order ID o transactionId de Binance Pay.');
            return;
        }

        setBadge('VERIFICANDO');
        setControlsEnabled(false);
        showFeedback('warning', 'Verificación en proceso: consultando historial real de Binance Pay...');

        try {
            const resp = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ transaction_code: code })
            });

            const data = await resp.json();

            if (resp.status === 409 && data.busy) {
                startPolling();
                return;
            }

            if (!resp.ok) {
                setBadge('PENDIENTE DE VERIFICACIÓN');
                showFeedback('error', data.errors?.transaction_code?.[0] || data.message || 'Error en la verificación');
                setControlsEnabled(true);
                return;
            }

            if (data.status === 'VERIFICANDO') {
                startPolling();
                return;
            }

            if (data.verified || data.status === 'VERIFICADO' || data.outcome === 'verified') {
                showSuccessState(data);
                return;
            }

            showPendingRetryOutcome(data.outcome || (data.connection_error ? 'api_error' : 'mismatch'));
        } catch (_) {
            setBadge('PENDIENTE DE VERIFICACIÓN');
            showFeedback('warning', 'No fue posible verificar el pago');
            setControlsEnabled(true);
        }
    });
});
</script>
@endif
@endpush
