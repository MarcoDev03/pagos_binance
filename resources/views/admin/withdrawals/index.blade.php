@extends('layouts.admin')

@section('title', 'Retiros')
@section('page-title', 'Historial de Retiros')
@section('page-subtitle', 'Consultas de solo lectura desde GET /sapi/v1/capital/withdraw/history (no se permiten retiros desde este panel)')

@section('content')
    <x-admin.connection-notice :connection="$connection" module-name="Retiros" />

    <x-admin.table-filters
        :action="route('admin.withdrawals.index')"
        :filter-options="$filterOptions"
        :export-csv-url="route('admin.withdrawals.export.csv')"
    />

    <x-admin.data-table title="Retiros registrados">
        <x-slot:head>
            <tr>
                <th>Moneda</th>
                <th class="text-end">Cantidad</th>
                <th class="text-end">Comisión</th>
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
                <td class="text-end font-mono-num text-danger">-{{ number_format((float) $tx->amount, 6) }}</td>
                <td class="text-end font-mono-num text-secondary">{{ number_format((float) $tx->fee, 6) }}</td>
                <td><span class="badge badge-soft-muted">{{ $wm?->network ?? '-' }}</span></td>
                <td class="font-mono-num small text-secondary">{{ $wm?->address ? \Illuminate\Support\Str::limit($wm->address, 20) : '-' }}</td>
                <td class="font-mono-num small text-secondary">{{ $wm?->txid ? \Illuminate\Support\Str::limit($wm->txid, 20) : '-' }}</td>
                <td><x-admin.status-badge :status="$wm?->movement_status ?? $tx->status" /></td>
                <td class="font-mono-num small text-secondary">{{ $tx->transaction_date?->format('Y-m-d H:i') }}</td>
                <td class="text-end"><a href="{{ route('admin.transactions.show', $tx) }}" class="btn btn-dark-outline btn-sm">Ver</a></td>
            </tr>
        @empty
            <x-admin.empty-state colspan="9" title="Sin retiros registrados" message="No hay retiros sincronizados con los filtros actuales." />
        @endforelse
        <x-slot:footer>
            <x-admin.pagination :paginator="$transactions" />
        </x-slot:footer>
    </x-admin.data-table>
@endsection
