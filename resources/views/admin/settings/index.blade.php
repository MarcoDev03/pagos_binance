@extends('layouts.admin')

@section('title', 'Ajustes Generales')
@section('page-title', 'Configuración General del Sistema')
@section('page-subtitle', 'Parámetros operativos del panel, sincronización automática, pares Spot y recepción de pagos Binance Pay')

@section('content')
    <div class="row g-4">
        <div class="col-12 col-xl-6">
            <div class="bn-card h-100">
                <div class="bn-card-header">
                    <h2 class="bn-card-title">Parámetros globales</h2>
                </div>
                <div class="bn-card-body">
                    <form method="POST" action="{{ route('admin.settings.update') }}" class="row g-3">
                        @csrf
                        @method('PUT')

                        <div class="col-md-6">
                            <label class="form-label">Nombre del sistema</label>
                            <input type="text" name="system_name" value="{{ old('system_name', $settings['system_name'] ?? 'Binance Ops Admin') }}" class="form-control" required>
                        </div>

                        <div class="col-md-6 d-flex align-items-end">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="auto_sync_enabled" value="1" id="autoSync"
                                    {{ old('auto_sync_enabled', ($settings['auto_sync_enabled'] ?? '1') === '1') ? 'checked' : '' }}>
                                <label class="form-check-label text-white" for="autoSync">Sincronización automática (Scheduler)</label>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Intervalo referencial de sincronización (minutos)</label>
                            <input type="number" name="sync_interval_minutes" min="5" max="1440" value="{{ old('sync_interval_minutes', $settings['sync_interval_minutes'] ?? '15') }}" class="form-control" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Ventana histórica inicial (días)</label>
                            <input type="number" name="sync_lookback_days" min="1" max="180" value="{{ old('sync_lookback_days', $settings['sync_lookback_days'] ?? '30') }}" class="form-control" required>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Pares Spot a consultar (separados por coma)</label>
                            <textarea name="spot_symbols" rows="3" class="form-control font-mono-num" required>{{ old('spot_symbols', $spotSymbolsText) }}</textarea>
                            <div class="form-text text-secondary">
                                Requerido porque <code>/api/v3/allOrders</code> y <code>/api/v3/myTrades</code> exigen un símbolo específico por petición.
                            </div>
                        </div>

                        <div class="col-12 text-end">
                            <button type="submit" class="btn btn-binance">Guardar ajustes</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-6">
            <div class="bn-card h-100">
                <div class="bn-card-header">
                    <div>
                        <h2 class="bn-card-title text-warning"><i class="bi bi-qr-code me-2"></i>Configuración de pagos Binance Pay</h2>
                        <div class="small text-secondary">QR e identificador numérico mostrados a los clientes en Compras</div>
                    </div>
                </div>
                <div class="bn-card-body">
                    <form method="POST" action="{{ route('admin.settings.binance-pay.update') }}" enctype="multipart/form-data" class="row g-3">
                        @csrf
                        @method('PUT')

                        <div class="col-12">
                            <label class="form-label">Identificador numérico de Binance Pay</label>
                            <input type="text"
                                name="binance_pay_id"
                                inputmode="numeric"
                                pattern="[0-9]*"
                                value="{{ old('binance_pay_id', $paymentSetting?->binance_pay_id) }}"
                                class="form-control font-mono-num"
                                placeholder="Ej. 1299657204">
                            <div class="form-text text-secondary">
                                Se usa para mostrar al cliente y validar que el destinatario (`receiverInfo.binanceId`) coincida con tu cuenta receptora. No es tu API Key ni Secret Key.
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Imagen de código QR Binance Pay (PNG, JPG, WEBP · máx. 2 MB)</label>
                            <input type="file" name="qr_image" accept="image/png,image/jpeg,image/webp" class="form-control">
                        </div>

                        @if ($paymentSetting?->hasQrImage())
                            <div class="col-12">
                                <div class="p-3 rounded border border-secondary d-flex flex-wrap align-items-center justify-content-between gap-3" style="background: #12161c;">
                                    <div class="d-flex align-items-center gap-3">
                                        <img src="{{ route('compras.qr-image', ['v' => $paymentSetting->updated_at?->timestamp ?? 1]) }}"
                                            alt="QR Binance Pay configurado"
                                            class="rounded border border-secondary bg-white p-1"
                                            style="width: 110px; height: 110px; object-fit: contain;">
                                        <div class="small">
                                            <div class="fw-semibold text-white">QR actualmente configurado</div>
                                            <div class="text-secondary">Al subir una nueva imagen se reemplazará automáticamente.</div>
                                        </div>
                                    </div>
                                    <button type="submit"
                                        form="deleteQrForm"
                                        class="btn btn-outline-danger btn-sm"
                                        onclick="return confirm('¿Eliminar la imagen QR actual de Binance Pay?');">
                                        <i class="bi bi-trash me-1"></i> Eliminar QR
                                    </button>
                                </div>
                            </div>
                        @else
                            <div class="col-12">
                                <div class="small text-secondary border border-secondary rounded p-3" style="background: #12161c;">
                                    <i class="bi bi-image me-1"></i> Aún no se ha subido ninguna imagen de código QR.
                                </div>
                            </div>
                        @endif

                        <div class="col-12">
                            <label class="form-label">Instrucciones adicionales para el comprador (opcional)</label>
                            <textarea name="instructions" rows="2" class="form-control" placeholder="Ej. Envía exactamente el total en USDT y conserva el Order ID o Transaction ID.">{{ old('instructions', $paymentSetting?->instructions) }}</textarea>
                        </div>

                        <div class="col-12 text-end">
                            <button type="submit" class="btn btn-binance">
                                <i class="bi bi-save me-1"></i> Guardar configuración Binance Pay
                            </button>
                        </div>
                    </form>

                    @if ($paymentSetting?->hasQrImage())
                        <form id="deleteQrForm" method="POST" action="{{ route('admin.settings.binance-pay.qr.delete') }}" class="d-none">
                            @csrf
                            @method('DELETE')
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
