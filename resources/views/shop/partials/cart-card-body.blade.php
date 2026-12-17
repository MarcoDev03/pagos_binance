@if (! empty($cart['unavailable_items']))
    <div class="alert alert-danger py-2 px-3 small mb-3">
        <div class="fw-semibold mb-1">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            Uno o más productos seleccionados ya no están disponibles.
        </div>
        <div class="opacity-75">Retíralos del carrito para poder continuar con tu compra.</div>
    </div>

    <div class="d-grid gap-2 mb-3">
        @foreach ($cart['unavailable_items'] as $unavail)
            <div class="p-2 rounded border border-danger d-flex justify-content-between align-items-center gap-2" style="background: rgba(246,70,93,0.08);">
                <div>
                    <div class="small fw-semibold text-white">{{ $unavail['name'] }}</div>
                    <span class="badge badge-soft-danger" style="font-size: 0.72rem;">{{ $unavail['reason_label'] }}</span>
                    <span class="small text-secondary ms-1 font-mono-num">×{{ $unavail['quantity'] }}</span>
                </div>
                <form method="POST" action="{{ route('compras.cart.remove', $unavail['product_id']) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="Quitar producto no disponible">
                        Quitar
                    </button>
                </form>
            </div>
        @endforeach
    </div>
@endif

@if (! empty($cart['items']))
    <div class="d-grid gap-3 mb-3">
        @foreach ($cart['items'] as $item)
            @php $prod = $item['product']; @endphp
            <div class="p-2 rounded border border-secondary" style="background: #12161c;" data-cart-product-id="{{ $prod->id }}">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                    <div>
                        <div class="small fw-semibold text-white">{{ $prod->name }}</div>
                        <div class="font-mono-num text-secondary" style="font-size: 0.76rem;">
                            {{ rtrim(rtrim($item['unit_price'], '0'), '.') ?: '0' }} USDT c/u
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
                        <input type="number" name="quantity" value="{{ $item['quantity'] }}" min="0" max="999" class="form-control form-control-sm text-center font-mono-num" style="width: 68px;" data-cart-qty-input="{{ $prod->id }}">
                        <button type="submit" class="btn btn-dark-outline btn-sm py-1 px-2" title="Actualizar cantidad">
                            <i class="bi bi-check2"></i>
                        </button>
                    </form>
                    <div class="font-mono-num fw-semibold text-warning small">
                        Subtotal: {{ rtrim(rtrim($item['subtotal'], '0'), '.') ?: '0' }} USDT
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="border-top border-secondary pt-3 mb-3 d-flex justify-content-between align-items-center">
        <span class="text-secondary fw-semibold">Total a pagar</span>
        <span class="h5 mb-0 font-mono-num fw-bold text-warning">
            {{ rtrim(rtrim($cart['total_usdt'], '0'), '.') ?: '0' }} USDT
        </span>
    </div>

    <div class="d-grid gap-2">
        @if (! empty($cart['has_unavailable_items']))
            <button type="button" id="btnPayCheckout" class="btn btn-binance" disabled>
                <i class="bi bi-exclamation-octagon me-1"></i> Retira los productos no disponibles para pagar
            </button>
        @elseif ($paymentSetting && ! $paymentSetting->is_active)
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
@elseif (empty($cart['unavailable_items']))
    <div class="text-center py-4 text-secondary">
        <i class="bi bi-cart fs-2 d-block mb-2 opacity-75"></i>
        <div class="small">Tu carrito está vacío. Agrega productos del catálogo para continuar.</div>
    </div>
@else
    <form method="POST" action="{{ route('compras.cart.clear') }}" class="mt-2">
        @csrf
        <button type="submit" class="btn btn-dark-outline btn-sm w-100">Vaciar carrito</button>
    </form>
@endif
