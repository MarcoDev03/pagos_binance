@props(['connection' => null, 'moduleName' => 'este módulo'])

@if (! $connection || ! $connection->hasCredentials())
    <div class="bn-card p-3 mb-4 border-warning" style="border-color: rgba(252,213,53,0.4) !important; background: rgba(252,213,53,0.06);">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-exclamation-diamond-fill text-warning fs-5"></i>
                <div>
                    <div class="fw-semibold text-white">Conexión Binance pendiente de configuración</div>
                    <div class="small text-secondary">Configura credenciales de solo lectura para sincronizar datos reales de {{ $moduleName }}. No se muestran datos simulados.</div>
                </div>
            </div>
            @can('binance.configure')
                <a href="{{ route('admin.binance.configuration') }}" class="btn btn-binance btn-sm">
                    <i class="bi bi-key me-1"></i> Configurar API
                </a>
            @endcan
        </div>
    </div>
@elseif ($connection->connection_status === 'error')
    <div class="bn-card p-3 mb-4" style="border-color: rgba(246,70,93,0.45) !important; background: rgba(246,70,93,0.07);">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <div class="fw-semibold text-danger"><i class="bi bi-wifi-off me-1"></i>Error en la última conexión con Binance</div>
                <div class="small text-secondary">{{ $connection->last_error ?: 'Verifica las credenciales y restricciones IP en Configuración API.' }}</div>
            </div>
            @can('binance.configure')
                <a href="{{ route('admin.binance.configuration') }}" class="btn btn-dark-outline btn-sm">Revisar conexión</a>
            @endcan
        </div>
    </div>
@endif
