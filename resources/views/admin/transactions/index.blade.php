@extends('layouts.admin')

@section('title', 'Historial de Transacciones')
@section('page-title', 'Historial Unificado de Transacciones')
@section('page-subtitle', 'Todos los movimientos normalizados desde Binance Pay, P2P, Spot y Billetera')

@section('content')
    <x-admin.table-filters
        :action="route('admin.transactions.index')"
        :filter-options="$filterOptions"
        :show-module="true"
        :show-type="true"
        :export-csv-url="auth()->user()?->hasPermission('transactions.export') ? route('admin.transactions.export.csv') : null"
        :export-excel-url="auth()->user()?->hasPermission('transactions.export') ? route('admin.transactions.export.excel') : null"
    />

    <x-admin.data-table title="Movimientos registrados">
        <x-slot:head>
            <tr>
                <th>ID Externo / Orden</th>
                <th>Módulo</th>
                <th>Tipo</th>
                <th>Activo</th>
                <th class="text-end">Importe</th>
                <th class="text-end">Comisión</th>
                <th>Estado</th>
                <th>Fecha</th>
                <th class="text-end">Acción</th>
            </tr>
        </x-slot:head>
        @forelse ($transactions as $tx)
            <tr>
                <td class="font-mono-num small">{{ \Illuminate\Support\Str::limit($tx->order_number ?: $tx->external_id, 24) }}</td>
                <td><span class="badge badge-soft-yellow text-uppercase">{{ $tx->module }}</span></td>
                <td><span class="badge badge-soft-muted">{{ $tx->transaction_type }}</span></td>
                <td class="fw-semibold">{{ $tx->asset?->symbol ?? '-' }}</td>
                <td class="text-end font-mono-num">{{ number_format((float) $tx->amount, 6) }}</td>
                <td class="text-end font-mono-num text-secondary">{{ number_format((float) $tx->fee, 6) }}</td>
                <td><x-admin.status-badge :status="$tx->status" /></td>
                <td class="font-mono-num small text-secondary">{{ $tx->transaction_date?->format('Y-m-d H:i') }}</td>
                <td class="text-end">
                    <a href="{{ route('admin.transactions.show', $tx) }}" class="btn btn-dark-outline btn-sm">
                        <i class="bi bi-eye me-1"></i> Detalles
                    </a>
                </td>
            </tr>
        @empty
            <x-admin.empty-state colspan="9" title="Sin transacciones encontradas" message="Prueba ajustando los filtros de búsqueda o sincroniza tus módulos." />
        @endforelse
        <x-slot:footer>
            <x-admin.pagination :paginator="$transactions" />
        </x-slot:footer>
    </x-admin.data-table>
@endsection
