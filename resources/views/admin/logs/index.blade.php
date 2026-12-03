@extends('layouts.admin')

@section('title', 'Registro de Actividad')
@section('page-title', 'Auditoría y Registro de Actividad')
@section('page-subtitle', 'Trazabilidad completa de accesos, cambios de configuración, sincronizaciones y acciones administrativas')

@section('content')
    <div class="bn-card mb-4">
        <div class="bn-card-body">
            <form method="GET" action="{{ route('admin.logs.index') }}" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">Buscar</label>
                    <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Acción, descripción, IP...">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Módulo</label>
                    <select name="module" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach ($modules as $mod)
                            <option value="{{ $mod }}" {{ request('module') === $mod ? 'selected' : '' }}>{{ $mod }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label">Desde</label>
                    <input type="date" name="date_from" value="{{ request('date_from') }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label">Hasta</label>
                    <input type="date" name="date_to" value="{{ request('date_to') }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-auto">
                    <button type="submit" class="btn btn-binance btn-sm">Filtrar</button>
                    <a href="{{ route('admin.logs.index') }}" class="btn btn-dark-outline btn-sm">Limpiar</a>
                </div>
            </form>
        </div>
    </div>

    <x-admin.data-table title="Eventos auditados">
        <x-slot:head>
            <tr>
                <th>Fecha</th>
                <th>Usuario</th>
                <th>Módulo</th>
                <th>Acción</th>
                <th>Descripción</th>
                <th>IP</th>
            </tr>
        </x-slot:head>
        @forelse ($logs as $log)
            <tr>
                <td class="font-mono-num small text-secondary">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                <td class="small">{{ $log->user?->email ?? 'Sistema / Invitado' }}</td>
                <td><span class="badge badge-soft-yellow text-uppercase">{{ $log->module }}</span></td>
                <td class="font-mono-num small">{{ $log->action }}</td>
                <td class="small">{{ $log->description }}</td>
                <td class="font-mono-num small text-secondary">{{ $log->ip_address ?? '-' }}</td>
            </tr>
        @empty
            <x-admin.empty-state colspan="6" title="Sin registros de auditoría" message="No existen eventos que coincidan con el filtro." />
        @endforelse
        <x-slot:footer>
            <x-admin.pagination :paginator="$logs" />
        </x-slot:footer>
    </x-admin.data-table>
@endsection
