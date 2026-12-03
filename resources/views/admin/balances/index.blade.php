@extends('layouts.admin')

@section('title', 'Balances')
@section('page-title', 'Balances de Activos')
@section('page-subtitle', 'Últimas instantáneas de saldo disponible y bloqueado sincronizadas desde GET /api/v3/account')

@section('page-actions')
    <a href="{{ route('admin.balances.export.csv', request()->query()) }}" class="btn btn-dark-outline btn-sm">
        <i class="bi bi-filetype-csv me-1"></i> Exportar CSV
    </a>
@endsection

@section('content')
    <div class="bn-card mb-4">
        <div class="bn-card-body">
            <form method="GET" action="{{ route('admin.balances.index') }}" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">Buscar activo</label>
                    <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Ej. USDT, BTC...">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Conexión</label>
                    <select name="connection_id" class="form-select form-select-sm">
                        <option value="">Todas las conexiones</option>
                        @foreach ($connections as $conn)
                            <option value="{{ $conn->id }}" {{ (int) request('connection_id') === $conn->id ? 'selected' : '' }}>{{ $conn->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-auto">
                    <button type="submit" class="btn btn-binance btn-sm">Filtrar</button>
                    <a href="{{ route('admin.balances.index') }}" class="btn btn-dark-outline btn-sm">Limpiar</a>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12 col-xl-7">
            <x-admin.data-table title="Saldos actuales (última instantánea por activo)">
                <x-slot:head>
                    <tr>
                        <th>Activo</th>
                        <th>Conexión</th>
                        <th class="text-end">Disponible</th>
                        <th class="text-end">Bloqueado</th>
                        <th class="text-end">Total</th>
                        <th>Instantánea</th>
                    </tr>
                </x-slot:head>
                @forelse ($balances as $bal)
                    <tr>
                        <td class="fw-bold text-warning">{{ $bal->asset?->symbol }}</td>
                        <td class="small text-secondary">{{ $bal->binanceConnection?->name }}</td>
                        <td class="text-end font-mono-num text-success">{{ number_format((float) $bal->free_balance, 8) }}</td>
                        <td class="text-end font-mono-num text-warning">{{ number_format((float) $bal->locked_balance, 8) }}</td>
                        <td class="text-end font-mono-num fw-semibold">{{ number_format((float) $bal->total_balance, 8) }}</td>
                        <td class="font-mono-num small text-secondary">{{ $bal->snapshot_at?->format('Y-m-d H:i') }}</td>
                    </tr>
                @empty
                    <x-admin.empty-state colspan="6" title="Sin balances sincronizados" message="Ejecuta `php artisan binance:sync-balances` o sincroniza desde el panel." />
                @endforelse
                <x-slot:footer>
                    <x-admin.pagination :paginator="$balances" />
                </x-slot:footer>
            </x-admin.data-table>
        </div>

        <div class="col-12 col-xl-5">
            <x-admin.data-table title="Histórico reciente de instantáneas">
                <x-slot:head>
                    <tr>
                        <th>Activo</th>
                        <th class="text-end">Total</th>
                        <th>Fecha</th>
                    </tr>
                </x-slot:head>
                @forelse ($history as $item)
                    <tr>
                        <td class="fw-semibold">{{ $item->asset?->symbol }}</td>
                        <td class="text-end font-mono-num">{{ number_format((float) $item->total_balance, 8) }}</td>
                        <td class="font-mono-num small text-secondary">{{ $item->snapshot_at?->format('Y-m-d H:i') }}</td>
                    </tr>
                @empty
                    <x-admin.empty-state colspan="3" title="Sin historial" message="Aún no hay instantáneas registradas." />
                @endforelse
            </x-admin.data-table>
        </div>
    </div>
@endsection
