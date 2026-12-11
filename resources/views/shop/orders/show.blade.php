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
                                <span class="small text-white">
                                    Intento #{{ $vr->attempt_number }}
                                    @if ($vr->receipt_original_name)
                                        · <span class="text-secondary">{{ $vr->receipt_original_name }}</span>
                                    @endif
                                </span>
                                <x-admin.status-badge :status="$vr->status" />
                            </div>
                            <div class="small text-secondary">
                                Enviado: <span class="font-mono-num">{{ $vr->created_at?->format('Y-m-d H:i:s') }}</span>
                                @if ($vr->verified_at)
                                    · Verificado: <span class="font-mono-num text-success">{{ $vr->verified_at->format('Y-m-d H:i:s') }}</span>
                                @endif
                            </div>
                            @if ($vr->status === \App\Models\PaymentVerificationRequest::STATUS_RECHAZADA)
                                <div class="small text-warning mt-1">
                                    {{ \App\Services\Shop\OrderPaymentVerificationService::customerMessageForOutcome($vr->verification_outcome) }}
                                </div>
                            @endif
                        </div>
                    @empty
                        <p class="small text-secondary mb-0">Aún no has subido una captura de comprobante para este pedido.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            @if (! $order->isPaid())
                @php
                    $showUploadDirectly = $order->verificationRequests->isNotEmpty()
                        || $order->status === \App\Models\Order::STATUS_PENDIENTE_VERIFICACION
                        || $order->status === \App\Models\Order::STATUS_RECHAZADO;
                @endphp
                <div id="orderPaymentCard" class="bn-card mb-4">
                    <div class="bn-card-header">
                        <h2 class="bn-card-title text-warning">Opciones de pago Binance</h2>
                    </div>
                    <div class="bn-card-body">
                        <div class="mb-3 text-center p-3 rounded border border-secondary" style="background: #12161c;">
                            <div class="small fw-semibold text-white mb-2">Opción A: QR de Binance</div>
                            @if ($paymentSetting?->hasQrImage())
                                <img src="{{ route('compras.qr-image', ['order' => $order->id, 'v' => $paymentSetting->updated_at?->timestamp ?? 1]) }}" alt="QR Binance" class="img-fluid rounded bg-white p-2" style="max-height: 190px;">
                            @else
                                <div class="small text-warning">QR no configurado por el vendedor.</div>
                            @endif
                        </div>

                        <div class="mb-3 p-3 rounded border border-secondary" style="background: #12161c;">
                            <div class="small fw-semibold text-white mb-2">Opción B: Identificador Binance</div>
                            @php $displayPayId = $paymentSetting?->binance_pay_id ?: $paymentSetting?->binance_uid; @endphp
                            @if (! empty($displayPayId))
                                <div class="input-group input-group-sm">
                                    <input type="text" id="detailPayId" class="form-control font-mono-num text-warning fw-bold" value="{{ $displayPayId }}" readonly>
                                    <button type="button" class="btn btn-dark-outline" onclick="navigator.clipboard?.writeText('{{ $displayPayId }}')">Copiar</button>
                                </div>
                            @else
                                <div class="small text-warning">Identificador no configurado por el vendedor.</div>
                            @endif
                        </div>

                        <div id="orderVerifyFeedback" class="alert border-0 small {{ session('error') ? '' : 'd-none' }}" role="alert" style="{{ session('error') ? 'background: rgba(246,70,93,0.14); color: #f6465d;' : '' }}">{{ session('error') }}</div>

                        @if (! $showUploadDirectly)
                            <div id="orderAlreadyPaidCta" class="mb-2">
                                <button type="button" id="btnOrderAlreadyPaid" class="btn btn-binance w-100">
                                    <i class="bi bi-check2-circle me-1"></i> Ya pagué
                                </button>
                            </div>
                        @endif

                        <form id="orderVerifyForm" method="POST" action="{{ route('compras.orders.verify', $order) }}" enctype="multipart/form-data" class="{{ $showUploadDirectly ? '' : 'd-none' }}">
                            @csrf
                            <label for="orderReceiptImageInput" class="form-label">Sube la captura del comprobante de Binance (JPG, JPEG, PNG)</label>
                            <input type="file" id="orderReceiptImageInput" name="receipt_image" class="form-control mb-2" accept="image/png,image/jpeg,.jpg,.jpeg,.png" required>
                            <div id="orderReceiptInfo" class="small text-secondary mb-2 d-none">
                                Archivo: <span id="orderReceiptFileName" class="text-white font-mono-num"></span>
                            </div>
                            <div id="orderReceiptPreviewBox" class="mb-3 p-2 rounded border border-secondary text-center d-none" style="background: #12161c;">
                                <img id="orderReceiptPreviewImg" src="" alt="Vista previa del comprobante" class="img-fluid rounded border border-secondary mb-2" style="max-height: 210px; object-fit: contain;">
                                <div>
                                    <button type="button" id="btnOrderReplaceReceipt" class="btn btn-dark-outline btn-sm">
                                        <i class="bi bi-arrow-repeat me-1"></i> Reemplazar imagen
                                    </button>
                                </div>
                            </div>
                            <div class="form-text text-secondary mb-3">
                                Sube la captura completa del comprobante donde sea visible el <strong>ID de orden</strong>. No necesitas digitar ningún código.
                            </div>
                            <button type="submit" id="btnOrderDetailVerify" class="btn btn-binance w-100">
                                <i class="bi bi-shield-check me-1"></i> Verificar pago
                            </button>
                        </form>
                    </div>
                </div>

                <div id="orderVerifiedSuccessCard" class="bn-card d-none">
                    <div class="bn-card-header">
                        <h2 class="bn-card-title text-success"><i class="bi bi-patch-check-fill me-2"></i>Pago verificado correctamente</h2>
                    </div>
                    <div class="bn-card-body small">
                        <p class="text-success fw-semibold mb-2">Tu pago fue verificado automáticamente.</p>
                        <dl class="row g-2 mb-0">
                            <dt class="col-5 text-secondary">Estado</dt><dd class="col-7"><span class="badge badge-soft-success fw-semibold">VERIFICADO</span></dd>
                            <dt class="col-5 text-secondary">Total verificado</dt><dd class="col-7 font-mono-num text-success">{{ rtrim(rtrim((string) $order->total_usdt, '0'), '.') }} USDT</dd>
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
    const fileInput = document.getElementById('orderReceiptImageInput');
    const replaceBtn = document.getElementById('btnOrderReplaceReceipt');
    const alreadyPaidBtn = document.getElementById('btnOrderAlreadyPaid');
    const alreadyPaidCta = document.getElementById('orderAlreadyPaidCta');
    const submitBtn = document.getElementById('btnOrderDetailVerify');
    const feedback = document.getElementById('orderVerifyFeedback');
    const statusBadgeWrap = document.getElementById('orderDetailStatusBadge');
    const paymentCard = document.getElementById('orderPaymentCard');
    const successCard = document.getElementById('orderVerifiedSuccessCard');
    const statusUrl = @json(route('compras.orders.status', $order));
    let hideErrorTimer = null;
    let pollTimer = null;
    let isSubmitting = false;

    alreadyPaidBtn?.addEventListener('click', () => {
        alreadyPaidCta?.classList.add('d-none');
        form.classList.remove('d-none');
    });

    fileInput?.addEventListener('change', () => {
        const file = fileInput.files?.[0];
        const infoBox = document.getElementById('orderReceiptInfo');
        const nameEl = document.getElementById('orderReceiptFileName');
        const previewBox = document.getElementById('orderReceiptPreviewBox');
        const previewImg = document.getElementById('orderReceiptPreviewImg');

        if (!file) {
            infoBox?.classList.add('d-none');
            previewBox?.classList.add('d-none');
            if (previewImg) previewImg.src = '';
            return;
        }

        const allowedTypes = ['image/jpeg', 'image/png'];
        if (!allowedTypes.includes(file.type) && !/\.(jpe?g|png)$/i.test(file.name)) {
            fileInput.value = '';
            infoBox?.classList.add('d-none');
            previewBox?.classList.add('d-none');
            showFeedback('error', 'Formato no admitido. Sube una imagen JPG, JPEG o PNG.');
            return;
        }

        if (nameEl) nameEl.textContent = file.name;
        infoBox?.classList.remove('d-none');

        const reader = new FileReader();
        reader.onload = (ev) => {
            if (previewImg && ev.target?.result) {
                previewImg.src = ev.target.result;
                previewBox?.classList.remove('d-none');
            }
        };
        reader.readAsDataURL(file);
    });

    replaceBtn?.addEventListener('click', () => {
        fileInput?.click();
    });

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
        if (fileInput) fileInput.disabled = !enabled;
        if (replaceBtn) replaceBtn.disabled = !enabled;
        submitBtn.innerHTML = enabled
            ? '<i class="bi bi-shield-check me-1"></i> Verificar pago'
            : '<span class="spinner-border spinner-border-sm me-1"></span> Verificando pago...';
    };

    const showSuccessState = (data) => {
        if (pollTimer) clearInterval(pollTimer);
        setBadge('VERIFICADO');
        if (paymentCard) paymentCard.classList.add('d-none');
        if (successCard) {
            const atEl = document.getElementById('verifiedSuccessAt');
            if (atEl) atEl.textContent = data.verified_at || 'Ahora';
            successCard.classList.remove('d-none');
        }
    };

    const showPendingRetryOutcome = (outcome, message) => {
        if (pollTimer) clearInterval(pollTimer);
        setBadge('PENDIENTE DE VERIFICACIÓN');

        if (outcome === 'api_error') {
            showFeedback('warning', message || 'No se pudo consultar Binance. Inténtalo nuevamente');
            setControlsEnabled(true);
            return;
        }

        const tone = (outcome === 'no_payments' || outcome === 'unconfirmed' || outcome === 'unidentified') ? 'warning' : 'error';
        showFeedback(tone, message || 'El código no coincide');
        setControlsEnabled(true);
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
                    showPendingRetryOutcome(state.outcome || 'mismatch', state.message);
                }
            } catch (_) {}
        }, 1200);
    };

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (isSubmitting) return;

        const file = fileInput?.files?.[0];
        if (!file) {
            showFeedback('error', 'Selecciona una captura de pantalla del comprobante antes de continuar.');
            return;
        }

        isSubmitting = true;
        setBadge('VERIFICANDO');
        setControlsEnabled(false);
        showFeedback('warning', 'Procesando comprobante OCR y verificando pago con Binance...');

        try {
            const formData = new FormData();
            formData.append('receipt_image', file);

            const resp = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: formData
            });

            const data = await resp.json();

            if (resp.status === 409 && data.busy) {
                startPolling();
                return;
            }

            if (!resp.ok) {
                setBadge('PENDIENTE DE VERIFICACIÓN');
                showFeedback('error', data.errors?.receipt_image?.[0] || data.message || 'El código no coincide');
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

            showPendingRetryOutcome(data.outcome || (data.connection_error ? 'api_error' : 'mismatch'), data.message);
        } catch (_) {
            setBadge('PENDIENTE DE VERIFICACIÓN');
            showFeedback('warning', 'No se pudo consultar Binance. Inténtalo nuevamente');
            setControlsEnabled(true);
        } finally {
            isSubmitting = false;
        }
    });
});
</script>
@endif
@endpush
