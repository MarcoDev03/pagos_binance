@extends('layouts.admin')

@section('title', 'Sincronización Binance')
@section('page-title', 'Sincronización de Pagos Binance')
@section('page-subtitle', 'Consulta movimientos recibidos y ejecuta la verificación automática de pedidos')

@section('page-actions')
    <button type="button" class="btn btn-dark-outline btn-sm" id="refreshSyncStatusBtn">
        <i class="bi bi-arrow-clockwise me-1"></i> Actualizar estado
    </button>
    <a href="{{ route('admin.payment-settings.index') }}" class="btn btn-dark-outline btn-sm">
        <i class="bi bi-qr-code-scan me-1"></i> Configuración de pagos
    </a>
@endsection

@section('content')
    <div class="row g-4 mb-4">
        <div class="col-12 col-xl-8">
            <div class="bn-card h-100">
                <div class="bn-card-header">
                    <div>
                        <h2 class="bn-card-title">Ejecutar sincronización con Binance</h2>
                        <small class="text-secondary">
                            Sincroniza transferencias internas y pagos recibidos para conciliar pedidos de la tienda.
                        </small>
                    </div>
                </div>
                <div class="bn-card-body">
                    <form method="POST" action="{{ route('admin.synchronization.run') }}">
                        @csrf
                        <div class="row g-3 mb-3">
                            <div class="col-md-5">
                                <label class="form-label">Conexión Binance</label>
                                <select name="connection_id" class="form-select" required>
                                    @forelse ($connections as $conn)
                                        <option value="{{ $conn->id }}" {{ $conn->enabled ? 'selected' : '' }}>
                                            {{ $conn->name }} ({{ strtoupper($conn->environment) }})
                                        </option>
                                    @empty
                                        <option value="">Sin conexiones registradas</option>
                                    @endforelse
                                </select>
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label">Desde (opcional)</label>
                                <input type="date" name="date_from" class="form-control">
                            </div>
                            <div class="col-6 col-md-4">
                                <label class="form-label">Hasta (opcional)</label>
                                <input type="date" name="date_to" class="form-control">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Módulos de pagos a sincronizar</label>
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <div class="form-check p-2 rounded border border-secondary" style="background: #12161c;">
                                        <input class="form-check-input ms-1 me-2" type="checkbox" name="modules[]" value="binance_internal" id="mod_binance_internal" checked>
                                        <label class="form-check-label text-white fw-semibold" for="mod_binance_internal">
                                            Transferencias internas (Binance ID)
                                        </label>
                                        <div class="small text-secondary ps-4">GET /sapi/v1/capital/deposit/hisrec</div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-check p-2 rounded border border-secondary" style="background: #12161c;">
                                        <input class="form-check-input ms-1 me-2" type="checkbox" name="modules[]" value="pay" id="mod_pay" checked>
                                        <label class="form-check-label text-white fw-semibold" for="mod_pay">
                                            Pagos recibidos y verificación automática
                                        </label>
                                        <div class="small text-secondary ps-4">GET /sapi/v1/pay/transactions + pedidos</div>
                                    </div>
                                </div>
                            </div>

                            <div class="mt-2">
                                <a class="small text-secondary text-decoration-none" data-bs-toggle="collapse" href="#legacySyncModules" role="button" aria-expanded="false">
                                    <i class="bi bi-chevron-down me-1"></i> Opciones avanzadas de cuenta (balances y módulos secundarios)
                                </a>
                                <div class="collapse mt-2" id="legacySyncModules">
                                    <div class="d-flex flex-wrap gap-3 p-2 rounded border border-secondary" style="background: #12161c;">
                                        @foreach (['balances' => 'Saldos Spot', 'wallet' => 'Billetera', 'p2p' => 'P2P', 'spot' => 'Spot'] as $key => $label)
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="modules[]" value="{{ $key }}" id="mod_{{ $key }}">
                                                <label class="form-check-label small" for="mod_{{ $key }}">{{ $label }}</label>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3 align-items-end">
                            <div class="col-md-5">
                                <label class="form-label">Modo de ejecución</label>
                                <select name="execution_mode" class="form-select">
                                    <option value="sync" selected>Síncrono inmediato (ver resultados ahora)</option>
                                    <option value="queue">En cola (Queue Worker)</option>
                                </select>
                            </div>
                            <div class="col-md-7 text-md-end">
                                @can('sync.run')
                                    <button type="submit" class="btn btn-binance" @if ($connections->isEmpty()) disabled @endif>
                                        <i class="bi bi-play-fill me-1"></i> Sincronizar ahora
                                    </button>
                                @endcan
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="bn-card h-100">
                <div class="bn-card-header">
                    <h2 class="bn-card-title">Estado del servicio</h2>
                </div>
                <div class="bn-card-body small">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary">Sincronización automática</span>
                        <span class="badge {{ $autoSyncEnabled ? 'badge-soft-green' : 'badge-soft-red' }}">
                            {{ $autoSyncEnabled ? 'ACTIVA' : 'PAUSADA' }}
                        </span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary">Trabajos pendientes en cola</span>
                        <span class="font-mono-num fw-bold text-warning">{{ $pendingJobsCount }}</span>
                    </div>
                    <div class="d-flex justify-content-between mb-3">
                        <span class="text-secondary">Último registro</span>
                        <span class="font-mono-num text-secondary">
                            {{ $syncLogs->first()?->started_at?->format('Y-m-d H:i') ?? 'Sin historial' }}
                        </span>
                    </div>
                    <div class="p-3 rounded border border-secondary text-secondary" style="background: #12161c;">
                        <div class="text-white fw-semibold mb-1"><i class="bi bi-info-circle text-warning me-1"></i>Nota técnica API Binance</div>
                        Binance reporta las transferencias internas por Binance ID en <code>/sapi/v1/pay/transactions</code> y movimientos de depósito en <code>/sapi/v1/capital/deposit/hisrec</code> según el canal usado por el remitente.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="bn-card mb-4">
        <div class="bn-card-body py-3">
            <form method="GET" action="{{ route('admin.synchronization.index') }}" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">Módulo</label>
                    <select name="module" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach (['binance_internal', 'pay', 'balances', 'wallet', 'p2p', 'spot'] as $m)
                            <option value="{{ $m }}" {{ request('module') === $m ? 'selected' : '' }}>{{ strtoupper($m) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Estado</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        <option value="SUCCESS" {{ request('status') === 'SUCCESS' ? 'selected' : '' }}>SUCCESS</option>
                        <option value="FAILED" {{ request('status') === 'FAILED' ? 'selected' : '' }}>FAILED</option>
                        <option value="RUNNING" {{ request('status') === 'RUNNING' ? 'selected' : '' }}>RUNNING</option>
                    </select>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-binance btn-sm">Filtrar</button>
                    <a href="{{ route('admin.synchronization.index') }}" class="btn btn-dark-outline btn-sm">Limpiar</a>
                </div>
            </form>
        </div>
    </div>

    <x-admin.data-table title="Historial de sincronizaciones">
        <x-slot:head>
            <tr>
                <th>ID</th>
                <th>Conexión</th>
                <th>Módulo</th>
                <th>Inicio</th>
                <th>Fin</th>
                <th class="text-end">Encontrados</th>
                <th class="text-end">Insertados</th>
                <th class="text-end">Actualizados</th>
                <th>Estado</th>
                <th>Observación / Error</th>
            </tr>
        </x-slot:head>
        @forelse ($syncLogs as $log)
            <tr>
                <td class="font-mono-num small">#{{ $log->id }}</td>
                <td class="small">{{ $log->binanceConnection?->name }}</td>
                <td><span class="badge badge-soft-yellow text-uppercase">{{ $log->module }}</span></td>
                <td class="font-mono-num small text-secondary">{{ $log->started_at?->format('Y-m-d H:i:s') }}</td>
                <td class="font-mono-num small text-secondary">{{ $log->finished_at?->format('H:i:s') ?? '-' }}</td>
                <td class="text-end font-mono-num">{{ $log->records_found }}</td>
                <td class="text-end font-mono-num text-success">{{ $log->records_inserted }}</td>
                <td class="text-end font-mono-num text-info">{{ $log->records_updated }}</td>
                <td><x-admin.status-badge :status="$log->status" /></td>
                <td class="small text-danger text-break" style="max-width: 280px;">{{ $log->error_message ?: '-' }}</td>
            </tr>
        @empty
            <x-admin.empty-state colspan="10" title="Sin sincronizaciones previas" message="Lanza una sincronización manual para consultar los movimientos recientes de Binance." />
        @endforelse
        <x-slot:footer>
            <x-admin.pagination :paginator="$syncLogs" />
        </x-slot:footer>
    </x-admin.data-table>
@endsection

@push('scripts')
<script>
document.getElementById('refreshSyncStatusBtn')?.addEventListener('click', () => {
    window.location.reload();
});
</script>
@endpush
