@extends('layouts.admin')

@section('title', 'Ventas')
@section('page-title', 'Ventas Confirmadas')
@section('page-subtitle', 'Ingresos comerciales respaldados por pagos verificados y pedidos completados en Binance')

@section('page-actions')
    <a href="{{ route('admin.sales.export.csv', request()->query()) }}" class="btn btn-dark-outline btn-sm">
        <i class="bi bi-filetype-csv me-1"></i> Exportar CSV
    </a>
    <a href="{{ route('admin.orders.index') }}" class="btn btn-binance btn-sm">
        <i class="bi bi-receipt-cutoff me-1"></i> Ir a Pedidos
    </a>
@endsection

@section('content')
    <div
        data-live-channel="{{ \App\Services\LiveUpdates\AdminLiveStateService::CHANNEL_SALES_INDEX }}"
        data-live-url="{{ route('admin.live-updates.snapshot') }}"
        data-live-version="{{ app(\App\Services\LiveUpdates\AdminLiveStateService::class)->versionForChannel(auth()->user(), \App\Services\LiveUpdates\AdminLiveStateService::CHANNEL_SALES_INDEX) }}"
    >
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <x-admin.stat-card
                label="Ingresos verificados"
                :value="number_format((float) $kpis['total_revenue'], 2) . ' USDT'"
                value-id="salesTotalRevenue"
                sub="Pedidos con pago confirmado"
                icon="bi-cash-coin"
                tone="green"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-admin.stat-card
                label="Ventas registradas"
                :value="number_format($kpis['total_count'])"
                value-id="salesTotalCount"
                sub="Según filtros aplicados"
                icon="bi-bag-check"
                tone="yellow"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-admin.stat-card
                label="Pedidos completados"
                :value="number_format($kpis['completed_count'])"
                value-id="salesCompletedCount"
                :sub="$kpis['verified_count'] . ' verificado(s) por entregar'"
                sub-id="salesVerifiedHint"
                icon="bi-check2-all"
                tone="blue"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-admin.stat-card
                label="Ticket promedio"
                :value="number_format((float) $kpis['average_ticket'], 2) . ' USDT'"
                value-id="salesAverageTicket"
                sub="Promedio por venta confirmada"
                icon="bi-graph-up-arrow"
                tone="amber"
            />
        </div>
    </div>

    <div class="bn-card mb-4">
        <div class="bn-card-body py-3">
            <form method="GET" action="{{ route('admin.sales.index') }}" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">Buscar venta</label>
                    <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Nº pedido, cliente, código...">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Estado</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Verificados y completados</option>
                        <option value="VERIFICADO" {{ request('status') === 'VERIFICADO' ? 'selected' : '' }}>VERIFICADO</option>
                        <option value="COMPLETADO" {{ request('status') === 'COMPLETADO' ? 'selected' : '' }}>COMPLETADO</option>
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
                    <a href="{{ route('admin.sales.index') }}" class="btn btn-dark-outline btn-sm">Limpiar</a>
                </div>
            </form>
        </div>
    </div>

    <x-admin.data-table title="Historial de ventas confirmadas" tbody-id="salesTableBody" footer-id="salesTableFooter">
        <x-slot:head>
            <tr>
                <th>Nº Pedido</th>
                <th>Cliente</th>
                <th>Productos vendidos</th>
                <th class="text-end">Total</th>
                <th>Pago Binance</th>
                <th>Estado pedido</th>
                <th>Verificado</th>
                <th class="text-end">Acciones</th>
            </tr>
        </x-slot:head>
        @include('admin.sales.partials.table-rows', ['sales' => $sales])
        <x-slot:footer>
            <x-admin.pagination :paginator="$sales" />
        </x-slot:footer>
    </x-admin.data-table>
    </div>
@endsection
