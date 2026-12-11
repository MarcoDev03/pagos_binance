@extends('layouts.admin')

@section('title', 'Configuración de Pagos')
@section('page-title', 'Configuración de Pagos con Binance')
@section('page-subtitle', 'Administra el método de cobro Binance (QR, Binance ID receptor, instrucciones y disponibilidad en tienda)')

@section('page-actions')
    @can('pay.view')
        <a href="{{ route('admin.pay.index') }}" class="btn btn-dark-outline btn-sm">
            <i class="bi bi-qr-code me-1"></i> Binance Pay
        </a>
    @endcan
    @can('binance.internal.view')
        <a href="{{ route('admin.binance.internal.index') }}" class="btn btn-dark-outline btn-sm">
            <i class="bi bi-currency-bitcoin me-1"></i> Binance
        </a>
    @endcan
    @can('binance.configure')
        <a href="{{ route('admin.binance.configuration') }}" class="btn btn-dark-outline btn-sm">
            <i class="bi bi-key me-1"></i> Conexión API
        </a>
    @endcan
@endsection

@section('content')
    @php
        $hasPayId = $paymentSetting && $paymentSetting->hasPayId();
        $hasQr = $paymentSetting && $paymentSetting->hasQrImage();
        $isActive = ! $paymentSetting || $paymentSetting->is_active;
    @endphp

    <div class="row g-4">
        <div class="col-12 col-xl-7">
            <div class="bn-card">
                <div class="bn-card-header">
                    <div>
                        <h2 class="bn-card-title">
                            <i class="bi bi-qr-code-scan text-warning me-2"></i>Método de Pago Binance (Tienda)
                        </h2>
                        <small class="text-secondary">
                            Estos datos se muestran a los clientes en el checkout de Compras y son independientes de tus credenciales API Key / Secret.
                        </small>
                    </div>
                    <x-admin.status-badge :status="$isActive ? 'ACTIVO' : 'INACTIVO'" />
                </div>
                <div class="bn-card-body">
                    <form method="POST" action="{{ route('admin.settings.binance-pay.update') }}" enctype="multipart/form-data">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="_redirect_to" value="payment_settings">
                        <input type="hidden" name="has_active_toggle" value="1">

                        <div class="p-3 rounded border border-secondary mb-4" style="background: #12161c;">
                            <div class="form-check form-switch mb-1">
                                <input class="form-check-input" type="checkbox" role="switch" name="is_active" value="1" id="paymentMethodActiveSwitch" {{ $isActive ? 'checked' : '' }}>
                                <label class="form-check-label fw-semibold text-white" for="paymentMethodActiveSwitch">
                                    Habilitar método de pago Binance en la tienda
                                </label>
                            </div>
                            <div class="small text-secondary">
                                Si lo desactivas, los clientes no podrán generar nuevos pedidos con Binance hasta que lo vuelvas a habilitar.
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Binance UID / Pay ID receptor ({{ auth()->user()?->email }})</label>
                            <input
                                type="text"
                                name="binance_pay_id"
                                value="{{ old('binance_pay_id', $paymentSetting?->binance_pay_id) }}"
                                class="form-control font-mono-num"
                                placeholder="Ej. 1299657204"
                                maxlength="120"
                            >
                            <div class="form-text text-secondary">
                                Identificador propio de tu cuenta Binance. Es independiente por administrador y no modifica tu API Key ni Secret Key.
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Imagen QR de pago Binance (PNG, JPG o WEBP, máx. 2 MB)</label>
                            <input type="file" name="qr_image" accept="image/png,image/jpeg,image/webp" class="form-control">
                            <div class="form-text text-secondary">
                                Sube o reemplaza el código QR oficial generado desde tu aplicación de Binance para que el cliente pueda escanearlo y pagar.
                            </div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label">Instrucciones de pago para el cliente</label>
                            <textarea
                                name="instructions"
                                rows="4"
                                class="form-control"
                                placeholder="Ej. Abre Binance, escanea el QR o transfiere al Binance ID indicado en USDT por el monto exacto del pedido. Luego copia el código/referencia de transferencia y envíalo en tu pedido para verificación."
                            >{{ old('instructions', $paymentSetting?->instructions) }}</textarea>
                        </div>

                        <div class="d-flex justify-content-end gap-2">
                            <button type="submit" class="btn btn-binance">
                                <i class="bi bi-save me-1"></i> Guardar configuración de pagos
                            </button>
                        </div>
                    </form>

                    @if ($hasQr)
                        <div class="border-top border-secondary mt-4 pt-3 d-flex justify-content-between align-items-center">
                            <span class="small text-secondary">¿Deseas retirar el QR actual de la vista de compra?</span>
                            <form method="POST" action="{{ route('admin.settings.binance-pay.qr.delete') }}" onsubmit="return confirm('¿Eliminar el código QR actual?');">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="_redirect_to" value="payment_settings">
                                <button type="submit" class="btn btn-outline-danger btn-sm">
                                    <i class="bi bi-trash me-1"></i> Eliminar QR actual
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-5">
            {{-- Vista previa de checkout --}}
            <div class="bn-card mb-4">
                <div class="bn-card-header">
                    <h2 class="bn-card-title"><i class="bi bi-eye text-warning me-2"></i>Vista previa para clientes</h2>
                </div>
                <div class="bn-card-body">
                    <div class="p-3 rounded border border-secondary text-center mb-3" style="background: #12161c;">
                        @if ($hasQr)
                            <img src="{{ route('admin.settings.binance-pay.qr', ['v' => $paymentSetting->updated_at?->timestamp ?? 1]) }}" alt="QR Binance" class="img-fluid rounded border border-secondary mb-3" style="max-height: 220px;">
                        @else
                            <div class="py-4 text-secondary">
                                <i class="bi bi-qr-code fs-1 d-block mb-2 opacity-75"></i>
                                <div class="small">Sin código QR cargado todavía</div>
                            </div>
                        @endif

                        <div class="small text-secondary">Binance UID / Pay ID</div>
                        <div class="h5 font-mono-num text-warning fw-bold mb-1">
                            {{ $hasPayId ? $paymentSetting->binance_pay_id : 'No configurado' }}
                        </div>
                    </div>

                    @if ($paymentSetting?->instructions)
                        <div class="small text-secondary mb-1">Instrucciones visibles en checkout:</div>
                        <div class="p-3 rounded border border-secondary small text-white" style="background: #12161c;">
                            {!! nl2br(e($paymentSetting->instructions)) !!}
                        </div>
                    @endif
                </div>
            </div>

            {{-- Estado de conexión API con Binance --}}
            <div class="bn-card">
                <div class="bn-card-header">
                    <h2 class="bn-card-title"><i class="bi bi-shield-check text-success me-2"></i>Estado de integración Binance</h2>
                </div>
                <div class="bn-card-body small">
                    @if ($activeConnection)
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-secondary">Conexión activa</span>
                            <span class="text-white fw-semibold">{{ $activeConnection->name }}</span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-secondary">Entorno</span>
                            @php $isTestnet = $activeConnection->environment === \App\Models\BinanceConnection::ENV_TESTNET; @endphp
                            <span class="badge {{ $isTestnet ? 'badge-soft-amber' : 'badge-soft-green' }}">
                                {{ strtoupper($activeConnection->environment) }}
                            </span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-secondary">Credenciales API</span>
                            <span class="badge {{ $activeConnection->hasCredentials() ? 'badge-soft-green' : 'badge-soft-red' }}">
                                {{ $activeConnection->hasCredentials() ? 'Configuradas' : 'Faltantes' }}
                            </span>
                        </div>
                        <div class="d-flex justify-content-between mb-3">
                            <span class="text-secondary">Última conexión API</span>
                            <span class="font-mono-num text-secondary">
                                {{ $activeConnection->last_connection_at?->format('Y-m-d H:i') ?? 'Pendiente' }}
                            </span>
                        </div>
                    @else
                        <div class="alert alert-warning py-2 px-3 mb-3">
                            No hay ninguna conexión API activa configurada para consultar pagos automáticamente.
                        </div>
                    @endif

                    <div class="d-flex flex-wrap gap-2">
                        @can('binance.configure')
                            <a href="{{ route('admin.binance.configuration') }}" class="btn btn-dark-outline btn-sm">
                                <i class="bi bi-sliders me-1"></i> Administrar conexión API
                            </a>
                        @endcan
                        @can('sync.run')
                            <a href="{{ route('admin.synchronization.index') }}" class="btn btn-binance btn-sm">
                                <i class="bi bi-arrow-repeat me-1"></i> Sincronizar pagos
                            </a>
                        @endcan
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
