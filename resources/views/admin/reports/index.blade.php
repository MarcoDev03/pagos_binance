@extends('layouts.admin')

@section('title', 'Reportes')
@section('page-title', 'Reportes Financieros')
@section('page-subtitle', 'Consultas filtradas por período, módulo, estado y activo con exportación directa a CSV y Excel')

@section('content')
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <x-admin.stat-card label="Registros filtrados" :value="number_format($summary['total_records'])" icon="bi-file-text" tone="blue" />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card label="Completados" :value="number_format($summary['completed'])" icon="bi-check2-all" tone="green" />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card label="Suma importes" :value="number_format($summary['total_amount'], 4)" icon="bi-calculator" tone="yellow" />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card label="Suma comisiones" :value="number_format($summary['total_fee'], 6)" icon="bi-percent" tone="amber" />
        </div>
    </div>

    <div class="bn-card mb-4">
        <div class="bn-card-body">
            <form method="GET" action="{{ route('admin.reports.index') }}" class="row g-2 align-items-end">
                <div class="col-6 col-md-2">
                    <label class="form-label">Rango rápido</label>
                    <select name="range" class="form-select form-select-sm">
                        <option value="today" {{ $range === 'today' ? 'selected' : '' }}>Hoy</option>
                        <option value="7d" {{ $range === '7d' ? 'selected' : '' }}>Últimos 7 días</option>
                        <option value="30d" {{ $range === '30d' ? 'selected' : '' }}>Últimos 30 días</option>
                        <option value="this_month" {{ $range === 'this_month' ? 'selected' : '' }}>Este mes</option>
                        <option value="last_month" {{ $range === 'last_month' ? 'selected' : '' }}>Mes anterior</option>
                        <option value="custom" {{ $range === 'custom' ? 'selected' : '' }}>Personalizado</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label">Desde</label>
                    <input type="date" name="date_from" value="{{ request('date_from', $dateFrom) }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label">Hasta</label>
                    <input type="date" name="date_to" value="{{ request('date_to', $dateTo) }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label">Módulo</label>
                    <select name="module" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach ($filterOptions['modules'] as $k => $lbl)
                            <option value="{{ $k }}" {{ request('module') === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label">Estado</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach ($filterOptions['statuses'] as $st)
                            <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ $st }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label">Activo</label>
                    <select name="asset" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach ($filterOptions['assets'] as $sym)
                            <option value="{{ $sym }}" {{ request('asset') === $sym ? 'selected' : '' }}>{{ $sym }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 d-flex flex-wrap gap-2 justify-content-end pt-2">
                    <button type="submit" class="btn btn-binance btn-sm"><i class="bi bi-funnel me-1"></i> Generar reporte</button>
                    <a href="{{ route('admin.reports.index') }}" class="btn btn-dark-outline btn-sm">Reiniciar</a>
                    @can('reports.export')
                        <a href="{{ route('admin.reports.export.csv', request()->query()) }}" class="btn btn-dark-outline btn-sm"><i class="bi bi-filetype-csv me-1"></i> Exportar CSV</a>
                        <a href="{{ route('admin.reports.export.excel', request()->query()) }}" class="btn btn-dark-outline btn-sm"><i class="bi bi-file-earmark-excel me-1"></i> Exportar Excel</a>
                    @endcan
                </div>
            </form>
        </div>
    </div>

    <x-admin.data-table title="Detalle del reporte">
        <x-slot:head>
            <tr>
                <th>ID Externo</th>
                <th>Módulo</th>
                <th>Tipo</th>
                <th>Activo</th>
                <th class="text-end">Importe</th>
                <th class="text-end">Comisión</th>
                <th>Estado</th>
                <th>Fecha</th>
            </tr>
        </x-slot:head>
        @forelse ($transactions as $tx)
            <tr>
                <td class="font-mono-num small">{{ $tx->external_id }}</td>
                <td><span class="badge badge-soft-yellow text-uppercase">{{ $tx->module }}</span></td>
                <td><span class="badge badge-soft-muted">{{ $tx->transaction_type }}</span></td>
                <td class="fw-semibold">{{ $tx->asset?->symbol ?? '-' }}</td>
                <td class="text-end font-mono-num">{{ number_format((float) $tx->amount, 6) }}</td>
                <td class="text-end font-mono-num text-secondary">{{ number_format((float) $tx->fee, 6) }}</td>
                <td><x-admin.status-badge :status="$tx->status" /></td>
                <td class="font-mono-num small text-secondary">{{ $tx->transaction_date?->format('Y-m-d H:i') }}</td>
            </tr>
        @empty
            <x-admin.empty-state colspan="8" title="Sin datos para este reporte" message="Ajusta los filtros de fecha, módulo o estado." />
        @endforelse
        <x-slot:footer>
            <x-admin.pagination :paginator="$transactions" />
        </x-slot:footer>
    </x-admin.data-table>
@endsection
