@extends('layouts.admin')

@section('title', 'Depósitos')
@section('page-title', 'Historial de Depósitos')
@section('page-subtitle', 'Depósitos sincronizados desde GET /sapi/v1/capital/deposit/hisrec')

@section('content')
    <x-admin.connection-notice :connection="$connection" module-name="Depósitos" />

    <x-admin.table-filters
        :action="route('admin.deposits.index')"
        :filter-options="$filterOptions"
        :export-csv-url="route('admin.deposits.export.csv')"
    />

    <x-admin.data-table title="Depósitos recibidos">
        <x-slot:head>
            <tr>
                <th>Moneda</th>
                <th class="text-end">Cantidad</th>
                <th>Red</th>
                <th>Dirección</th>
                <th>TXID</th>
                <th>Estado</th>
                <th>Fecha</th>
                <th class="text-end">Detalles</th>
            </tr>
        </x-slot:head>
        @forelse ($transactions as $tx)
            @php $wm = $tx->walletMovement; @endphp
            <tr>
                <td class="fw-semibold">{{ $wm?->coin ?? $tx->asset?->symbol }}</td>
                <td class="text-end font-mono-num text-success">+{{ number_format((float) $tx->amount, 6) }}</td>
                <td><span class="badge badge-soft-muted">{{ $wm?->network ?? '-' }}</span></td>
                <td class="font-mono-num small text-secondary">{{ $wm?->address ? \Illuminate\Support\Str::limit($wm->address, 20) : '-' }}</td>
                <td class="font-mono-num small text-secondary">{{ $wm?->txid ? \Illuminate\Support\Str::limit($wm->txid, 20) : '-' }}</td>
                <td><x-admin.status-badge :status="$wm?->movement_status ?? $tx->status" /></td>
                <td class="font-mono-num small text-secondary">{{ $tx->transaction_date?->format('Y-m-d H:i') }}</td>
                <td class="text-end"><a href="{{ route('admin.transactions.show', $tx) }}" class="btn btn-dark-outline btn-sm">Ver</a></td>
            </tr>
        @empty
            <x-admin.empty-state colspan="8" title="Sin depósitos registrados" message="No hay depósitos sincronizados con los filtros actuales." />
        @endforelse
        <x-slot:footer>
            <x-admin.pagination :paginator="$transactions" />
        </x-slot:footer>
    </x-admin.data-table>
@endsection
