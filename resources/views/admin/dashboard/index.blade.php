@extends('layouts.admin')

@section('title', 'Dashboard Comercial')
@section('page-title', 'Panel Comercial')
@section('page-subtitle', 'Resumen de ventas, pedidos, productos y pagos verificados con Binance')

@section('page-actions')
    @can('products.manage')
        <a href="{{ route('admin.products.index') }}" class="btn btn-dark-outline btn-sm">
            <i class="bi bi-box-seam me-1"></i> Productos
        </a>
    @endcan
    @can('orders.manage')
        <a href="{{ route('admin.orders.index') }}" class="btn btn-dark-outline btn-sm">
            <i class="bi bi-receipt-cutoff me-1"></i> Pedidos
        </a>
    @endcan
    @can('sync.run')
        <a href="{{ route('admin.synchronization.index') }}" class="btn btn-binance btn-sm">
            <i class="bi bi-arrow-repeat me-1"></i> Sincronizar pagos
        </a>
    @endcan
@endsection

@section('content')
    @php
        $kpis = $summary['kpis'];
        $charts = $summary['charts'];
        $hasBinanceReceiver = $paymentSetting && ($paymentSetting->hasPayId() || $paymentSetting->hasQrImage());
    @endphp

    {{-- Filtros de período y estado operativo --}}
    <div class="bn-card mb-4">
        <div class="bn-card-body py-3">
            <div class="row g-3 align-items-end justify-content-between">
                <div class="col-12 col-lg-8">
                    <form method="GET" action="{{ route('admin.dashboard') }}" class="row g-2 align-items-end">
                        <div class="col-6 col-sm-4 col-md-3">
                            <label class="form-label">Desde</label>
                            <input type="date" name="date_from" value="{{ $dateFrom }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-6 col-sm-4 col-md-3">
                            <label class="form-label">Hasta</label>
                            <input type="date" name="date_to" value="{{ $dateTo }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-auto">
                            <button type="submit" class="btn btn-binance btn-sm">
                                <i class="bi bi-funnel me-1"></i> Aplicar período
                            </button>
                            <a href="{{ route('admin.dashboard') }}" class="btn btn-dark-outline btn-sm">Últimos 30 días</a>
                        </div>
                    </form>
                </div>
                <div class="col-12 col-lg-4 d-flex flex-wrap gap-2 justify-content-lg-end">
                    <span class="badge {{ ($paymentSetting && ! $paymentSetting->is_active) ? 'badge-soft-red' : ($hasBinanceReceiver ? 'badge-soft-green' : 'badge-soft-amber') }}">
                        <i class="bi bi-qr-code me-1"></i>
                        Método Binance: {{ ($paymentSetting && ! $paymentSetting->is_active) ? 'Deshabilitado' : ($hasBinanceReceiver ? 'Activo' : 'Sin configurar') }}
                    </span>
                    <span class="badge {{ $activeConnection ? 'badge-soft-green' : 'badge-soft-muted' }}">
                        <i class="bi bi-plug me-1"></i>
                        API Binance: {{ $activeConnection ? $activeConnection->name : 'Sin conexión' }}
                    </span>
                </div>
            </div>
        </div>
    </div>

    {{-- KPIs Comerciales --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <x-admin.stat-card
                label="Total ventas (período)"
                :value="number_format((float) $kpis['sales_total_usdt'], 2) . ' USDT'"
                :hint="'Acumulado histórico: ' . number_format((float) $kpis['sales_all_time_usdt'], 2) . ' USDT'"
                icon="bi-cash-stack"
                tone="green"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-admin.stat-card
                label="Pedidos pendientes"
                :value="number_format($kpis['pending_orders_count'])"
                :hint="$kpis['pending_verification_count'] . ' por verificar pago'"
                icon="bi-hourglass-split"
                tone="amber"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-admin.stat-card
                label="Pedidos pagados / verificados"
                :value="number_format($kpis['paid_orders_count'])"
                :hint="$kpis['completed_orders_count'] . ' completado(s) en el período'"
                icon="bi-patch-check"
                tone="yellow"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-admin.stat-card
                label="Productos publicados"
                :value="number_format($kpis['published_products_count'])"
                :hint="$kpis['available_products_count'] . ' disponibles de ' . $kpis['total_products_count'] . ' totales'"
                icon="bi-box-seam"
                tone="blue"
            />
        </div>
    </div>

    {{-- Gráficos Comerciales --}}
    <div class="row g-4 mb-4">
        <div class="col-12 col-xl-8">
            <div class="bn-card h-100">
                <div class="bn-card-header">
                    <div>
                        <h2 class="bn-card-title">Evolución diaria de ventas</h2>
                        <small class="text-secondary">Ingresos confirmados (USDT) y número de ventas por día</small>
                    </div>
                    <a href="{{ route('admin.sales.index') }}" class="btn btn-dark-outline btn-sm">Ver ventas</a>
                </div>
                <div class="bn-card-body">
                    <div style="height: 290px;">
                        <canvas id="chartDailySales"></canvas>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-xl-4">
            <div class="bn-card h-100">
                <div class="bn-card-header">
                    <div>
                        <h2 class="bn-card-title">Pedidos por estado</h2>
                        <small class="text-secondary">Distribución actual del flujo comercial</small>
                    </div>
                    <a href="{{ route('admin.orders.index') }}" class="btn btn-dark-outline btn-sm">Gestionar</a>
                </div>
                <div class="bn-card-body d-flex align-items-center justify-content-center">
                    <div style="height: 270px; width: 100%;">
                        <canvas id="chartOrderStatuses"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Últimos pedidos y Últimos pagos verificados --}}
    <div class="row g-4 mb-4">
        <div class="col-12 col-xl-6">
            <div class="bn-card h-100">
                <div class="bn-card-header">
                    <h2 class="bn-card-title"><i class="bi bi-receipt text-warning me-2"></i>Últimos pedidos</h2>
                    @can('orders.manage')
                        <a href="{{ route('admin.orders.index') }}" class="small text-warning text-decoration-none">Ver todos</a>
                    @endcan
                </div>
                <div class="table-responsive">
                    <table class="table table-binance align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Pedido</th>
                                <th>Cliente</th>
                                <th class="text-end">Total</th>
                                <th>Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($summary['latest_orders'] as $ord)
                                <tr>
                                    <td class="font-mono-num small">
                                        @can('orders.manage')
                                            <a href="{{ route('admin.orders.show', $ord) }}" class="text-white text-decoration-none fw-semibold">
                                                {{ $ord->order_number }}
                                            </a>
                                        @else
                                            <span class="text-white fw-semibold">{{ $ord->order_number }}</span>
                                        @endcan
                                        <div class="text-secondary" style="font-size: 0.72rem;">{{ $ord->created_at?->format('Y-m-d H:i') }}</div>
                                    </td>
                                    <td class="small">
                                        <div class="text-white">{{ $ord->user?->name ?? 'Cliente' }}</div>
                                        <div class="text-secondary" style="font-size: 0.72rem;">{{ $ord->items->count() }} producto(s)</div>
                                    </td>
                                    <td class="text-end font-mono-num text-warning fw-semibold small">
                                        {{ rtrim(rtrim((string) $ord->total_usdt, '0'), '.') }} {{ $ord->currency ?: 'USDT' }}
                                    </td>
                                    <td><x-admin.status-badge :status="$ord->status" /></td>
                                </tr>
                            @empty
                                <x-admin.empty-state colspan="4" title="Sin pedidos recientes" message="Aún no hay pedidos registrados en la tienda." />
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-6">
            <div class="bn-card h-100">
                <div class="bn-card-header">
                    <h2 class="bn-card-title"><i class="bi bi-patch-check text-success me-2"></i>Últimos pagos verificados</h2>
                    @can('orders.manage')
                        <a href="{{ route('admin.sales.index') }}" class="small text-warning text-decoration-none">Ver ventas</a>
                    @endcan
                </div>
                <div class="table-responsive">
                    <table class="table table-binance align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Pedido</th>
                                <th>Código / Referencia</th>
                                <th class="text-end">Monto</th>
                                <th>Verificado</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($summary['latest_verified_payments'] as $paidOrder)
                                <tr>
                                    <td class="font-mono-num small">
                                        <span class="text-white fw-semibold">{{ $paidOrder->order_number }}</span>
                                        <div class="text-secondary" style="font-size: 0.72rem;">{{ $paidOrder->user?->name ?? 'Cliente' }}</div>
                                    </td>
                                    <td class="font-mono-num small text-secondary">
                                        {{ $paidOrder->submitted_transaction_code ?: ($paidOrder->payTransaction?->external_id ?? '—') }}
                                    </td>
                                    <td class="text-end font-mono-num text-success fw-semibold small">
                                        +{{ rtrim(rtrim((string) $paidOrder->total_usdt, '0'), '.') }} {{ $paidOrder->currency ?: 'USDT' }}
                                    </td>
                                    <td class="font-mono-num small text-secondary">
                                        {{ $paidOrder->verified_at?->format('Y-m-d H:i') ?? $paidOrder->paid_at?->format('Y-m-d H:i') ?? '—' }}
                                    </td>
                                </tr>
                            @empty
                                <x-admin.empty-state colspan="4" title="Sin pagos verificados" message="Cuando un pago de cliente coincida en Binance aparecerá aquí." />
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- Actividad reciente del sistema y acceso rápido de pagos --}}
    <div class="row g-4">
        <div class="col-12 col-xl-8">
            <div class="bn-card">
                <div class="bn-card-header">
                    <h2 class="bn-card-title"><i class="bi bi-activity text-warning me-2"></i>Actividad reciente</h2>
                    @can('logs.view')
                        <a href="{{ route('admin.logs.index') }}" class="small text-warning text-decoration-none">Ver registro completo</a>
                    @endcan
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($summary['recent_activity'] as $activity)
                        <div class="list-group-item bg-transparent border-secondary px-3 py-2 d-flex justify-content-between align-items-start gap-3">
                            <div class="small">
                                <span class="badge badge-soft-muted me-2">{{ $activity->module }}</span>
                                <span class="text-white">{{ $activity->description }}</span>
                            </div>
                            <div class="text-end text-nowrap small text-secondary font-mono-num" style="font-size: 0.75rem;">
                                <div>{{ $activity->created_at?->format('d/m H:i') }}</div>
                                @if ($activity->user)
                                    <div style="font-size: 0.7rem;">{{ $activity->user->name }}</div>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="p-4 text-center small text-secondary">Sin actividad reciente registrada.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="bn-card h-100">
                <div class="bn-card-header">
                    <h2 class="bn-card-title"><i class="bi bi-qr-code-scan text-warning me-2"></i>Métodos de pago activos</h2>
                </div>
                <div class="bn-card-body small">
                    @php $pm = $summary['payment_methods'] ?? []; @endphp
                    <div class="p-2 rounded border border-secondary mb-2" style="background: #12161c;">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="fw-semibold text-white"><i class="bi bi-qr-code text-warning me-1"></i> 1. Binance Pay</span>
                            <span class="badge badge-soft-yellow font-mono-num">{{ number_format($pm['binance_pay']['count'] ?? 0) }} mov. IN</span>
                        </div>
                        <div class="d-flex justify-content-between text-secondary">
                            <span>Volumen USDT recibido</span>
                            <span class="font-mono-num text-success fw-semibold">{{ number_format((float) ($pm['binance_pay']['usdt_total'] ?? 0), 2) }} USDT</span>
                        </div>
                    </div>

                    <div class="p-2 rounded border border-secondary mb-3" style="background: #12161c;">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="fw-semibold text-white"><i class="bi bi-currency-bitcoin text-warning me-1"></i> 2. Binance (Transfer. internas)</span>
                            <span class="badge badge-soft-yellow font-mono-num">{{ number_format($pm['binance_internal']['count'] ?? 0) }} mov.</span>
                        </div>
                        <div class="d-flex justify-content-between text-secondary">
                            <span>Volumen USDT recibido</span>
                            <span class="font-mono-num text-success fw-semibold">{{ number_format((float) ($pm['binance_internal']['usdt_total'] ?? 0), 2) }} USDT</span>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary">Binance ID / Pay ID receptor</span>
                        <span class="font-mono-num text-white fw-semibold">{{ $paymentSetting?->binance_pay_id ?: 'No configurado' }}</span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary">Código QR</span>
                        <span class="text-white">{{ ($paymentSetting && $paymentSetting->hasQrImage()) ? 'Cargado' : 'Pendiente' }}</span>
                    </div>
                    <div class="d-flex justify-content-between mb-3">
                        <span class="text-secondary">Última sincronización</span>
                        <span class="font-mono-num text-secondary">{{ $lastSync?->created_at?->format('Y-m-d H:i') ?? 'Nunca' }}</span>
                    </div>

                    <div class="d-grid gap-2">
                        @can('pay.view')
                            <a href="{{ route('admin.pay.index') }}" class="btn btn-dark-outline btn-sm">
                                <i class="bi bi-qr-code me-1"></i> Historial Binance Pay
                            </a>
                        @endcan
                        @can('binance.internal.view')
                            <a href="{{ route('admin.binance.internal.index') }}" class="btn btn-dark-outline btn-sm">
                                <i class="bi bi-currency-bitcoin me-1"></i> Historial Binance (Transfer. internas)
                            </a>
                        @endcan
                        @can('settings.manage')
                            <a href="{{ route('admin.payment-settings.index') }}" class="btn btn-binance btn-sm">
                                <i class="bi bi-sliders me-1"></i> Configuración de pagos
                            </a>
                        @endcan
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const chartText = '#848e9c';
    const gridColor = 'rgba(43, 49, 57, 0.7)';

    const salesData = @json($charts['daily_sales']);
    const salesCanvas = document.getElementById('chartDailySales');
    if (salesCanvas) {
        new Chart(salesCanvas, {
            type: 'bar',
            data: {
                labels: salesData.labels.length ? salesData.labels : ['Sin datos'],
                datasets: [
                    {
                        label: 'Ventas confirmadas (USDT)',
                        data: salesData.revenues.length ? salesData.revenues : [0],
                        backgroundColor: 'rgba(14, 203, 129, 0.75)',
                        borderColor: '#0ecb81',
                        borderWidth: 1,
                        borderRadius: 6,
                        yAxisID: 'y',
                    },
                    {
                        type: 'line',
                        label: 'Pedidos pagados',
                        data: salesData.orders.length ? salesData.orders : [0],
                        borderColor: '#f0b90b',
                        backgroundColor: 'rgba(240, 185, 11, 0.15)',
                        tension: 0.3,
                        fill: false,
                        yAxisID: 'y1',
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { labels: { color: '#eaecef' } }
                },
                scales: {
                    x: { ticks: { color: chartText }, grid: { color: gridColor } },
                    y: {
                        type: 'linear',
                        position: 'left',
                        ticks: { color: chartText },
                        grid: { color: gridColor },
                        beginAtZero: true
                    },
                    y1: {
                        type: 'linear',
                        position: 'right',
                        ticks: { color: '#f0b90b', precision: 0 },
                        grid: { drawOnChartArea: false },
                        beginAtZero: true
                    }
                }
            }
        });
    }

    const statusData = @json($charts['order_statuses']);
    const statusCanvas = document.getElementById('chartOrderStatuses');
    if (statusCanvas) {
        new Chart(statusCanvas, {
            type: 'doughnut',
            data: {
                labels: statusData.labels.length ? statusData.labels : ['Sin pedidos'],
                datasets: [{
                    data: statusData.counts.length ? statusData.counts : [1],
                    backgroundColor: statusData.counts.length
                        ? ['#0ecb81', '#f0b90b', '#3861fb', '#f6465d', '#2b3139', '#a3a8b3']
                        : ['#2b3139'],
                    borderColor: '#1e2329',
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { color: '#eaecef', boxWidth: 12, padding: 12 }
                    }
                }
            }
        });
    }
});
</script>
@endpush
