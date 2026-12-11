@extends('layouts.admin')

@section('title', 'Binance — Transferencias internas')
@section('page-title', 'Binance — Transferencias internas')
@section('page-subtitle', 'Consulta directa de transferencias internas recibidas mediante GET https://api.binance.com/sapi/v1/capital/deposit/hisrec (módulo independiente de Binance Pay)')

@section('page-actions')
    <a href="{{ route('admin.binance.internal.export.csv', request()->query()) }}" class="btn btn-dark-outline btn-sm">
        <i class="bi bi-download me-1"></i> Exportar CSV
    </a>
    @can('sync.run')
        <form method="POST" action="{{ route('admin.binance.internal.sync') }}" id="syncInternalForm" class="d-inline-flex align-items-center gap-2">
            @csrf
            <input type="hidden" name="coin" value="USDT">
            <button type="submit" id="syncInternalBtn" class="btn btn-binance btn-sm">
                <i class="bi bi-arrow-repeat me-1"></i> Actualizar transferencias (USDT · 90d)
            </button>
        </form>
    @endcan
@endsection

@section('content')
    <x-admin.connection-notice :connection="$connection" module-name="Binance — Transferencias internas" />

    @if ($connection && $connection->environment === 'testnet')
        <div class="alert border-0 small mb-4" style="background: rgba(245,158,11,0.14); color: #fbbf24;">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            La conexión actual está en entorno <strong>Testnet</strong>. El endpoint <code>GET /sapi/v1/capital/deposit/hisrec</code> solo está disponible en entorno <strong>Production</strong> según la documentación oficial de Binance.
        </div>
    @endif

    <div class="alert border-0 small mb-4" style="background: rgba(59,130,246,0.10); color: #93c5fd;">
        <i class="bi bi-info-circle me-1"></i>
        <strong>Alcance oficial de <code>GET /sapi/v1/capital/deposit/hisrec</code>:</strong> Este módulo filtra exclusivamente transferencias internas/off-chain y excluye depósitos blockchain. Ten presente la limitación oficial de Binance (Changelog 28-05-2024): este endpoint no devuelve <code>binanceId</code> del remitente ni destinatario y en transferencias off-chain puede informar <code>txId</code> como <code>Off-chain transfer</code>.
    </div>

    @if ($lastDiagnostic)
        <div class="bn-card p-3 mb-4" style="border-color: {{ ($lastDiagnostic['status'] ?? '') === 'failed' ? 'rgba(246,70,93,0.45)' : 'rgba(59,130,246,0.35)' }} !important;">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 small">
                <div class="fw-semibold {{ ($lastDiagnostic['status'] ?? '') === 'failed' ? 'text-danger' : 'text-white' }}">
                    <i class="bi {{ ($lastDiagnostic['status'] ?? '') === 'failed' ? 'bi-exclamation-octagon' : 'bi-terminal' }} me-1"></i>
                    Diagnóstico última consulta: <code>{{ $lastDiagnostic['endpoint'] ?? 'GET /sapi/v1/capital/deposit/hisrec' }}</code>
                    · <code>coin={{ $lastDiagnostic['coin'] ?? 'USDT' }}</code>
                </div>
                <span class="font-mono-num text-secondary">{{ $lastDiagnostic['checked_at'] ?? '' }}</span>
            </div>
            <div class="small text-secondary mt-1">
                {{ $lastDiagnostic['message'] ?? '' }}
                @if (! empty($lastDiagnostic['start']) && ! empty($lastDiagnostic['end']))
                    <span class="font-mono-num d-block mt-1">Ventana consultada: {{ $lastDiagnostic['start'] }} → {{ $lastDiagnostic['end'] }}</span>
                @endif
            </div>
        </div>
    @elseif ($lastInternalSync && $lastInternalSync->status === 'failed' && ! session('error'))
        <div class="bn-card p-3 mb-4" style="border-color: rgba(246,70,93,0.45) !important; background: rgba(246,70,93,0.07);">
            <div class="small fw-semibold text-danger">
                <i class="bi bi-exclamation-octagon me-1"></i>Última consulta fallida ({{ $lastInternalSync->started_at?->format('Y-m-d H:i:s') }})
            </div>
            <div class="small text-secondary mt-1">{{ $lastInternalSync->error_message }}</div>
        </div>
    @endif

    @php
        $connLabel = match ($connection?->connection_status) {
            'connected' => 'CONECTADO',
            'error' => 'ERROR',
            'disabled' => 'DESHABILITADA',
            default => strtoupper($connection?->connection_status ?? 'SIN CONFIG.'),
        };
        $connTone = match ($connection?->connection_status) {
            'connected' => 'green',
            'error' => 'red',
            default => 'amber',
        };
        $totalSub = $summary['totals_by_coin']->count() > 1
            ? $summary['totals_by_coin']->map(fn ($r) => rtrim(rtrim(number_format((float) $r->total_amount, 8, '.', ''), '0'), '.') . ' ' . $r->coin)->implode(' · ')
            : 'Estado SUCCESS en tabla independiente';
    @endphp

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <x-admin.stat-card
                label="Estado conexión Binance"
                :value="$connLabel"
                :sub="$connection ? strtoupper($connection->environment) : 'Configura API Key'"
                icon="bi-plug-fill"
                :tone="$connTone"
            />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card
                label="Transferencias internas"
                :value="number_format($summary['total_count'])"
                sub="Almacenadas en binance_internal_transfers"
                icon="bi-arrow-left-right"
                tone="blue"
            />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card
                label="Total recibido"
                :value="$summary['total_received_label']"
                :sub="$totalSub"
                icon="bi-cash-stack"
                tone="green"
            />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card
                label="Última sincronización"
                :value="$lastInternalSync ? strtoupper($lastInternalSync->status) : 'SIN CONSULTAS'"
                :sub="$lastInternalSync?->finished_at ? $lastInternalSync->finished_at->format('d/m/Y H:i:s') . ' (' . $lastInternalSync->records_found . ' int.)' : 'Pulsa Sincronizar desde Binance'"
                icon="bi-clock-history"
                :tone="$lastInternalSync?->status === 'success' ? 'green' : ($lastInternalSync?->status === 'failed' ? 'red' : 'blue')"
            />
        </div>
    </div>

    <div class="bn-card mb-4">
        <div class="bn-card-body py-3">
            <form method="GET" action="{{ route('admin.binance.internal.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-3">
                    <label class="form-label">Buscar ID / Referencia / Origen</label>
                    <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="ID depósito, txId, sourceAddress...">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label">Moneda</label>
                    <select name="coin" class="form-select form-select-sm">
                        <option value="">Todas</option>
                        @foreach ($coins as $c)
                            <option value="{{ $c }}" {{ request('coin') === $c ? 'selected' : '' }}>{{ $c }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label">Estado</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach ($statuses as $st)
                            <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ $st }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label">Desde</label>
                    <input type="date" name="date_from" value="{{ request('date_from') }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label">Hasta</label>
                    <input type="date" name="date_to" value="{{ request('date_to') }}" class="form-control form-control-sm">
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-binance btn-sm">Filtrar</button>
                    <a href="{{ route('admin.binance.internal.index') }}" class="btn btn-dark-outline btn-sm">Limpiar</a>
                </div>
            </form>
        </div>
    </div>

    <x-admin.data-table title="Historial de transferencias recibidas (Binance /sapi/v1/capital/deposit/hisrec)">
        <x-slot:head>
            <tr>
                <th class="text-end">Importe</th>
                <th>Moneda</th>
                <th>Estado</th>
                <th>Fecha de recepción</th>
                <th>Fecha de acreditación</th>
                <th>ID operación (id)</th>
                <th>Red</th>
                <th>TXID</th>
                <th>Remitente / Origen</th>
            </tr>
        </x-slot:head>
        @forelse ($transfers as $transfer)
            <tr>
                <td class="text-end font-mono-num fw-semibold text-success">
                    +{{ rtrim(rtrim((string) $transfer->amount, '0'), '.') }}
                </td>
                <td class="fw-semibold text-white">{{ $transfer->coin }}</td>
                <td>
                    <x-admin.status-badge :status="$transfer->status_label" />
                    <div class="small text-secondary mt-1" style="font-size: 0.72rem;">
                        {{ $transfer->statusDisplayLabel() }} ({{ $transfer->status_code }})
                    </div>
                </td>
                <td class="font-mono-num small text-secondary text-nowrap">
                    {{ $transfer->transferred_at?->format('Y-m-d H:i:s') ?? '—' }}
                </td>
                <td class="font-mono-num small text-secondary text-nowrap">
                    {{ $transfer->completed_at?->format('Y-m-d H:i:s') ?? '—' }}
                </td>
                <td class="font-mono-num small text-white">{{ $transfer->binance_deposit_id }}</td>
                <td class="small font-mono-num text-white">{{ $transfer->network ?: '—' }}</td>
                <td class="small">
                    <div class="font-mono-num text-white">{{ $transfer->tx_id ?? '—' }}</div>
                    @if ($transfer->hasVerifiableReference())
                        <div class="font-mono-num text-success" style="font-size: 0.74rem;">Ref: {{ $transfer->verifiable_reference }}</div>
                    @endif
                </td>
                <td class="small">
                    <span class="{{ $transfer->source_address ? 'text-white font-mono-num' : 'text-secondary' }}">
                        {{ $transfer->senderDisplay() }}
                    </span>
                </td>
            </tr>
        @empty
            <x-admin.empty-state
                colspan="9"
                title="No se encontraron transferencias en Binance"
                message="Pulsa «Actualizar transferencias (USDT · 90d)» para consultar GET /sapi/v1/capital/deposit/hisrec (últimos 90 días, coin=USDT)."
            />
        @endforelse
        <x-slot:footer>
            <x-admin.pagination :paginator="$transfers" />
        </x-slot:footer>
    </x-admin.data-table>
@endsection

@push('scripts')
<script>
document.getElementById('syncInternalForm')?.addEventListener('submit', () => {
    const btn = document.getElementById('syncInternalBtn');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Consultando Binance...';
    }
});
</script>
@endpush
