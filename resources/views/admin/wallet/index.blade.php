@extends('layouts.admin')

@section('title', 'Billetera')
@section('page-title', 'Billetera Binance')
@section('page-subtitle', 'Resumen consolidado de movimientos de billetera (Depósitos, Retiros y Transferencias) y saldos actuales')

@section('content')
    <x-admin.connection-notice :connection="$connection" module-name="Billetera" />

    @if ($balances->isNotEmpty())
        <div class="row g-3 mb-4">
            @foreach ($balances->take(4) as $bal)
                <div class="col-6 col-md-3">
                    <x-admin.stat-card
                        :label="$bal->asset?->symbol . ' Total'"
                        :value="number_format((float) $bal->total_balance, 6)"
                        :sub="'Libre: ' . number_format((float) $bal->free_balance, 6) . ' | Bloq: ' . number_format((float) $bal->locked_balance, 6)"
                        icon="bi-coin"
                        tone="yellow"
                    />
                </div>
            @endforeach
        </div>
    @endif

    <x-admin.table-filters
        :action="route('admin.wallet.index')"
        :filter-options="$filterOptions"
        :show-type="true"
        :export-csv-url="route('admin.wallet.export.csv')"
    />

    <x-admin.data-table title="Movimientos de Billetera">
        <x-slot:head>
            <tr>
                <th>Tipo</th>
                <th>Activo</th>
                <th class="text-end">Cantidad</th>
                <th class="text-end">Comisión</th>
                <th>Red / Cuenta</th>
                <th>TXID</th>
                <th>Estado</th>
                <th>Fecha</th>
                <th class="text-end">Detalles</th>
            </tr>
        </x-slot:head>
        @forelse ($transactions as $tx)
            @php $wm = $tx->walletMovement; @endphp
            <tr>
                <td><x-admin.status-badge :status="$wm?->movement_type ?? $tx->transaction_type" /></td>
                <td class="fw-semibold">{{ $wm?->coin ?? $tx->asset?->symbol }}</td>
                <td class="text-end font-mono-num">{{ number_format((float) $tx->amount, 6) }}</td>
                <td class="text-end font-mono-num text-secondary">{{ number_format((float) $tx->fee, 6) }}</td>
                <td class="small">{{ $wm?->network ?: ($wm?->wallet_type ?: '-') }}</td>
                <td class="font-mono-num small text-secondary">{{ $wm?->txid ? \Illuminate\Support\Str::limit($wm->txid, 18) : '-' }}</td>
                <td><x-admin.status-badge :status="$wm?->movement_status ?? $tx->status" /></td>
                <td class="font-mono-num small text-secondary">{{ $tx->transaction_date?->format('Y-m-d H:i') }}</td>
                <td class="text-end"><a href="{{ route('admin.transactions.show', $tx) }}" class="btn btn-dark-outline btn-sm">Ver</a></td>
            </tr>
        @empty
            <x-admin.empty-state colspan="9" title="Sin movimientos de billetera" message="No se encontraron depósitos, retiros o transferencias sincronizadas." />
        @endforelse
        <x-slot:footer>
            <x-admin.pagination :paginator="$transactions" />
        </x-slot:footer>
    </x-admin.data-table>
@endsection
