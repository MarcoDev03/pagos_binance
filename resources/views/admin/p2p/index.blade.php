@extends('layouts.admin')

@section('title', 'P2P / C2C')
@section('page-title', 'Órdenes Binance P2P (C2C)')
@section('page-subtitle', 'Historial de compras y ventas obtenido desde GET /sapi/v1/c2c/orderMatch/listUserOrderHistory')

@section('content')
    <x-admin.connection-notice :connection="$connection" module-name="P2P / C2C" />

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <x-admin.stat-card label="Órdenes Compra (BUY)" :value="number_format($totals['buys_count'])" :sub="'Volumen: ' . number_format($totals['buys_amount'], 4)" icon="bi-bag-plus" tone="green" />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card label="Órdenes Venta (SELL)" :value="number_format($totals['sells_count'])" :sub="'Volumen: ' . number_format($totals['sells_amount'], 4)" icon="bi-bag-dash" tone="blue" />
        </div>
    </div>

    <x-admin.table-filters
        :action="route('admin.p2p.index')"
        :filter-options="$filterOptions"
        :export-csv-url="route('admin.p2p.export.csv')"
    >
        <x-slot:extra>
            <div class="col-6 col-md-2">
                <label class="form-label">Operación P2P</label>
                <select name="trade_type" class="form-select form-select-sm">
                    <option value="">BUY y SELL</option>
                    <option value="BUY" {{ request('trade_type') === 'BUY' ? 'selected' : '' }}>BUY (Compra)</option>
                    <option value="SELL" {{ request('trade_type') === 'SELL' ? 'selected' : '' }}>SELL (Venta)</option>
                </select>
            </div>
        </x-slot:extra>
    </x-admin.table-filters>

    <x-admin.data-table title="Historial de órdenes P2P">
        <x-slot:head>
            <tr>
                <th>Nº Orden</th>
                <th>Tipo</th>
                <th>Cripto</th>
                <th class="text-end">Cantidad</th>
                <th class="text-end">Precio Unit.</th>
                <th class="text-end">Importe Fiat</th>
                <th>Medio de pago</th>
                <th>Estado</th>
                <th>Creación</th>
                <th class="text-end">Detalles</th>
            </tr>
        </x-slot:head>
        @forelse ($transactions as $tx)
            @php $p2p = $tx->p2pOrder; @endphp
            <tr>
                <td class="font-mono-num small">{{ $p2p?->order_number ?? $tx->order_number }}</td>
                <td><x-admin.status-badge :status="$p2p?->trade_type ?? $tx->transaction_type" /></td>
                <td class="fw-semibold">{{ $p2p?->asset ?? $tx->asset?->symbol }}</td>
                <td class="text-end font-mono-num">{{ number_format((float) $tx->amount, 6) }}</td>
                <td class="text-end font-mono-num">{{ number_format((float) ($p2p?->unit_price ?? $tx->price ?? 0), 4) }}</td>
                <td class="text-end font-mono-num">{{ number_format((float) ($p2p?->total_price ?? $tx->fiat_amount ?? 0), 2) }} {{ $p2p?->fiat ?? $tx->fiat_currency }}</td>
                <td class="small">{{ $p2p?->payment_method ?? '-' }}</td>
                <td><x-admin.status-badge :status="$p2p?->order_status ?? $tx->status" /></td>
                <td class="font-mono-num small text-secondary">{{ $tx->transaction_date?->format('Y-m-d H:i') }}</td>
                <td class="text-end">
                    <a href="{{ route('admin.transactions.show', $tx) }}" class="btn btn-dark-outline btn-sm">Ver</a>
                </td>
            </tr>
        @empty
            <x-admin.empty-state colspan="10" title="Sin órdenes P2P registradas" message="Sincroniza el módulo P2P con credenciales Production para consultar tus operaciones C2C." />
        @endforelse
        <x-slot:footer>
            <x-admin.pagination :paginator="$transactions" />
        </x-slot:footer>
    </x-admin.data-table>
@endsection
