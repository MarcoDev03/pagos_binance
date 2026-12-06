@props([
    'systemName' => 'Binance Ops Admin',
    'connection' => null,
    'lastSync' => null,
    'notifications' => collect(),
])

@php
    $connStatus = $connection?->connection_status ?? 'unconfigured';
    $statusMap = [
        'connected' => ['dot' => 'connected', 'label' => 'Binance Conectado'],
        'error' => ['dot' => 'error', 'label' => 'Error de Conexión'],
        'pending_test' => ['dot' => 'warning', 'label' => 'Pendiente de Prueba'],
        'disabled' => ['dot' => 'muted', 'label' => 'Conexión Deshabilitada'],
        'unconfigured' => ['dot' => 'warning', 'label' => 'API Sin Configurar'],
    ];
    $statusInfo = $statusMap[$connStatus] ?? $statusMap['unconfigured'];
@endphp

<header class="admin-header">
    <div class="d-flex align-items-center gap-3">
        <button id="sidebarToggleBtn" type="button" class="header-btn-icon d-none d-lg-inline-flex" title="Expandir o contraer menú">
            <i class="bi bi-layout-sidebar-inset"></i>
        </button>
        <button id="mobileSidebarToggleBtn" type="button" class="header-btn-icon d-inline-flex d-lg-none" title="Abrir menú">
            <i class="bi bi-list"></i>
        </button>

        <div class="d-none d-sm-flex align-items-center gap-2">
            <span class="fw-semibold text-white">{{ $systemName }}</span>
            @can('sync.view')
                @if ($connection)
                    <span class="badge badge-soft-muted text-uppercase">{{ $connection->environment }}</span>
                @endif
            @endcan
        </div>
    </div>

    <div class="d-flex align-items-center gap-2 gap-md-3">
        @can('sync.view')
            <a href="{{ auth()->user()?->hasPermission('binance.configure') ? route('admin.binance.configuration') : '#' }}" class="status-pill text-decoration-none text-white">
                <span class="status-dot {{ $statusInfo['dot'] }}"></span>
                <span class="d-none d-md-inline">{{ $statusInfo['label'] }}</span>
            </a>

            <div class="d-none xl-flex d-xl-flex align-items-center gap-1 text-secondary small">
                <i class="bi bi-clock-history"></i>
                <span>Últ. sync:</span>
                <span id="headerLastSyncText" class="text-white font-mono-num">
                    {{ $lastSync?->finished_at ? $lastSync->finished_at->format('d/m H:i') : 'Sin ejecuciones' }}
                </span>
            </div>

            <div class="dropdown">
                <button class="header-btn-icon position-relative" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Notificaciones de sincronización">
                    <i class="bi bi-bell"></i>
                    @if ($notifications->where('status', 'failed')->isNotEmpty())
                        <span class="position-absolute top-0 start-100 translate-middle p-1 bg-danger border border-dark rounded-circle"></span>
                    @endif
                </button>
                <div class="dropdown-menu dropdown-menu-end dropdown-menu-dark-bn p-0" style="width: 310px;">
                    <div class="px-3 py-2 border-bottom border-secondary d-flex justify-content-between align-items-center">
                        <span class="fw-semibold small text-white">Actividad de sincronización</span>
                        <a href="{{ route('admin.synchronization.index') }}" class="small text-warning text-decoration-none">Ver todo</a>
                    </div>
                    <div class="list-group list-group-flush">
                        @forelse ($notifications as $item)
                            <div class="list-group-item bg-transparent border-secondary px-3 py-2">
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="small fw-semibold text-white text-uppercase">{{ $item->module }}</span>
                                    <x-admin.status-badge :status="strtoupper($item->status)" />
                                </div>
                                <div class="small text-secondary mt-1">
                                    +{{ $item->records_inserted }} nuevos · {{ $item->records_updated }} act.
                                    <span class="float-end font-mono-num">{{ $item->started_at?->format('d/m H:i') }}</span>
                                </div>
                            </div>
                        @empty
                            <div class="px-3 py-3 text-center text-secondary small">Sin sincronizaciones registradas aún.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        @endcan

        <div class="dropdown">
            <button class="btn btn-dark-outline btn-sm d-flex align-items-center gap-2 dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-person-circle text-warning"></i>
                <span class="d-none d-md-inline">{{ auth()->user()?->name }}</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end dropdown-menu-dark-bn">
                <li class="px-3 py-2 border-bottom border-secondary">
                    <div class="fw-semibold text-white small">{{ auth()->user()?->name }}</div>
                    <div class="text-secondary" style="font-size: 0.74rem;">{{ auth()->user()?->email }}</div>
                    <span class="badge badge-soft-yellow mt-1">{{ auth()->user()?->role?->name ?? 'Sin rol' }}</span>
                </li>
                @can('binance.configure')
                    <li><a class="dropdown-item py-2" href="{{ route('admin.binance.configuration') }}"><i class="bi bi-key me-2"></i>Configuración API</a></li>
                @endcan
                @can('logs.view')
                    <li><a class="dropdown-item py-2" href="{{ route('admin.logs.index') }}"><i class="bi bi-journal-text me-2"></i>Auditoría</a></li>
                @endcan
                <li><hr class="dropdown-divider border-secondary"></li>
                <li>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="dropdown-item py-2 text-danger"><i class="bi bi-box-arrow-right me-2"></i>Cerrar sesión</button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</header>
