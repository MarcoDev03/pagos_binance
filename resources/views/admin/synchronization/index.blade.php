@extends('layouts.admin')

@section('title', 'Sincronización')
@section('page-title', 'Centro de Sincronización Binance')
@section('page-subtitle', 'Ejecución manual, encolado en segundo plano y monitoreo de sincronizaciones programadas')

@section('content')
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4">
            <x-admin.stat-card label="Jobs en cola" :value="(string) $pendingJobsCount" sub="Pendientes en driver database" icon="bi-stack" tone="blue" />
        </div>
        <div class="col-6 col-md-4">
            <x-admin.stat-card label="Sincronización automática" :value="$autoSyncEnabled ? 'ACTIVA' : 'PAUSADA'" sub="Laravel Scheduler (cada 15-30 min)" icon="bi-clock-history" :tone="$autoSyncEnabled ? 'green' : 'amber'" />
        </div>
        <div class="col-12 col-md-4">
            <x-admin.stat-card label="Último estado" :value="strtoupper($syncLogs->first()?->status ?? 'SIN EJECUCIONES')" :sub="$syncLogs->first()?->started_at?->format('Y-m-d H:i:s') ?? 'N/A'" icon="bi-arrow-repeat" tone="yellow" />
        </div>
    </div>

    @can('sync.run')
        <div class="bn-card mb-4">
            <div class="bn-card-header">
                <h2 class="bn-card-title">Lanzar sincronización manual</h2>
                <span class="badge badge-soft-muted">Previene duplicados y bloqueos concurrentes</span>
            </div>
            <div class="bn-card-body">
                <form method="POST" action="{{ route('admin.synchronization.run') }}" class="row g-3">
                    @csrf
                    <div class="col-md-4">
                        <label class="form-label">Conexión Binance</label>
                        <select name="connection_id" class="form-select" required>
                            @foreach ($connections as $conn)
                                <option value="{{ $conn->id }}">{{ $conn->name }} ({{ strtoupper($conn->environment) }} - {{ $conn->connection_status }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-6 col-md-2">
                        <label class="form-label">Desde (opcional)</label>
                        <input type="date" name="date_from" class="form-control">
                    </div>

                    <div class="col-6 col-md-2">
                        <label class="form-label">Hasta (opcional)</label>
                        <input type="date" name="date_to" class="form-control">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Modo de ejecución</label>
                        <select name="execution_mode" class="form-select">
                            <option value="queue">En segundo plano (Cola Laravel — No bloquea UI)</option>
                            <option value="sync">Ejecución inmediata (Síncrona — Ver resultado al instante)</option>
                        </select>
                    </div>

                    <div class="col-12">
                        <label class="form-label d-block">Seleccionar módulos a sincronizar</label>
                        <div class="row g-2">
                            @foreach ([
                                'balances' => 'Balances Spot (/api/v3/account)',
                                'pay' => 'Binance Pay (/sapi/v1/pay/transactions)',
                                'p2p' => 'P2P / C2C (/sapi/v1/c2c/...)',
                                'spot' => 'Trading Spot (/api/v3/allOrders)',
                                'wallet' => 'Billetera (Depósitos, Retiros, Transferencias)',
                            ] as $mod => $label)
                                <div class="col-12 col-md-4">
                                    <div class="form-check p-2 rounded border border-secondary">
                                        <input class="form-check-input ms-0 me-2" type="checkbox" name="modules[]" value="{{ $mod }}" id="sync_{{ $mod }}" checked>
                                        <label class="form-check-label small text-white" for="sync_{{ $mod }}">{{ $label }}</label>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="col-12 d-flex justify-content-end gap-2">
                        <button type="submit" class="btn btn-binance">
                            <i class="bi bi-play-fill me-1"></i> Ejecutar sincronización
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endcan

    <x-admin.data-table title="Historial de ejecuciones de sincronización">
        <x-slot:actions>
            <button type="button" id="refreshSyncStatusBtn" class="btn btn-dark-outline btn-sm">
                <i class="bi bi-arrow-clockwise me-1"></i> Actualizar estado
            </button>
        </x-slot:actions>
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
            <x-admin.empty-state colspan="10" title="Sin sincronizaciones previas" message="Lanza una sincronización manual o inicia el worker de colas y scheduler." />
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
