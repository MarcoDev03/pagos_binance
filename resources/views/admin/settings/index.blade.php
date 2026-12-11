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
                        <h2 class="bn-card-title text-warning"><i class="bi bi-qr-code me-2"></i>Configuración Binance Individual</h2>
                        <div class="small text-secondary">
                            Binance UID y código QR propios de <strong class="text-white">{{ auth()->user()?->email }}</strong>
                        </div>
                    </div>
                    @if ($activeConnection)
                        <x-admin.status-badge :status="$activeConnection->connection_status" />
                    @endif
                </div>
                <div class="bn-card-body">
                    <div class="p-2 px-3 rounded border border-secondary mb-3 d-flex justify-content-between align-items-center small" style="background: #12161c;">
                        <div>
                            <span class="text-secondary">Tu conexión API:</span>
                            <span class="text-white fw-semibold ms-1">{{ $activeConnection?->name ?? 'Sin conexión asignada' }}</span>
                        </div>
                        @can('binance.configure')
                            <a href="{{ route('admin.binance.configuration') }}" class="text-warning text-decoration-none">
                                <i class="bi bi-key me-1"></i> Conexión API
                            </a>
                        @endcan
                    </div>

                    <form method="POST" action="{{ route('admin.settings.binance-pay.update') }}" enctype="multipart/form-data" class="row g-3">
                        @csrf
                        @method('PUT')

                        <div class="col-12">
                            <label class="form-label">Binance UID (ID de usuario / Pay ID)</label>
                            <input type="text"
                                name="binance_pay_id"
                                inputmode="numeric"
                                pattern="[0-9]*"
                                value="{{ old('binance_pay_id', $paymentSetting?->binance_pay_id) }}"
                                class="form-control font-mono-num"
                                placeholder="Ej. 1299657204">
                            <div class="form-text text-secondary">
                                Identificador personal independiente para tus cobros y configuración. No modifica ni sustituye tu API Key ni Secret Key.
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Imagen de código QR Binance (PNG, JPG, WEBP · máx. 2 MB)</label>
                            <input type="file" name="qr_image" accept="image/png,image/jpeg,image/webp" class="form-control">
                        </div>

                        @if ($paymentSetting?->hasQrImage())
                            <div class="col-12">
                                <div class="p-3 rounded border border-secondary d-flex flex-wrap align-items-center justify-content-between gap-3" style="background: #12161c;">
                                    <div class="d-flex align-items-center gap-3">
                                        <img src="{{ route('admin.settings.binance-pay.qr', ['v' => $paymentSetting->updated_at?->timestamp ?? 1]) }}"
                                            alt="QR Binance configurado"
                                            class="rounded border border-secondary bg-white p-1"
                                            style="width: 110px; height: 110px; object-fit: contain;">
                                        <div class="small">
                                            <div class="fw-semibold text-white">Tu QR actual configurado</div>
                                            <div class="text-secondary">Al subir una nueva imagen se reemplazará únicamente tu QR.</div>
                                        </div>
                                    </div>
                                    <button type="submit"
                                        form="deleteQrForm"
                                        class="btn btn-outline-danger btn-sm"
                                        onclick="return confirm('¿Eliminar tu imagen QR actual de Binance?');">
                                        <i class="bi bi-trash me-1"></i> Eliminar QR
                                    </button>
                                </div>
                            </div>
                        @else
                            <div class="col-12">
                                <div class="small text-secondary border border-secondary rounded p-3" style="background: #12161c;">
                                    <i class="bi bi-image me-1"></i> Aún no has cargado una imagen de código QR para tu cuenta.
                                </div>
                            </div>
                        @endif

                        <div class="col-12">
                            <label class="form-label">Instrucciones adicionales para el comprador (opcional)</label>
                            <textarea name="instructions" rows="2" class="form-control" placeholder="Ej. Envía exactamente el total en USDT y conserva el Order ID o Transaction ID.">{{ old('instructions', $paymentSetting?->instructions) }}</textarea>
                        </div>

                        <div class="col-12 text-end">
                            <button type="submit" class="btn btn-binance">
                                <i class="bi bi-save me-1"></i> Guardar configuración Binance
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
