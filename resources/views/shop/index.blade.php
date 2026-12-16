@extends('layouts.admin')

@section('title', 'Compras')
@section('page-title', 'Catálogo de Compras')
@section('page-subtitle', 'Selecciona productos, arma tu carrito y paga mediante Binance Pay en USDT')

@section('page-actions')
    <a href="{{ route('compras.orders.index') }}" class="btn btn-dark-outline btn-sm">
        <i class="bi bi-receipt me-1"></i> Mis pedidos
    </a>
@endsection

@push('styles')
<style>
    .shop-product-media {
        height: 220px;
        background: #12161c;
        border-bottom: 1px solid var(--border-subtle);
        padding: 0.75rem;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
    }

    .shop-product-media img {
        max-width: 100%;
        max-height: 100%;
        width: auto;
        height: auto;
        object-fit: contain;
        display: block;
        border-radius: 6px;
    }

    @media (max-width: 575.98px) {
        .shop-product-media {
            height: 190px;
            padding: 0.65rem;
        }
    }
</style>
@endpush

@section('content')
    <div class="row g-4">
        {{-- Catálogo de productos --}}
        <div class="col-12 col-xl-8">
            <div class="bn-card mb-4">
                <div class="bn-card-body py-3">
                    <form method="GET" action="{{ route('compras.index') }}" class="row g-2 align-items-center">
                        <div class="col">
                            <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Buscar producto por nombre o descripción...">
                        </div>
                        <div class="col-auto">
                            <button type="submit" class="btn btn-binance btn-sm"><i class="bi bi-search me-1"></i> Buscar</button>
                            @if (request('search'))
                                <a href="{{ route('compras.index') }}" class="btn btn-dark-outline btn-sm">Limpiar</a>
                            @endif
                        </div>
                    </form>
                </div>
            </div>

            <div class="row g-3">
                @forelse ($products as $product)
                    <div class="col-12 col-md-6">
                        <div class="bn-card bn-card-hover h-100 d-flex flex-column overflow-hidden">
                            <div class="shop-product-media">
                                @if ($product->imageUrl())
                                    <img src="{{ $product->imageUrl() }}" alt="{{ $product->name }}">
                                @else
                                    <div class="text-secondary text-center">
                                        <i class="bi bi-box-seam fs-1 d-block mb-1"></i>
                                        <span class="small">Sin imagen</span>
                                    </div>
                                @endif
                            </div>

                            <div class="bn-card-body d-flex flex-column flex-grow-1">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <h2 class="h6 fw-bold text-white mb-0">{{ $product->name }}</h2>
                                    <span class="badge badge-soft-yellow font-mono-num text-nowrap">
                                        {{ rtrim(rtrim((string) $product->price_usdt, '0'), '.') }} {{ $product->currency ?: 'USDT' }}
                                    </span>
                                </div>

                                @if (! ($product->is_available ?? true))
                                    <div class="mb-2">
                                        <x-admin.status-badge status="AGOTADO" />
                                    </div>
                                @endif

                                <p class="small text-secondary flex-grow-1 mb-3">
                                    {{ $product->description ?: 'Producto disponible para compra inmediata mediante Binance.' }}
                                </p>

                                @if ($product->is_available ?? true)
                                    <form method="POST" action="{{ route('compras.cart.add') }}" class="d-flex gap-2 align-items-center mt-auto">
                                        @csrf
                                        <input type="hidden" name="product_id" value="{{ $product->id }}">
                                        <input type="number" name="quantity" value="1" min="1" max="99" class="form-control form-control-sm text-center font-mono-num" style="width: 72px;" aria-label="Cantidad">
                                        <button type="submit" class="btn btn-binance btn-sm flex-grow-1">
                                            <i class="bi bi-cart-plus me-1"></i> Agregar al carrito
                                        </button>
                                    </form>
                                @else
                                    <button type="button" class="btn btn-dark-outline btn-sm w-100 mt-auto" disabled>
                                        <i class="bi bi-slash-circle me-1"></i> Temporalmente agotado
                                    </button>
                                @endif
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="col-12">
                        <div class="bn-card p-5 text-center text-secondary">
                            <i class="bi bi-bag-x fs-1 d-block mb-2"></i>
                            <div class="fw-semibold text-white">No hay productos activos disponibles</div>
                            <div class="small mt-1">El administrador puede crear y activar productos desde Gestión de Tienda.</div>
                        </div>
                    </div>
                @endforelse
            </div>
        </div>

        {{-- Carrito de compras y últimos pedidos --}}
        <div class="col-12 col-xl-4">
            <div class="bn-card mb-4">
                <div class="bn-card-header">
                    <h2 class="bn-card-title"><i class="bi bi-cart3 text-warning me-2"></i>Carrito de compras</h2>
                    <span class="badge badge-soft-yellow font-mono-num">{{ $cart['total_items'] }} ítem(s)</span>
                </div>
                <div class="bn-card-body">
                    @if (! empty($cart['items']))
                        <div class="d-grid gap-3 mb-3">
                            @foreach ($cart['items'] as $item)
                                @php $prod = $item['product']; @endphp
                                <div class="p-2 rounded border border-secondary" style="background: #12161c;">
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                        <div>
                                            <div class="small fw-semibold text-white">{{ $prod->name }}</div>
                                            <div class="font-mono-num text-secondary" style="font-size: 0.76rem;">
                                                {{ rtrim(rtrim($item['unit_price'], '0'), '.') }} USDT c/u
                                            </div>
                                        </div>
                                        <form method="POST" action="{{ route('compras.cart.remove', $prod) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-link btn-sm text-danger p-0" title="Quitar">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </div>

                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <form method="POST" action="{{ route('compras.cart.update', $prod) }}" class="d-flex align-items-center gap-1">
                                            @csrf
                                            @method('PATCH')
                                            <input type="number" name="quantity" value="{{ $item['quantity'] }}" min="0" max="999" class="form-control form-control-sm text-center font-mono-num" style="width: 68px;">
                                            <button type="submit" class="btn btn-dark-outline btn-sm py-1 px-2" title="Actualizar cantidad">
                                                <i class="bi bi-check2"></i>
                                            </button>
                                        </form>
                                        <div class="font-mono-num fw-semibold text-warning small">
                                            Subtotal: {{ rtrim(rtrim($item['subtotal'], '0'), '.') }} USDT
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="border-top border-secondary pt-3 mb-3 d-flex justify-content-between align-items-center">
                            <span class="text-secondary fw-semibold">Total a pagar</span>
                            <span class="h5 mb-0 font-mono-num fw-bold text-warning">
                                {{ rtrim(rtrim($cart['total_usdt'], '0'), '.') }} USDT
                            </span>
                        </div>

                        <div class="d-grid gap-2">
                            @if ($paymentSetting && ! $paymentSetting->is_active)
                                <div class="alert alert-warning py-2 px-3 small mb-1">
                                    <i class="bi bi-pause-circle me-1"></i> El método de pago Binance se encuentra deshabilitado temporalmente.
                                </div>
                                <button type="button" class="btn btn-binance" disabled>
                                    <i class="bi bi-qr-code-scan me-1"></i> Pago Binance deshabilitado
                                </button>
                            @else
                                <button type="button" id="btnPayCheckout" class="btn btn-binance">
                                    <i class="bi bi-qr-code-scan me-1"></i> Pagar
                                </button>
                            @endif
                            <form method="POST" action="{{ route('compras.cart.clear') }}">
                                @csrf
                                <button type="submit" class="btn btn-dark-outline btn-sm w-100">Vaciar carrito</button>
                            </form>
                        </div>
                    @else
                        <div class="text-center py-4 text-secondary">
                            <i class="bi bi-cart fs-2 d-block mb-2 opacity-75"></i>
                            <div class="small">Tu carrito está vacío. Agrega productos del catálogo para continuar.</div>
                        </div>
                    @endif
                </div>
            </div>

            @if ($recentOrders->isNotEmpty())
                <div class="bn-card">
                    <div class="bn-card-header">
                        <h3 class="bn-card-title">Tus pedidos recientes</h3>
                        <a href="{{ route('compras.orders.index') }}" class="small text-warning text-decoration-none">Ver todos</a>
                    </div>
                    <div class="list-group list-group-flush">
                        @foreach ($recentOrders as $ord)
                            <a href="{{ route('compras.orders.show', $ord) }}" class="list-group-item list-group-item-action bg-transparent border-secondary px-3 py-2">
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="font-mono-num small text-white">{{ $ord->order_number }}</span>
                                    <x-admin.status-badge :status="$ord->status" />
                                </div>
                                <div class="small text-secondary mt-1 d-flex justify-content-between">
                                    <span class="font-mono-num text-warning">{{ rtrim(rtrim((string) $ord->total_usdt, '0'), '.') }} USDT</span>
                                    <span class="font-mono-num">{{ $ord->created_at?->format('d/m H:i') }}</span>
                                </div>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- Modal de Pago y Verificación Binance Pay --}}
    <div class="modal fade" id="checkoutPaymentModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title fw-bold text-white" id="modalTitle">Detalles de la compra</h5>
                        <div class="small text-secondary font-mono-num" id="modalOrderNumber"></div>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div id="modalAlertBox" class="alert border-0 small d-none" role="alert"></div>

                    {{-- Paso 1: Resumen + Opción A (QR) + Opción B (Identificador) --}}
                    <div id="modalStepPayment">
                        <h6 class="fw-semibold text-warning mb-2">Resumen del pedido</h6>
                        <div class="table-responsive mb-3">
                            <table class="table table-binance table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>Producto</th>
                                        <th class="text-center">Cant.</th>
                                        <th class="text-end">Precio</th>
                                        <th class="text-end">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody id="modalSummaryBody"></tbody>
                                <tfoot>
                                    <tr>
                                        <th colspan="3" class="text-end text-secondary">Total a pagar en USDT:</th>
                                        <th class="text-end font-mono-num text-warning fs-6" id="modalTotalUsdt"></th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>

                        <div id="modalInstructions" class="alert border-0 small mb-3 d-none" style="background: rgba(59,130,246,0.12); color: #93c5fd;"></div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-6">
                                <div class="p-3 rounded border border-secondary h-100 text-center" style="background: #12161c;">
                                    <div class="fw-semibold text-white mb-2">Pago con QR</div>
                                    <div id="modalQrContainer"></div>
                                </div>
                            </div>
                            <div class="col-12 col-md-6">
                                <div class="p-3 rounded border border-secondary h-100 d-flex flex-column justify-content-between" style="background: #12161c;">
                                    <div>
                                        <div class="fw-semibold text-white mb-2">ID</div>
                                        <p class="small text-secondary mb-2">Envía el importe exacto en USDT utilizando el ID del vendedor como identificador de destino.</p>
                                    </div>
                                    <div id="modalPayIdContainer"></div>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex justify-content-end gap-2">
                            <button type="button" class="btn btn-dark-outline" data-bs-dismiss="modal">Cerrar</button>
                            <button type="button" id="btnAlreadyPaid" class="btn btn-binance">
                                <i class="bi bi-check2-circle me-1"></i> Ya pagué
                            </button>
                        </div>
                    </div>

                    {{-- Paso 2: Subida de comprobante para verificación automática OCR + Binance --}}
                    <div id="modalStepVerify" class="d-none">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                            <div class="small text-secondary">Comprobación de pago</div>
                            <span id="modalAttemptsBanner" class="badge badge-soft-info font-mono-num">
                                Intentos: <span id="modalAttemptsUsed">0</span>/<span id="modalAttemptsMax">3</span> · Restantes: <span id="modalAttemptsRemaining">3</span>
                            </span>
                        </div>

                        <div id="modalAttemptsExhaustedBox" class="d-none text-center p-4 rounded border border-danger mb-2" style="background: rgba(246,70,93,0.08);">
                            <i class="bi bi-lock-fill text-danger fs-2 d-block mb-2"></i>
                            <div class="fw-semibold text-danger mb-2" id="modalExhaustedText">
                                Has agotado los 3 intentos de verificación disponibles para este pedido. Ya no puedes enviar más comprobantes.
                            </div>
                            <a href="#" id="modalExhaustedOrderLink" class="btn btn-binance btn-sm mt-1">Ver estado del pedido</a>
                        </div>

                        <div id="modalVerifyInstructionsBox" class="p-3 rounded border border-secondary mb-3" style="background: #12161c;">
                            <div class="fw-semibold text-warning mb-1"><i class="bi bi-camera me-1"></i>Sube la captura de tu comprobante de Binance</div>
                            <p class="small text-secondary mb-0">
                                Realiza el envío por el importe exacto y sube aquí la captura de pantalla del comprobante (JPG, JPEG o PNG). El sistema leerá automáticamente el ID de orden y verificará tu pago.
                            </p>
                        </div>

                        <form id="verifyCodeForm" enctype="multipart/form-data">
                            <div class="mb-3">
                                <label for="receiptImageInput" class="form-label">Captura de pantalla del comprobante (JPG, JPEG, PNG)</label>
                                <input type="file" id="receiptImageInput" name="receipt_image" class="form-control" accept="image/png,image/jpeg,.jpg,.jpeg,.png" required>
                                <div id="receiptSelectedInfo" class="small text-secondary mt-2 d-none">
                                    Archivo seleccionado: <span id="receiptFileName" class="text-white font-mono-num"></span>
                                </div>
                            </div>

                            <div id="receiptPreviewBox" class="mb-3 p-3 rounded border border-secondary text-center d-none" style="background: #12161c;">
                                <img id="receiptPreviewImg" src="" alt="Vista previa del comprobante" class="img-fluid rounded border border-secondary mb-2" style="max-height: 240px; object-fit: contain;">
                                <div>
                                    <button type="button" id="btnReplaceReceipt" class="btn btn-dark-outline btn-sm">
                                        <i class="bi bi-arrow-repeat me-1"></i> Reemplazar imagen
                                    </button>
                                </div>
                            </div>

                            <div class="d-flex justify-content-between align-items-center gap-2">
                                <button type="button" id="btnBackToPayment" class="btn btn-dark-outline btn-sm">
                                    <i class="bi bi-arrow-left me-1"></i> Volver a datos de pago
                                </button>
                                <button type="submit" id="btnSubmitVerification" class="btn btn-binance">
                                    <i class="bi bi-shield-check me-1"></i> Verificar pago
                                </button>
                            </div>
                        </form>
                    </div>

                    {{-- Paso 3: Error / ausencia de pago (auto-cierre 3s para reintentar en el mismo pedido) --}}
                    <div id="modalStepError" class="d-none text-center py-4">
                        <i id="modalErrorIcon" class="bi bi-x-circle-fill text-danger fs-1 d-block mb-2"></i>
                        <h5 class="fw-bold text-danger mb-2" id="modalErrorTitle">Error en la verificación</h5>
                        <p class="small text-secondary mb-2 d-none" id="modalErrorDetail"></p>
                        <div class="small text-muted" id="modalErrorHint">Volviendo al formulario en 3 segundos...</div>
                    </div>

                    {{-- Paso 4: Confirmación de verificación / estado del pedido --}}
                    <div id="modalStepDone" class="d-none text-center py-3">
                        <i id="modalDoneIcon" class="bi bi-patch-check-fill text-success fs-1 d-block mb-2"></i>
                        <h5 class="fw-bold text-white mb-2" id="modalDoneTitle">¡Pago exitoso y verificado!</h5>
                        <div class="mb-2">
                            <span id="modalDoneBadge" class="badge badge-soft-success fw-semibold">VERIFICADO</span>
                        </div>
                        <p class="small text-secondary mb-3" id="modalDoneMessage"></p>
                        <a href="#" id="modalOrderDetailLink" class="btn btn-binance btn-sm">Ver estado del pedido</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal de notificación: Pedido cancelado automáticamente tras 3 intentos fallidos --}}
    <div class="modal fade" id="orderCancelledNotificationModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-danger">
                <div class="modal-header border-secondary">
                    <h5 class="modal-title fw-bold text-danger">
                        <i class="bi bi-x-octagon-fill me-2"></i>Pedido cancelado
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="text-white mb-2">
                        Has agotado los 3 intentos disponibles para verificar tu pago. Por este motivo, tu pedido ha sido cancelado automáticamente.
                    </p>
                    <p class="small text-secondary mb-0">
                        Si consideras que hubo un error o deseas realizar un reclamo, comunícate con un administrador.
                    </p>
                </div>
                <div class="modal-footer border-secondary">
                    <a href="#" id="cancelledModalDetailLink" class="btn btn-dark-outline btn-sm">Ver pedido</a>
                    <button type="button" class="btn btn-danger btn-sm" data-bs-dismiss="modal">Entendido</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const payBtn = document.getElementById('btnPayCheckout');
    const modalEl = document.getElementById('checkoutPaymentModal');
    if (!payBtn || !modalEl) return;

    const modal = new bootstrap.Modal(modalEl);
    const cancelledNotifEl = document.getElementById('orderCancelledNotificationModal');
    const cancelledNotifModal = cancelledNotifEl ? new bootstrap.Modal(cancelledNotifEl) : null;
    const stepPayment = document.getElementById('modalStepPayment');
    const stepVerify = document.getElementById('modalStepVerify');
    const stepError = document.getElementById('modalStepError');
    const stepDone = document.getElementById('modalStepDone');
    const alertBox = document.getElementById('modalAlertBox');

    let currentSubmitUrl = '';
    let currentStatusUrl = '';
    let currentDetailUrl = '';
    let currentCheckoutToken = '';
    let modalCreatedOrder = false;
    let suppressReloadOnHide = false;
    let errorAutoCloseTimer = null;
    let statusPollTimer = null;

    const showAlert = (type, msg, detailMsg = null) => {
        alertBox.className = 'alert border-0 small';
        if (type === 'error') {
            alertBox.style.background = 'rgba(246,70,93,0.14)';
            alertBox.style.color = '#f6465d';
        } else if (type === 'warning') {
            alertBox.style.background = 'rgba(245,158,11,0.14)';
            alertBox.style.color = '#fbbf24';
        } else {
            alertBox.style.background = 'rgba(14,203,129,0.14)';
            alertBox.style.color = '#0ecb81';
        }
        alertBox.innerHTML = '';
        const mainLine = document.createElement('div');
        mainLine.className = 'fw-semibold';
        mainLine.textContent = msg;
        alertBox.appendChild(mainLine);

        if (detailMsg && detailMsg !== msg) {
            const subLine = document.createElement('div');
            subLine.className = 'mt-1 opacity-75';
            subLine.textContent = 'Motivo: ' + detailMsg;
            alertBox.appendChild(subLine);
        }

        alertBox.classList.remove('d-none');
    };

    const hideAlert = () => alertBox.classList.add('d-none');

    const updateModalAttempts = (data = {}) => {
        const banner = document.getElementById('modalAttemptsBanner');
        const usedEl = document.getElementById('modalAttemptsUsed');
        const maxEl = document.getElementById('modalAttemptsMax');
        const remEl = document.getElementById('modalAttemptsRemaining');
        const exhaustedBox = document.getElementById('modalAttemptsExhaustedBox');
        const verifyForm = document.getElementById('verifyCodeForm');
        const verifyInfo = document.getElementById('modalVerifyInstructionsBox');
        const detailLink = document.getElementById('modalExhaustedOrderLink');

        const used = typeof data.attempts_used === 'number' ? data.attempts_used : 0;
        const max = typeof data.max_attempts === 'number' ? data.max_attempts : 3;
        const rem = typeof data.attempts_remaining === 'number' ? data.attempts_remaining : Math.max(0, max - used);

        if (usedEl) usedEl.textContent = String(used);
        if (maxEl) maxEl.textContent = String(max);
        if (remEl) remEl.textContent = String(rem);

        const exhausted = Boolean(data.attempts_exhausted || (typeof data.attempts_remaining === 'number' && data.attempts_remaining <= 0));
        if (exhausted) {
            if (banner) banner.className = 'badge badge-soft-danger font-mono-num';
            if (data.message && document.getElementById('modalExhaustedText')) {
                document.getElementById('modalExhaustedText').textContent = data.message;
            }
            if (detailLink) detailLink.href = data.detail_url || currentDetailUrl || '#';
            verifyForm?.classList.add('d-none');
            verifyInfo?.classList.add('d-none');
            exhaustedBox?.classList.remove('d-none');
            setVerifyControlsEnabled(false);
        } else {
            if (banner) banner.className = 'badge badge-soft-info font-mono-num';
            exhaustedBox?.classList.add('d-none');
            verifyInfo?.classList.remove('d-none');
            verifyForm?.classList.remove('d-none');
        }
    };

    const stopPolling = () => {
        if (statusPollTimer) {
            clearInterval(statusPollTimer);
            statusPollTimer = null;
        }
    };

    const clearErrorTimer = () => {
        if (errorAutoCloseTimer) {
            clearTimeout(errorAutoCloseTimer);
            errorAutoCloseTimer = null;
        }
    };

    const setVerifyControlsEnabled = (enabled) => {
        const submitBtn = document.getElementById('btnSubmitVerification');
        const fileInput = document.getElementById('receiptImageInput');
        const replaceBtn = document.getElementById('btnReplaceReceipt');
        const backBtn = document.getElementById('btnBackToPayment');
        if (submitBtn) {
            submitBtn.disabled = !enabled;
            submitBtn.innerHTML = enabled
                ? '<i class="bi bi-shield-check me-1"></i> Verificar pago'
                : '<span class="spinner-border spinner-border-sm me-1"></span> Verificando pago...';
        }
        if (fileInput) {
            fileInput.disabled = !enabled;
        }
        if (replaceBtn) {
            replaceBtn.disabled = !enabled;
        }
        if (backBtn) {
            backBtn.disabled = !enabled;
        }
    };

    const resetReceiptSelection = () => {
        const fileInput = document.getElementById('receiptImageInput');
        const infoBox = document.getElementById('receiptSelectedInfo');
        const previewBox = document.getElementById('receiptPreviewBox');
        const previewImg = document.getElementById('receiptPreviewImg');
        if (fileInput) fileInput.value = '';
        if (infoBox) infoBox.classList.add('d-none');
        if (previewBox) previewBox.classList.add('d-none');
        if (previewImg) previewImg.src = '';
    };

    const showVerifiedResult = (data) => {
        stopPolling();
        clearErrorTimer();
        hideAlert();
        stepPayment.classList.add('d-none');
        stepVerify.classList.add('d-none');
        stepError.classList.add('d-none');
        stepDone.classList.remove('d-none');

        document.getElementById('modalDoneIcon').className = 'bi bi-patch-check-fill text-success fs-1 d-block mb-2';
        document.getElementById('modalDoneTitle').textContent = 'Pago verificado correctamente';
        const badge = document.getElementById('modalDoneBadge');
        badge.className = 'badge badge-soft-success fw-semibold';
        badge.textContent = data.status || 'VERIFICADO';
        document.getElementById('modalDoneMessage').textContent =
            `Tu pago para el pedido ${data.order_number || ''} ha sido confirmado.`;
        document.getElementById('modalOrderDetailLink').href = data.detail_url || currentDetailUrl;
    };

    const showThreeSecondMessageAndReenable = (message, detailMessage = null, tone = 'error') => {
        stopPolling();
        clearErrorTimer();
        hideAlert();
        stepVerify.classList.add('d-none');
        stepDone.classList.add('d-none');
        stepError.classList.remove('d-none');

        const iconEl = document.getElementById('modalErrorIcon');
        const titleEl = document.getElementById('modalErrorTitle');
        const detailEl = document.getElementById('modalErrorDetail');
        if (tone === 'warning') {
            iconEl.className = 'bi bi-exclamation-triangle-fill text-warning fs-1 d-block mb-2';
            titleEl.className = 'fw-bold text-warning mb-2';
        } else {
            iconEl.className = 'bi bi-x-circle-fill text-danger fs-1 d-block mb-2';
            titleEl.className = 'fw-bold text-danger mb-2';
        }
        titleEl.textContent = message;

        if (detailEl) {
            if (detailMessage && detailMessage !== message) {
                detailEl.textContent = 'Motivo: ' + detailMessage;
                detailEl.classList.remove('d-none');
            } else {
                detailEl.textContent = '';
                detailEl.classList.add('d-none');
            }
        }

        errorAutoCloseTimer = setTimeout(() => {
            stepError.classList.add('d-none');
            stepVerify.classList.remove('d-none');
            showAlert(tone, message, detailMessage);
            setVerifyControlsEnabled(true);
        }, 3000);
    };

    const handleVerificationPayload = (data) => {
        updateModalAttempts(data);

        if (data.verified || data.status === 'VERIFICADO' || data.outcome === 'verified') {
            showVerifiedResult(data);
            return;
        }

        if (data.attempts_exhausted || (typeof data.attempts_remaining === 'number' && data.attempts_remaining <= 0)) {
            stopPolling();
            clearErrorTimer();
            stepError.classList.add('d-none');
            stepDone.classList.add('d-none');
            stepVerify.classList.remove('d-none');
            showAlert('error', data.message || 'Has agotado los 3 intentos de verificación disponibles para este pedido. Ya no puedes enviar más comprobantes.', data.outcome_message || null);

            if (cancelledNotifModal) {
                const detailLink = document.getElementById('cancelledModalDetailLink');
                if (detailLink) detailLink.href = data.detail_url || currentDetailUrl || '#';
                suppressReloadOnHide = true;
                modal.hide();
                cancelledNotifModal.show();
            }
            return;
        }

        if (data.outcome === 'api_error' || data.connection_error) {
            showAlert('warning', data.message || 'No se pudo consultar Binance. Inténtalo nuevamente', data.outcome_message || null);
            setVerifyControlsEnabled(true);
            return;
        }

        if (data.outcome === 'no_payments' || data.outcome === 'unconfirmed' || data.outcome === 'unidentified') {
            showThreeSecondMessageAndReenable(data.message || 'Verificación no exitosa.', data.outcome_message || null, 'warning');
            return;
        }

        showThreeSecondMessageAndReenable(data.message || 'Verificación no exitosa.', data.outcome_message || null, 'error');
    };

    const startStatusPolling = () => {
        if (!currentStatusUrl) return;
        stopPolling();
        statusPollTimer = setInterval(async () => {
            try {
                const resp = await fetch(currentStatusUrl, {
                    headers: { 'Accept': 'application/json' }
                });
                if (!resp.ok) return;
                const state = await resp.json();
                if (state.status === 'VERIFICANDO') return;

                stopPolling();
                handleVerificationPayload(state);
            } catch (_) {
                // Continuar en el siguiente ciclo
            }
        }, 1200);
    };

    payBtn.addEventListener('click', async () => {
        payBtn.disabled = true;
        payBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Preparando pago...';

        try {
            const resp = await fetch(@json(route('compras.checkout')), {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({})
            });

            const data = await resp.json();
            if (!resp.ok) {
                alert(data.message || 'No se pudieron cargar los datos de pago.');
                return;
            }

            const order = data.order;
            const cfg = data.payment_config;
            currentCheckoutToken = order.checkout_token || '';
            currentSubmitUrl = order.submit_url;
            currentStatusUrl = order.status_url || '';
            currentDetailUrl = order.detail_url || '';
            modalCreatedOrder = Boolean(order.id);

            stopPolling();
            clearErrorTimer();
            hideAlert();
            updateModalAttempts({ attempts_used: 0, max_attempts: 3, attempts_remaining: 3, attempts_exhausted: false });
            setVerifyControlsEnabled(true);
            resetReceiptSelection();
            document.getElementById('modalTitle').textContent = 'Detalles de la compra';
            stepPayment.classList.remove('d-none');
            stepVerify.classList.add('d-none');
            stepError.classList.add('d-none');
            stepDone.classList.add('d-none');

            document.getElementById('modalOrderNumber').textContent = order.id
                ? ('Pedido: ' + order.order_number)
                : 'Compra por confirmar tras verificar comprobante';
            document.getElementById('modalTotalUsdt').textContent = order.total_usdt + ' USDT';

            const tbody = document.getElementById('modalSummaryBody');
            tbody.innerHTML = '';
            order.items.forEach(item => {
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td class="small text-white"></td>
                    <td class="text-center font-mono-num small"></td>
                    <td class="text-end font-mono-num small"></td>
                    <td class="text-end font-mono-num small text-warning"></td>
                `;
                tr.children[0].textContent = item.product_name;
                tr.children[1].textContent = item.quantity;
                tr.children[2].textContent = item.unit_price_usdt + ' USDT';
                tr.children[3].textContent = item.subtotal_usdt + ' USDT';
                tbody.appendChild(tr);
            });

            const instEl = document.getElementById('modalInstructions');
            if (cfg.instructions) {
                instEl.textContent = cfg.instructions;
                instEl.classList.remove('d-none');
            } else {
                instEl.classList.add('d-none');
            }

            const qrContainer = document.getElementById('modalQrContainer');
            if (cfg.has_qr && cfg.qr_url) {
                qrContainer.innerHTML = `<img src="${cfg.qr_url}" alt="QR Binance Pay" class="img-fluid rounded bg-white p-2" style="max-height: 210px;">`;
            } else {
                qrContainer.innerHTML = `<div class="alert border-0 small mb-0" style="background: rgba(245,158,11,0.12); color: #fbbf24;">El administrador aún no ha configurado la imagen QR de Binance Pay.</div>`;
            }

            const payIdContainer = document.getElementById('modalPayIdContainer');
            if (cfg.has_pay_id && cfg.binance_pay_id) {
                payIdContainer.innerHTML = `
                    <div class="d-flex align-items-center justify-content-between gap-2 px-3 py-2 rounded border border-secondary" style="background: #0b0e11;">
                        <span id="binancePayIdDisplay" class="font-mono-num fw-bold fs-5 text-warning user-select-all text-break"></span>
                        <button type="button" id="btnCopyPayId" class="btn btn-dark-outline btn-sm text-nowrap" title="Copiar identificador Binance">
                            <i class="bi bi-clipboard me-1"></i> Copiar
                        </button>
                    </div>
                    <div id="copyFeedback" class="small text-success mt-2 d-none">
                        <i class="bi bi-check-circle me-1"></i>Identificador copiado al portapapeles.
                    </div>
                `;
                const idDisplay = document.getElementById('binancePayIdDisplay');
                const copyBtn = document.getElementById('btnCopyPayId');
                const copyFeedback = document.getElementById('copyFeedback');
                idDisplay.textContent = cfg.binance_pay_id;

                let copyTimer = null;
                copyBtn.addEventListener('click', async () => {
                    const valueToCopy = String(cfg.binance_pay_id || '');
                    let copied = false;
                    try {
                        if (navigator.clipboard?.writeText) {
                            await navigator.clipboard.writeText(valueToCopy);
                            copied = true;
                        }
                    } catch (_) {}

                    if (!copied && window.getSelection && document.createRange) {
                        const range = document.createRange();
                        range.selectNodeContents(idDisplay);
                        const selection = window.getSelection();
                        selection?.removeAllRanges();
                        selection?.addRange(range);
                        try {
                            document.execCommand('copy');
                        } catch (_) {}
                        selection?.removeAllRanges();
                    }

                    copyBtn.innerHTML = '<i class="bi bi-check2 me-1"></i> Copiado';
                    copyFeedback.classList.remove('d-none');
                    if (copyTimer) clearTimeout(copyTimer);
                    copyTimer = setTimeout(() => {
                        copyBtn.innerHTML = '<i class="bi bi-clipboard me-1"></i> Copiar';
                        copyFeedback.classList.add('d-none');
                    }, 2500);
                });
            } else {
                payIdContainer.innerHTML = `<div class="alert border-0 small mb-0" style="background: rgba(245,158,11,0.12); color: #fbbf24;">El administrador aún no ha configurado el identificador numérico de Binance Pay.</div>`;
            }

            modal.show();
        } catch (err) {
            alert('Error de conexión al preparar los datos de pago.');
        } finally {
            payBtn.disabled = false;
            payBtn.innerHTML = '<i class="bi bi-qr-code-scan me-1"></i> Pagar';
        }
    });

    document.getElementById('btnAlreadyPaid')?.addEventListener('click', () => {
        hideAlert();
        document.getElementById('modalTitle').textContent = 'Verificación de la compra';
        stepPayment.classList.add('d-none');
        stepVerify.classList.remove('d-none');
    });

    document.getElementById('btnBackToPayment')?.addEventListener('click', () => {
        hideAlert();
        document.getElementById('modalTitle').textContent = 'Detalles de la compra';
        stepVerify.classList.add('d-none');
        stepPayment.classList.remove('d-none');
    });

    const receiptInputEl = document.getElementById('receiptImageInput');
    receiptInputEl?.addEventListener('change', () => {
        hideAlert();
        const file = receiptInputEl.files?.[0];
        const infoBox = document.getElementById('receiptSelectedInfo');
        const nameEl = document.getElementById('receiptFileName');
        const previewBox = document.getElementById('receiptPreviewBox');
        const previewImg = document.getElementById('receiptPreviewImg');

        if (!file) {
            resetReceiptSelection();
            return;
        }

        const allowedTypes = ['image/jpeg', 'image/png'];
        if (!allowedTypes.includes(file.type) && !/\.(jpe?g|png)$/i.test(file.name)) {
            resetReceiptSelection();
            showAlert('error', 'Formato no admitido. Sube una imagen JPG, JPEG o PNG.');
            return;
        }

        if (nameEl) nameEl.textContent = file.name;
        if (infoBox) infoBox.classList.remove('d-none');

        const reader = new FileReader();
        reader.onload = (ev) => {
            if (previewImg && ev.target?.result) {
                previewImg.src = ev.target.result;
                previewBox?.classList.remove('d-none');
            }
        };
        reader.readAsDataURL(file);
    });

    document.getElementById('btnReplaceReceipt')?.addEventListener('click', () => {
        receiptInputEl?.click();
    });

    let isSubmittingVerification = false;
    document.getElementById('verifyCodeForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (isSubmittingVerification) return;
        hideAlert();

        const file = receiptInputEl?.files?.[0];
        if (!file) {
            showAlert('error', 'Selecciona una captura de pantalla del comprobante antes de continuar.');
            return;
        }

        isSubmittingVerification = true;
        setVerifyControlsEnabled(false);
        showAlert('warning', 'Procesando comprobante OCR y verificando pago con Binance...');

        try {
            const formData = new FormData();
            formData.append('receipt_image', file);
            if (currentCheckoutToken) {
                formData.append('checkout_token', currentCheckoutToken);
            }

            const resp = await fetch(currentSubmitUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: formData
            });

            const data = await resp.json();

            if (data.order_id && data.submit_url) {
                modalCreatedOrder = true;
                currentSubmitUrl = data.submit_url;
                currentStatusUrl = data.status_url || currentStatusUrl;
                currentDetailUrl = data.detail_url || currentDetailUrl;
                if (data.order_number) {
                    document.getElementById('modalOrderNumber').textContent = 'Pedido: ' + data.order_number;
                }
            }

            if (resp.status === 409 && data.busy) {
                startStatusPolling();
                return;
            }

            if (!resp.ok) {
                updateModalAttempts(data);
                if (data.attempts_exhausted) {
                    showAlert('error', data.message || 'Has agotado los 3 intentos de verificación disponibles para este pedido. Ya no puedes enviar más comprobantes.');
                    return;
                }
                const msg = data.errors?.receipt_image?.[0] || data.message || 'No se pudo procesar el comprobante.';
                showAlert('error', msg);
                setVerifyControlsEnabled(true);
                return;
            }

            if (data.status === 'VERIFICANDO') {
                startStatusPolling();
                return;
            }

            handleVerificationPayload(data);
        } catch (_) {
            showAlert('warning', 'No se pudo consultar Binance. Inténtalo nuevamente');
            setVerifyControlsEnabled(true);
        } finally {
            isSubmittingVerification = false;
        }
    });

    modalEl.addEventListener('hidden.bs.modal', () => {
        stopPolling();
        clearErrorTimer();
        if (suppressReloadOnHide) {
            suppressReloadOnHide = false;
            return;
        }
        if (modalCreatedOrder) {
            window.location.reload();
        }
    });

    cancelledNotifEl?.addEventListener('hidden.bs.modal', () => {
        if (modalCreatedOrder) {
            window.location.reload();
        }
    });
});
</script>
@endpush
