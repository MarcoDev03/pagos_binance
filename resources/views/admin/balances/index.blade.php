@extends('layouts.admin')

@section('title', 'Balances')
@section('page-title', 'Balances de Activos')
@section('page-subtitle', 'Últimas instantáneas de saldo disponible y bloqueado sincronizadas desde GET /api/v3/account')

@section('page-actions')
    <a href="{{ route('admin.balances.export.csv', request()->query()) }}" class="btn btn-dark-outline btn-sm">
        <i class="bi bi-filetype-csv me-1"></i> Exportar CSV
    </a>
    @can('sync.run')
        <form method="POST" action="{{ route('admin.balances.sync') }}" id="syncBalancesForm" class="d-inline">
            @csrf
            <button type="submit" id="syncBalancesBtn" class="btn btn-binance btn-sm">
                <i class="bi bi-arrow-repeat me-1"></i> Sincronizar con Binance
            </button>
        </form>
    @endcan
@endsection

@section('content')
    <x-admin.connection-notice :connection="$activeConnection" module-name="Balances Spot" />

    @if ($lastBalancesSync && $lastBalancesSync->status === 'failed' && ! session('error'))
        <div class="bn-card p-3 mb-4" style="border-color: rgba(246,70,93,0.45) !important; background: rgba(246,70,93,0.07);">
            <div class="small fw-semibold text-danger">
                <i class="bi bi-exclamation-octagon me-1"></i>Última sincronización de balances fallida ({{ $lastBalancesSync->started_at?->format('Y-m-d H:i:s') }})
            </div>
            <div class="small text-secondary mt-1">{{ $lastBalancesSync->error_message }}</div>
        </div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <x-admin.stat-card
                label="USDT Disponible (free)"
                :value="number_format((float) $usdtSummary['free'], 8) . ' USDT'"
                sub="GET /api/v3/account (Spot)"
                icon="bi-wallet2"
                tone="green"
            />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card
                label="USDT Bloqueado (locked)"
                :value="number_format((float) $usdtSummary['locked'], 8) . ' USDT'"
                sub="En órdenes / retención Spot"
                icon="bi-lock"
                tone="amber"
            />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card
                label="USDT Total (free + locked)"
                :value="number_format((float) $usdtSummary['total'], 8) . ' USDT'"
                :sub="$balances->total() . ' activo(s) en última foto'"
                icon="bi-safe2"
                tone="yellow"
            />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card
                label="Última sincronización"
                :value="$lastBalancesSync ? strtoupper($lastBalancesSync->status) : 'SIN CONSULTAS'"
                :sub="$lastBalancesSync?->finished_at ? $lastBalancesSync->finished_at->format('d/m/Y H:i:s') : 'Pulsa Sincronizar con Binance'"
                icon="bi-clock-history"
                :tone="$lastBalancesSync?->status === 'success' ? 'green' : ($lastBalancesSync?->status === 'failed' ? 'red' : 'blue')"
            />
        </div>
    </div>

    @if (! empty($walletBreakdown))
        <div class="bn-card mb-4">
            <div class="bn-card-header">
                <h2 class="bn-card-title">Distribución por billeteras de Binance (GET /sapi/v1/asset/wallet/balance)</h2>
                <span class="badge badge-soft-info">Valorado en USDT</span>
            </div>
            <div class="bn-card-body">
                <div class="row g-2">
                    @foreach ($walletBreakdown as $wb)
                        <div class="col-6 col-md-3 col-xl-2">
                            <div class="p-2 rounded border border-secondary h-100" style="background: #12161c;">
                                <div class="small text-secondary">{{ $wb['walletName'] ?? 'Wallet' }}</div>
                                <div class="font-mono-num fw-bold {{ (float) ($wb['balance'] ?? 0) > 0 ? 'text-success' : 'text-white' }}">
                                    {{ rtrim(rtrim(number_format((float) ($wb['balance'] ?? 0), 8, '.', ''), '0'), '.') ?: '0' }} USDT
                                </div>
                                <div class="text-muted" style="font-size: 0.7rem;">
                                    {{ ! empty($wb['activate']) ? 'Activa' : 'Inactiva' }}
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <div class="bn-card mb-4">
        <div class="bn-card-body">
            <form method="GET" action="{{ route('admin.balances.index') }}" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">Buscar activo</label>
                    <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Ej. USDT, BTC...">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Conexión</label>
                    <select name="connection_id" class="form-select form-select-sm">
                        <option value="">Todas las conexiones</option>
                        @foreach ($connections as $conn)
                            <option value="{{ $conn->id }}" {{ (int) request('connection_id') === $conn->id ? 'selected' : '' }}>{{ $conn->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-auto">
                    <button type="submit" class="btn btn-binance btn-sm">Filtrar</button>
                    <a href="{{ route('admin.balances.index') }}" class="btn btn-dark-outline btn-sm">Limpiar</a>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12 col-xl-7">
            <x-admin.data-table title="Saldos actuales (última instantánea por activo)">
                <x-slot:head>
                    <tr>
                        <th>Activo</th>
                        <th>Conexión</th>
                        <th class="text-end">Disponible</th>
                        <th class="text-end">Bloqueado</th>
                        <th class="text-end">Total</th>
                        <th>Instantánea</th>
                    </tr>
                </x-slot:head>
                @forelse ($balances as $bal)
                    <tr>
                        <td class="fw-bold text-warning">{{ $bal->asset?->symbol }}</td>
                        <td class="small text-secondary">{{ $bal->binanceConnection?->name }}</td>
                        <td class="text-end font-mono-num text-success">{{ number_format((float) $bal->free_balance, 8) }}</td>
                        <td class="text-end font-mono-num text-warning">{{ number_format((float) $bal->locked_balance, 8) }}</td>
                        <td class="text-end font-mono-num fw-semibold">{{ number_format((float) $bal->total_balance, 8) }}</td>
                        <td class="font-mono-num small text-secondary">{{ $bal->snapshot_at?->format('Y-m-d H:i') }}</td>
                    </tr>
                @empty
                    <x-admin.empty-state colspan="6" title="Sin balances sincronizados" message="Pulsa «Sincronizar con Binance» para consultar GET /api/v3/account." />
                @endforelse
                <x-slot:footer>
                    <x-admin.pagination :paginator="$balances" />
                </x-slot:footer>
            </x-admin.data-table>
        </div>

        <div class="col-12 col-xl-5">
            <x-admin.data-table title="Histórico reciente de instantáneas">
                <x-slot:head>
                    <tr>
                        <th>Activo</th>
                        <th class="text-end">Total</th>
                        <th>Fecha</th>
                    </tr>
                </x-slot:head>
                @forelse ($history as $item)
                    <tr>
                        <td class="fw-semibold">{{ $item->asset?->symbol }}</td>
                        <td class="text-end font-mono-num">{{ number_format((float) $item->total_balance, 8) }}</td>
                        <td class="font-mono-num small text-secondary">{{ $item->snapshot_at?->format('Y-m-d H:i') }}</td>
                    </tr>
                @empty
                    <x-admin.empty-state colspan="3" title="Sin historial" message="Aún no hay instantáneas registradas." />
                @endforelse
            </x-admin.data-table>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.getElementById('syncBalancesForm')?.addEventListener('submit', () => {
    const btn = document.getElementById('syncBalancesBtn');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Sincronizando...';
    }
});
</script>
@endpush
