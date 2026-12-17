@extends('layouts.admin')

@section('title', 'Binance Transf')
@section('page-title', 'Historial de Cuenta')
@section('page-subtitle', 'Movimientos reales obtenidos directamente desde GET https://api.binance.com/sapi/v1/pay/transactions')

@section('page-actions')
    @can('sync.run')
        <form method="POST" action="{{ route('admin.pay.sync') }}" id="syncPayForm" class="d-inline">
            @csrf
            <button type="submit" id="syncPayBtn" class="btn btn-binance btn-sm">
                <i class="bi bi-arrow-repeat me-1"></i> Sincronizar desde Binance
            </button>
        </form>
    @endcan
@endsection

@section('content')
    <div
        data-live-channel="{{ \App\Services\LiveUpdates\AdminLiveStateService::CHANNEL_PAY_INDEX }}"
        data-live-url="{{ route('admin.live-updates.snapshot') }}"
        data-live-version="{{ app(\App\Services\LiveUpdates\AdminLiveStateService::class)->versionForChannel(auth()->user(), \App\Services\LiveUpdates\AdminLiveStateService::CHANNEL_PAY_INDEX) }}"
    >
    <x-admin.connection-notice :connection="$connection" module-name="Binance Pay" />

    @if ($connection && $connection->environment === 'testnet')
        <div class="alert border-0 small mb-4" style="background: rgba(245,158,11,0.14); color: #fbbf24;">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            La conexión actual está en entorno <strong>Testnet</strong>. El endpoint <code>GET /sapi/v1/pay/transactions</code> solo está disponible en entorno <strong>Production</strong> según la documentación oficial de Binance.
        </div>
    @endif

    @if ($lastPaySync && $lastPaySync->status === 'failed' && ! session('error'))
        <div class="bn-card p-3 mb-4" style="border-color: rgba(246,70,93,0.45) !important; background: rgba(246,70,93,0.07);">
            <div class="small fw-semibold text-danger">
                <i class="bi bi-exclamation-octagon me-1"></i>Última sincronización de Binance Pay rechazada ({{ $lastPaySync->started_at?->format('Y-m-d H:i:s') }})
            </div>
            <div class="small text-secondary mt-1">{{ $lastPaySync->error_message }}</div>
        </div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <x-admin.stat-card label="Total movimientos Pay" :value="number_format($summary['total_count'])" value-id="payTotalCount" sub="Almacenados en MySQL" icon="bi-qr-code-scan" tone="yellow" />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card label="Recibidos (IN)" :value="number_format($summary['in_count'])" value-id="payInCount" sub="Importe positivo" icon="bi-arrow-down-left-circle" tone="green" />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card label="Enviados (OUT)" :value="number_format($summary['out_count'])" value-id="payOutCount" sub="Importe negativo" icon="bi-arrow-up-right-circle" tone="red" />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card
                label="Última consulta Pay"
                :value="$lastPaySync ? strtoupper($lastPaySync->status) : 'SIN CONSULTAS'"
                value-id="payLastSyncStatus"
                :sub="$lastPaySync?->finished_at ? $lastPaySync->finished_at->format('d/m/Y H:i:s') . ' (' . $lastPaySync->records_found . ' reg.)' : 'Pulsa Sincronizar desde Binance'"
                sub-id="payLastSyncSub"
                icon="bi-clock-history"
                :tone="$lastPaySync?->status === 'success' ? 'green' : ($lastPaySync?->status === 'failed' ? 'red' : 'blue')"
            />
        </div>
    </div>

    <x-admin.table-filters
        :action="route('admin.pay.index')"
        :filter-options="$filterOptions"
        :export-csv-url="route('admin.pay.export.csv')"
    >
        <x-slot:extra>
            <div class="col-6 col-md-2">
                <label class="form-label">Tipo operación</label>
                <select name="order_type" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    @foreach ($orderTypes as $ot)
                        <option value="{{ $ot }}" {{ request('order_type') === $ot ? 'selected' : '' }}>{{ $ot }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-1">
                <label class="form-label">Flujo</label>
                <select name="direction" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    <option value="IN" {{ request('direction') === 'IN' ? 'selected' : '' }}>IN (+)</option>
                    <option value="OUT" {{ request('direction') === 'OUT' ? 'selected' : '' }}>OUT (-)</option>
                </select>
            </div>
        </x-slot:extra>
    </x-admin.table-filters>

    <x-admin.data-table title="Transacciones reales de Binance" tbody-id="payTableBody" footer-id="payTableFooter">
        <x-slot:head>
            <tr>
                <th>Fecha y hora</th>
                <th>Tipo</th>
                <th>Remitente</th>
                <th>Destinatario</th>
                <th class="text-end">Importe</th>
                <th>Moneda</th>
                <th>Estado</th>
                <th>Order ID / transactionId</th>
                <th>Info adicional</th>
                <th class="text-end">Detalle</th>
            </tr>
        </x-slot:head>
        @include('admin.pay.partials.table-rows', ['transactions' => $transactions])
        <x-slot:footer>
            <x-admin.pagination :paginator="$transactions" />
        </x-slot:footer>
    </x-admin.data-table>
    </div>
@endsection

@push('scripts')
<script>
document.getElementById('syncPayForm')?.addEventListener('submit', () => {
    const btn = document.getElementById('syncPayBtn');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Consultando Binance...';
    }
});
</script>
@endpush
