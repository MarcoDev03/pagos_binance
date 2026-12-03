@extends('layouts.admin')

@section('title', 'Transferencias')
@section('page-title', 'Transferencias Internas')
@section('page-subtitle', 'Historial de transferencias universales entre cuentas (GET /sapi/v1/asset/transfer)')

@section('content')
    <x-admin.connection-notice :connection="$connection" module-name="Transferencias" />

    <x-admin.table-filters
        :action="route('admin.transfers.index')"
        :filter-options="$filterOptions"
        :export-csv-url="route('admin.wallet.export.csv')"
    />

    <x-admin.data-table title="Transferencias entre billeteras">
        <x-slot:head>
            <tr>
                <th>ID Transferencia</th>
                <th>Moneda</th>
                <th class="text-end">Importe</th>
                <th>Tipo de transferencia</th>
                <th>Estado</th>
                <th>Fecha</th>
                <th class="text-end">Detalles</th>
            </tr>
        </x-slot:head>
        @forelse ($transactions as $tx)
            @php $wm = $tx->walletMovement; @endphp
            <tr>
                <td class="font-mono-num small">{{ $wm?->txid ?? $tx->order_number ?? $tx->external_id }}</td>
                <td class="fw-semibold">{{ $wm?->coin ?? $tx->asset?->symbol }}</td>
                <td class="text-end font-mono-num">{{ number_format((float) $tx->amount, 6) }}</td>
                <td><span class="badge badge-soft-muted">{{ $wm?->wallet_type ?? '-' }}</span></td>
                <td><x-admin.status-badge :status="$wm?->movement_status ?? $tx->status" /></td>
                <td class="font-mono-num small text-secondary">{{ $tx->transaction_date?->format('Y-m-d H:i') }}</td>
                <td class="text-end"><a href="{{ route('admin.transactions.show', $tx) }}" class="btn btn-dark-outline btn-sm">Ver</a></td>
            </tr>
        @empty
            <x-admin.empty-state colspan="7" title="Sin transferencias registradas" message="Sincroniza el módulo Wallet para importar transferencias entre Spot, Funding, Margin o Futures." />
        @endforelse
        <x-slot:footer>
            <x-admin.pagination :paginator="$transactions" />
        </x-slot:footer>
    </x-admin.data-table>
@endsection
