@extends('layouts.admin')

@section('title', 'Trading Spot')
@section('page-title', 'Trading Spot')
@section('page-subtitle', 'Órdenes y ejecuciones obtenidas desde /api/v3/allOrders y /api/v3/myTrades')

@section('content')
    <x-admin.connection-notice :connection="$connection" module-name="Trading Spot" />

    <div class="alert border-0 small mb-4" style="background: rgba(252,213,53,0.08); color: #eaecef;">
        <i class="bi bi-info-circle text-warning me-1"></i>
        <strong>Nota de documentación oficial Spot:</strong> Binance requiere el parámetro obligatorio <code>symbol</code>. Pares actualmente monitoreados:
        <span class="font-mono-num text-warning">{{ implode(', ', $configuredSymbols) }}</span>
        @can('settings.manage')
            (<a href="{{ route('admin.settings.index') }}" class="text-warning">Editar pares</a>)
        @endcan
    </div>

    <x-admin.table-filters
        :action="route('admin.spot.index')"
        :filter-options="$filterOptions"
        :export-csv-url="route('admin.spot.export.csv')"
    >
        <x-slot:extra>
            <div class="col-6 col-md-2">
                <label class="form-label">Par (Symbol)</label>
                <select name="symbol" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    @foreach ($symbols as $sym)
                        <option value="{{ $sym }}" {{ request('symbol') === $sym ? 'selected' : '' }}>{{ $sym }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-1">
                <label class="form-label">Lado</label>
                <select name="side" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    <option value="BUY" {{ request('side') === 'BUY' ? 'selected' : '' }}>BUY</option>
                    <option value="SELL" {{ request('side') === 'SELL' ? 'selected' : '' }}>SELL</option>
                </select>
            </div>
        </x-slot:extra>
    </x-admin.table-filters>

    <x-admin.data-table title="Órdenes Spot">
        <x-slot:head>
            <tr>
                <th>Par</th>
                <th>Order ID</th>
                <th>Tipo</th>
                <th>Lado</th>
                <th class="text-end">Precio</th>
                <th class="text-end">Ejecutado / Cantidad</th>
                <th class="text-end">Comisión</th>
                <th>Estado</th>
                <th>Fecha</th>
                <th class="text-end">Detalles</th>
            </tr>
        </x-slot:head>
        @forelse ($transactions as $tx)
            @php $sp = $tx->spotOrder; @endphp
            <tr>
                <td class="fw-semibold">{{ $sp?->symbol ?? '-' }}</td>
                <td class="font-mono-num small">{{ $sp?->order_id_external ?? $tx->order_number }}</td>
                <td class="small">{{ $sp?->order_type ?? '-' }}</td>
                <td><x-admin.status-badge :status="$sp?->side ?? $tx->direction" /></td>
                <td class="text-end font-mono-num">{{ number_format((float) ($sp?->price ?? $tx->price ?? 0), 6) }}</td>
                <td class="text-end font-mono-num">{{ number_format((float) ($sp?->executed_quantity ?? $tx->amount), 6) }} / {{ number_format((float) ($sp?->quantity ?? $tx->amount), 6) }}</td>
                <td class="text-end font-mono-num text-secondary">{{ number_format((float) ($sp?->commission ?? $tx->fee), 6) }}</td>
                <td><x-admin.status-badge :status="$sp?->order_status ?? $tx->status" /></td>
                <td class="font-mono-num small text-secondary">{{ $tx->transaction_date?->format('Y-m-d H:i') }}</td>
                <td class="text-end">
                    <a href="{{ route('admin.transactions.show', $tx) }}" class="btn btn-dark-outline btn-sm">Ver</a>
                </td>
            </tr>
        @empty
            <x-admin.empty-state colspan="10" title="Sin órdenes Spot sincronizadas" message="Ejecuta la sincronización del módulo Spot para importar tus órdenes reales." />
        @endforelse
        <x-slot:footer>
            <x-admin.pagination :paginator="$transactions" />
        </x-slot:footer>
    </x-admin.data-table>
@endsection
