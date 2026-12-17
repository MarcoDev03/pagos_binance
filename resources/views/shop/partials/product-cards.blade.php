@forelse ($products as $product)
    @php
        $imageUrl = $product->imageUrl();
        $isAvailable = (bool) ($product->is_available ?? true);
        $productHash = md5(json_encode([
            'id' => $product->id,
            'name' => $product->name,
            'description' => $product->description,
            'price_usdt' => (string) $product->price_usdt,
            'currency' => $product->currency ?: 'USDT',
            'is_available' => $isAvailable,
            'image_url' => $imageUrl,
        ]));
    @endphp
    <div class="col-12 col-md-6"
         data-product-id="{{ $product->id }}"
         data-product-hash="{{ $productHash }}"
         data-product-available="{{ $isAvailable ? '1' : '0' }}"
         data-image-src="{{ $imageUrl ?? '' }}">
        <div class="bn-card bn-card-hover h-100 d-flex flex-column overflow-hidden">
            <div class="shop-product-media">
                @if ($imageUrl)
                    <img src="{{ $imageUrl }}" alt="{{ $product->name }}">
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

                @if (! $isAvailable)
                    <div class="mb-2">
                        <x-admin.status-badge status="AGOTADO" />
                    </div>
                @endif

                <p class="small text-secondary flex-grow-1 mb-3">
                    {{ $product->description ?: 'Producto disponible para compra inmediata mediante Binance.' }}
                </p>

                @if ($isAvailable)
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
    <div class="col-12" id="shopEmptyCatalogCard">
        <div class="bn-card p-5 text-center text-secondary">
            <i class="bi bi-bag-x fs-1 d-block mb-2"></i>
            <div class="fw-semibold text-white">No hay productos activos disponibles</div>
            <div class="small mt-1">El administrador puede crear y activar productos desde Gestión de Tienda.</div>
        </div>
    </div>
@endforelse
