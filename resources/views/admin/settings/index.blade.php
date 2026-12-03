@extends('layouts.admin')

@section('title', 'Ajustes Generales')
@section('page-title', 'Configuración General del Sistema')
@section('page-subtitle', 'Parámetros operativos del panel, sincronización automática y pares Spot')

@section('content')
    <div class="row">
        <div class="col-12 col-lg-8">
            <div class="bn-card">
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
                                <label class="form-check-label text-white" for="autoSync">Sincronización automática programada (Scheduler)</label>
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
    </div>
@endsection
