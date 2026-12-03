@extends('layouts.admin')

@section('title', 'Estadísticas')
@section('page-title', 'Estadísticas y Analítica')
@section('page-subtitle', 'Desglose estadístico real por módulo, criptomoneda, estado y evolución temporal')

@section('content')
    <div class="bn-card mb-4">
        <div class="bn-card-body py-3">
            <form method="GET" action="{{ route('admin.statistics.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-lg-auto">
                    <label class="form-label d-block">Período</label>
                    <div class="btn-group flex-wrap">
                        @foreach (['today' => 'Hoy', '7d' => '7 días', '30d' => '30 días', 'this_month' => 'Este mes', 'last_month' => 'Mes anterior'] as $k => $lbl)
                            <button type="submit" name="range" value="{{ $k }}" class="btn btn-sm {{ $range === $k ? 'btn-binance' : 'btn-dark-outline' }}">{{ $lbl }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label">Desde</label>
                    <input type="date" name="date_from" value="{{ $dateFrom }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label">Hasta</label>
                    <input type="date" name="date_to" value="{{ $dateTo }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Conexión</label>
                    <select name="connection_id" class="form-select form-select-sm">
                        <option value="">Todas</option>
                        @foreach ($connections as $conn)
                            <option value="{{ $conn->id }}" {{ (int) $selectedConnectionId === $conn->id ? 'selected' : '' }}>{{ $conn->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-auto">
                    <button type="submit" name="range" value="custom" class="btn btn-binance btn-sm">Aplicar</button>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12 col-lg-6">
            <x-admin.chart-card title="Evolución diaria de operaciones" canvas-id="statDaily" height="270" />
        </div>
        <div class="col-12 col-lg-6">
            <x-admin.chart-card title="Distribución por criptomoneda" canvas-id="statAssets" height="270" />
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12 col-lg-6">
            <x-admin.data-table title="Resumen por módulo">
                <x-slot:head>
                    <tr>
                        <th>Módulo</th>
                        <th class="text-end">Operaciones</th>
                        <th class="text-end">Volumen acumulado</th>
                        <th class="text-end">Comisiones</th>
                    </tr>
                </x-slot:head>
                @forelse ($byModule as $row)
                    <tr>
                        <td><span class="badge badge-soft-yellow text-uppercase">{{ $row->module }}</span></td>
                        <td class="text-end font-mono-num">{{ number_format((int) $row->total_ops) }}</td>
                        <td class="text-end font-mono-num">{{ number_format((float) $row->total_amount, 6) }}</td>
                        <td class="text-end font-mono-num text-secondary">{{ number_format((float) $row->total_fee, 6) }}</td>
                    </tr>
                @empty
                    <x-admin.empty-state colspan="4" title="Sin estadísticas en este período" message="No hay operaciones almacenadas en el rango seleccionado." />
                @endforelse
            </x-admin.data-table>
        </div>

        <div class="col-12 col-lg-6">
            <x-admin.data-table title="Resumen por activo">
                <x-slot:head>
                    <tr>
                        <th>Activo</th>
                        <th class="text-end">Operaciones</th>
                        <th class="text-end">Volumen acumulado</th>
                        <th class="text-end">Comisiones</th>
                    </tr>
                </x-slot:head>
                @forelse ($byAsset as $row)
                    <tr>
                        <td class="fw-bold text-warning">{{ $row->symbol }}</td>
                        <td class="text-end font-mono-num">{{ number_format((int) $row->total_ops) }}</td>
                        <td class="text-end font-mono-num">{{ number_format((float) $row->total_amount, 6) }}</td>
                        <td class="text-end font-mono-num text-secondary">{{ number_format((float) $row->total_fee, 6) }}</td>
                    </tr>
                @empty
                    <x-admin.empty-state colspan="4" title="Sin estadísticas por activo" message="No hay activos con movimientos en el rango seleccionado." />
                @endforelse
            </x-admin.data-table>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const charts = @json($charts);
    Chart.defaults.color = '#848e9c';

    new Chart(document.getElementById('statDaily'), {
        type: 'bar',
        data: {
            labels: charts.daily_evolution.labels,
            datasets: [{
                label: 'Operaciones por día',
                data: charts.daily_evolution.counts,
                backgroundColor: '#fcd535',
                borderRadius: 4
            }]
        },
        options: { responsive: true, maintainAspectRatio: false }
    });

    new Chart(document.getElementById('statAssets'), {
        type: 'pie',
        data: {
            labels: charts.asset_distribution.labels,
            datasets: [{
                data: charts.asset_distribution.counts,
                backgroundColor: ['#fcd535', '#0ecb81', '#3b82f6', '#f59e0b', '#a855f7', '#ec4899', '#f6465d'],
                borderColor: '#181a20'
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
    });
});
</script>
@endpush
