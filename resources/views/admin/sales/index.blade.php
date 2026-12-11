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
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <x-admin.stat-card
                label="Ingresos verificados"
                :value="number_format((float) $kpis['total_revenue'], 2) . ' USDT'"
                hint="Pedidos con pago confirmado"
                icon="bi-cash-coin"
                tone="green"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-admin.stat-card
                label="Ventas registradas"
                :value="number_format($kpis['total_count'])"
                hint="Según filtros aplicados"
                icon="bi-bag-check"
                tone="yellow"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-admin.stat-card
                label="Pedidos completados"
                :value="number_format($kpis['completed_count'])"
                :hint="$kpis['verified_count'] . ' verificado(s) por entregar'"
                icon="bi-check2-all"
                tone="blue"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-admin.stat-card
                label="Ticket promedio"
                :value="number_format((float) $kpis['average_ticket'], 2) . ' USDT'"
                hint="Promedio por venta confirmada"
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

    <x-admin.data-table title="Historial de ventas confirmadas">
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
        @forelse ($sales as $sale)
            <tr>
                <td class="font-mono-num small text-white">{{ $sale->order_number }}</td>
                <td class="small">
                    <div class="text-white">{{ $sale->user?->name ?? 'Cliente' }}</div>
                    <div class="text-secondary" style="font-size: 0.74rem;">{{ $sale->user?->email }}</div>
                </td>
                <td class="small">
                    @foreach ($sale->items as $item)
                        <div>{{ $item->quantity }}x {{ $item->product_name }}</div>
                    @endforeach
                </td>
                <td class="text-end font-mono-num fw-semibold text-success">
                    {{ rtrim(rtrim((string) $sale->total_usdt, '0'), '.') }} {{ $sale->currency ?: 'USDT' }}
                </td>
                <td class="small">
                    <x-admin.status-badge :status="$sale->paymentStatusLabel()" />
                    @if ($sale->submitted_transaction_code)
                        <div class="font-mono-num text-secondary mt-1" style="font-size: 0.72rem;">
                            {{ $sale->submitted_transaction_code }}
                        </div>
                    @endif
                </td>
                <td><x-admin.status-badge :status="$sale->status" /></td>
                <td class="font-mono-num small text-secondary">{{ $sale->verified_at?->format('Y-m-d H:i') ?? $sale->paid_at?->format('Y-m-d H:i') ?? '—' }}</td>
                <td class="text-end text-nowrap">
                    @if ($sale->status === \App\Models\Order::STATUS_VERIFICADO)
                        <form method="POST" action="{{ route('admin.orders.complete', $sale) }}" class="d-inline">
                            @csrf
                            <button type="submit" class="btn btn-success btn-sm">
                                <i class="bi bi-check2-circle me-1"></i> Completar
                            </button>
                        </form>
                    @endif
                    <a href="{{ route('admin.orders.show', $sale) }}" class="btn btn-dark-outline btn-sm">
                        <i class="bi bi-eye me-1"></i> Ver pedido
                    </a>
                </td>
            </tr>
        @empty
            <x-admin.empty-state colspan="8" title="Sin ventas confirmadas aún" message="Las ventas aparecerán aquí automáticamente en cuanto se verifique un pago en Binance." />
        @endforelse
        <x-slot:footer>
            <x-admin.pagination :paginator="$sales" />
        </x-slot:footer>
    </x-admin.data-table>
@endsection
