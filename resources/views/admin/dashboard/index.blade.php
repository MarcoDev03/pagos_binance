@extends('layouts.admin')

@section('title', 'Dashboard')
@section('page-title', 'Dashboard Operativo')
@section('page-subtitle', 'Resumen consolidado en tiempo real desde MySQL y sincronizaciones Binance API')

@section('page-actions')
    @can('sync.view')
        <a href="{{ route('admin.synchronization.index') }}" class="btn btn-binance btn-sm">
            <i class="bi bi-arrow-repeat me-1"></i> Sincronizar ahora
        </a>
    @endcan
@endsection

@section('content')
    <x-admin.connection-notice :connection="$activeConnection" module-name="Binance" />

    {{-- Filtros de período --}}
    <div class="bn-card mb-4">
        <div class="bn-card-body py-3">
            <form method="GET" action="{{ route('admin.dashboard') }}" class="row g-2 align-items-end">
                <div class="col-12 col-lg-auto">
                    <label class="form-label d-block">Período</label>
                    <div class="btn-group flex-wrap" role="group" aria-label="Filtros rápidos">
                        @foreach ([
                            'today' => 'Hoy',
                            '7d' => 'Últimos 7 días',
                            '30d' => 'Últimos 30 días',
                            'this_month' => 'Este mes',
                            'last_month' => 'Mes anterior',
                            'custom' => 'Personalizado',
                        ] as $key => $label)
                            <button type="submit" name="range" value="{{ $key }}"
                                class="btn btn-sm {{ $range === $key ? 'btn-binance' : 'btn-dark-outline' }}">
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>
                </div>

                <div class="col-6 col-md-2">
                    <label class="form-label">Desde</label>
                    <input type="date" name="date_from" value="{{ $dateFrom }}" class="form-control form-control-sm">
                </div>

                <div class="col-6 col-md-2">
                    <label class="form-label">Hasta</label>
                    <input type="date" name="date_to" value="{{ $dateTo }}" class="form-control form-control-sm">
                </div>

                <div class="col-12 col-md-3">
                    <label class="form-label">Conexión</label>
                    <select name="connection_id" class="form-select form-select-sm">
                        <option value="">Todas las conexiones</option>
                        @foreach ($connections as $conn)
                            <option value="{{ $conn->id }}" {{ (int) $selectedConnectionId === $conn->id ? 'selected' : '' }}>
                                {{ $conn->name }} ({{ strtoupper($conn->environment) }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-md-auto">
                    <button type="submit" name="range" value="custom" class="btn btn-dark-outline btn-sm">
                        <i class="bi bi-calendar-check me-1"></i> Aplicar rango
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- 10 Tarjetas principales --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl">
            <x-admin.stat-card
                label="Balance disponible"
                :value="number_format($kpis['available_balance'], 4)"
                :sub="$kpis['assets_count'] . ' activos en última foto'"
                icon="bi-wallet2"
                tone="green"
            />
        </div>
        <div class="col-6 col-md-4 col-xl">
            <x-admin.stat-card
                label="Balance total"
                :value="number_format($kpis['total_balance'], 4)"
                sub="Disponible + Bloqueado"
                icon="bi-safe2"
                tone="yellow"
            />
        </div>
        <div class="col-6 col-md-4 col-xl">
            <x-admin.stat-card
                label="Total operaciones"
                :value="number_format($kpis['total_operations'])"
                sub="En el rango seleccionado"
                icon="bi-layers"
                tone="blue"
            />
        </div>
        <div class="col-6 col-md-4 col-xl">
            <x-admin.stat-card
                label="Completadas"
                :value="number_format($kpis['completed_operations'])"
                sub="Operaciones liquidadas"
                icon="bi-check2-circle"
                tone="green"
            />
        </div>
        <div class="col-6 col-md-4 col-xl">
            <x-admin.stat-card
                label="Pendientes"
                :value="number_format($kpis['pending_operations'])"
                sub="En proceso / abiertas"
                icon="bi-hourglass-split"
                tone="amber"
            />
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl">
            <x-admin.stat-card
                label="Canceladas / Fallidas"
                :value="number_format($kpis['cancelled_operations'])"
                sub="No ejecutadas"
                icon="bi-x-circle"
                tone="red"
            />
        </div>
        <div class="col-6 col-md-4 col-xl">
            <x-admin.stat-card
                label="Compras P2P"
                :value="number_format($kpis['p2p_buys_count'])"
                :sub="'Vol: ' . number_format($kpis['p2p_buys_amount'], 4)"
                icon="bi-bag-plus"
                tone="green"
            />
        </div>
        <div class="col-6 col-md-4 col-xl">
            <x-admin.stat-card
                label="Ventas P2P"
                :value="number_format($kpis['p2p_sells_count'])"
                :sub="'Vol: ' . number_format($kpis['p2p_sells_amount'], 4)"
                icon="bi-bag-dash"
                tone="blue"
            />
        </div>
        <div class="col-6 col-md-6 col-xl">
            <x-admin.stat-card
                label="Depósitos"
                :value="number_format($kpis['deposits_count'])"
                :sub="'Vol: ' . number_format($kpis['deposits_amount'], 4)"
                icon="bi-arrow-down-circle"
                tone="green"
            />
        </div>
        <div class="col-6 col-md-6 col-xl">
            <x-admin.stat-card
                label="Retiros"
                :value="number_format($kpis['withdrawals_count'])"
                :sub="'Vol: ' . number_format($kpis['withdrawals_amount'], 4)"
                icon="bi-arrow-up-circle"
                tone="red"
            />
        </div>
    </div>

    {{-- 5 Gráficos estadísticos --}}
    <div class="row g-3 mb-4">
        <div class="col-12 col-xl-8">
            <x-admin.chart-card
                title="Evolución de movimientos por día"
                subtitle="Cantidad de operaciones y volumen diario"
                canvas-id="chartDailyEvolution"
                height="280"
            />
        </div>
        <div class="col-12 col-xl-4">
            <x-admin.chart-card
                title="Estado de operaciones"
                subtitle="Completadas vs Pendientes vs Canceladas"
                canvas-id="chartStatusBreakdown"
                height="280"
            />
        </div>
        <div class="col-12 col-lg-4">
            <x-admin.chart-card
                title="Compras vs Ventas P2P"
                subtitle="Volumen operado en C2C"
                canvas-id="chartP2PComparison"
                height="250"
            />
        </div>
        <div class="col-12 col-lg-4">
            <x-admin.chart-card
                title="Distribución por criptomoneda"
                subtitle="Operaciones por activo"
                canvas-id="chartAssetDistribution"
                height="250"
            />
        </div>
        <div class="col-12 col-lg-4">
            <x-admin.chart-card
                title="Distribución por tipo de operación"
                subtitle="Pay, P2P, Spot, Depósitos, Retiros"
                canvas-id="chartTypeDistribution"
                height="250"
            />
        </div>
    </div>

    {{-- Tabla de últimas transacciones --}}
    <x-admin.data-table title="Últimas transacciones sincronizadas">
        <x-slot:actions>
            <a href="{{ route('admin.transactions.index') }}" class="btn btn-dark-outline btn-sm">Ver historial completo</a>
        </x-slot:actions>
        <x-slot:head>
            <tr>
                <th>Identificador</th>
                <th>Tipo</th>
                <th>Fecha</th>
                <th>Moneda</th>
                <th class="text-end">Importe</th>
                <th>Estado</th>
                <th>Módulo origen</th>
                <th class="text-end">Acción</th>
            </tr>
        </x-slot:head>
        @forelse ($latestTransactions as $tx)
            <tr>
                <td class="font-mono-num">{{ \Illuminate\Support\Str::limit($tx->order_number ?: $tx->external_id, 22) }}</td>
                <td><span class="badge badge-soft-muted">{{ $tx->transaction_type }}</span></td>
                <td class="font-mono-num small text-secondary">{{ $tx->transaction_date?->format('Y-m-d H:i') }}</td>
                <td class="fw-semibold">{{ $tx->asset?->symbol ?? '-' }}</td>
                <td class="text-end font-mono-num">{{ number_format((float) $tx->amount, 6) }}</td>
                <td><x-admin.status-badge :status="$tx->status" /></td>
                <td><span class="badge badge-soft-yellow text-uppercase">{{ $tx->module }}</span></td>
                <td class="text-end">
                    <a href="{{ route('admin.transactions.show', $tx) }}" class="btn btn-dark-outline btn-sm">
                        <i class="bi bi-eye me-1"></i> Detalles
                    </a>
                </td>
            </tr>
        @empty
            <x-admin.empty-state
                colspan="8"
                title="Sin transacciones sincronizadas en este período"
                message="Conecta tus credenciales de Binance API y ejecuta una sincronización para visualizar movimientos reales."
            />
        @endforelse
    </x-admin.data-table>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const chartsData = @json($charts);
    const gridColor = 'rgba(43, 49, 57, 0.7)';
    const textColor = '#848e9c';
    Chart.defaults.color = textColor;
    Chart.defaults.font.family = 'Inter, sans-serif';

    const emptyPlugin = {
        id: 'emptyState',
        afterDraw(chart) {
            const hasData = chart.data.datasets.some(ds => (ds.data || []).some(v => Number(v) > 0));
            if (!hasData) {
                const { ctx, width, height } = chart;
                ctx.save();
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillStyle = '#5e6673';
                ctx.font = '13px Inter, sans-serif';
                ctx.fillText('Sin datos registrados en el rango', width / 2, height / 2);
                ctx.restore();
            }
        }
    };

    new Chart(document.getElementById('chartDailyEvolution'), {
        type: 'line',
        data: {
            labels: chartsData.daily_evolution.labels,
            datasets: [
                {
                    label: 'Operaciones',
                    data: chartsData.daily_evolution.counts,
                    borderColor: '#fcd535',
                    backgroundColor: 'rgba(252, 213, 53, 0.14)',
                    tension: 0.3,
                    fill: true,
                },
                {
                    label: 'Volumen',
                    data: chartsData.daily_evolution.volumes,
                    borderColor: '#0ecb81',
                    backgroundColor: 'rgba(14, 203, 129, 0.08)',
                    tension: 0.3,
                    yAxisID: 'y1',
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                x: { grid: { color: gridColor } },
                y: { beginAtZero: true, grid: { color: gridColor } },
                y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false } }
            }
        },
        plugins: [emptyPlugin]
    });

    new Chart(document.getElementById('chartStatusBreakdown'), {
        type: 'doughnut',
        data: {
            labels: chartsData.status_breakdown.labels,
            datasets: [{
                data: chartsData.status_breakdown.data,
                backgroundColor: ['#0ecb81', '#f59e0b', '#f6465d'],
                borderColor: '#181a20',
                borderWidth: 2
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } },
        plugins: [emptyPlugin]
    });

    new Chart(document.getElementById('chartP2PComparison'), {
        type: 'bar',
        data: {
            labels: chartsData.p2p_comparison.labels,
            datasets: [
                { label: 'Compras P2P', data: chartsData.p2p_comparison.buys, backgroundColor: '#0ecb81', borderRadius: 4 },
                { label: 'Ventas P2P', data: chartsData.p2p_comparison.sells, backgroundColor: '#3b82f6', borderRadius: 4 }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: { x: { grid: { color: gridColor } }, y: { beginAtZero: true, grid: { color: gridColor } } }
        },
        plugins: [emptyPlugin]
    });

    new Chart(document.getElementById('chartAssetDistribution'), {
        type: 'doughnut',
        data: {
            labels: chartsData.asset_distribution.labels,
            datasets: [{
                data: chartsData.asset_distribution.counts,
                backgroundColor: ['#fcd535', '#0ecb81', '#3b82f6', '#f59e0b', '#a855f7', '#ec4899', '#14b8a6', '#f6465d'],
                borderColor: '#181a20',
                borderWidth: 2
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } },
        plugins: [emptyPlugin]
    });

    new Chart(document.getElementById('chartTypeDistribution'), {
        type: 'bar',
        data: {
            labels: chartsData.type_distribution.labels,
            datasets: [{
                label: 'Movimientos',
                data: chartsData.type_distribution.counts,
                backgroundColor: '#fcd535',
                borderRadius: 4
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { x: { beginAtZero: true, grid: { color: gridColor } }, y: { grid: { color: gridColor } } }
        },
        plugins: [emptyPlugin]
    });
});
</script>
@endpush
