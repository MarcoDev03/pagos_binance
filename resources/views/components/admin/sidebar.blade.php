@props(['systemName' => 'Binance Ops Admin'])

<aside id="adminSidebar" class="admin-sidebar">
    <div class="sidebar-brand">
        <div class="brand-mark"><i class="bi bi-layers-half"></i></div>
        <div class="brand-text">
            <span class="brand-title">{{ $systemName }}</span>
            <span class="brand-subtitle">Panel Financiero API</span>
        </div>
    </div>

    <nav class="sidebar-nav" aria-label="Menú administrativo">
        @if (auth()->user()?->hasAnyPermission(['shop.view', 'shop.orders.own']))
            <div class="sidebar-section-label">Tienda</div>

            @can('shop.view')
                <a href="{{ route('compras.index') }}" class="sidebar-link {{ request()->routeIs('compras.index') ? 'active' : '' }}">
                    <i class="bi bi-bag-check-fill"></i><span>Compras</span>
                </a>
            @endcan

            @can('shop.orders.own')
                <a href="{{ route('compras.orders.index') }}" class="sidebar-link {{ request()->routeIs('compras.orders.*') ? 'active' : '' }}">
                    <i class="bi bi-receipt"></i><span>Mis pedidos</span>
                </a>
            @endcan
        @endif

        @if (auth()->user()?->hasAnyPermission(['dashboard.view', 'pay.view', 'p2p.view', 'spot.view', 'wallet.view', 'balances.view']))
            <div class="sidebar-section-label">Operaciones</div>
        @endif

        @can('dashboard.view')
            <a href="{{ route('admin.dashboard') }}" class="sidebar-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                <i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span>
            </a>
        @endcan

        @can('pay.view')
            <a href="{{ route('admin.pay.index') }}" class="sidebar-link {{ request()->routeIs('admin.pay.*') ? 'active' : '' }}">
                <i class="bi bi-qr-code-scan"></i><span>Binance Pay</span>
            </a>
        @endcan

        @can('p2p.view')
            <a href="{{ route('admin.p2p.index') }}" class="sidebar-link {{ request()->routeIs('admin.p2p.*') ? 'active' : '' }}">
                <i class="bi bi-people-fill"></i><span>P2P</span>
            </a>
        @endcan

        @can('spot.view')
            <a href="{{ route('admin.spot.index') }}" class="sidebar-link {{ request()->routeIs('admin.spot.*') ? 'active' : '' }}">
                <i class="bi bi-graph-up-arrow"></i><span>Trading Spot</span>
            </a>
        @endcan

        @can('wallet.view')
            <a href="{{ route('admin.wallet.index') }}" class="sidebar-link {{ request()->routeIs('admin.wallet.*') ? 'active' : '' }}">
                <i class="bi bi-wallet2"></i><span>Billetera</span>
            </a>
            <a href="{{ route('admin.deposits.index') }}" class="sidebar-link {{ request()->routeIs('admin.deposits.*') ? 'active' : '' }}">
                <i class="bi bi-arrow-down-circle"></i><span>Depósitos</span>
            </a>
            <a href="{{ route('admin.withdrawals.index') }}" class="sidebar-link {{ request()->routeIs('admin.withdrawals.*') ? 'active' : '' }}">
                <i class="bi bi-arrow-up-circle"></i><span>Retiros</span>
            </a>
            <a href="{{ route('admin.transfers.index') }}" class="sidebar-link {{ request()->routeIs('admin.transfers.*') ? 'active' : '' }}">
                <i class="bi bi-arrow-left-right"></i><span>Transferencias</span>
            </a>
        @endcan

        @can('balances.view')
            <a href="{{ route('admin.balances.index') }}" class="sidebar-link {{ request()->routeIs('admin.balances.*') ? 'active' : '' }}">
                <i class="bi bi-coin"></i><span>Balances</span>
            </a>
        @endcan

        @if (auth()->user()?->hasAnyPermission(['products.manage', 'orders.manage']))
            <div class="sidebar-section-label">Gestión de Tienda</div>

            @can('products.manage')
                <a href="{{ route('admin.products.index') }}" class="sidebar-link {{ request()->routeIs('admin.products.*') ? 'active' : '' }}">
                    <i class="bi bi-box-seam"></i><span>Productos</span>
                </a>
            @endcan

            @can('orders.manage')
                <a href="{{ route('admin.orders.index') }}" class="sidebar-link {{ request()->routeIs('admin.orders.*') ? 'active' : '' }}">
                    <i class="bi bi-cart-check"></i><span>Pedidos de Compras</span>
                </a>
            @endcan
        @endif

        @if (auth()->user()?->hasAnyPermission(['transactions.view', 'statistics.view', 'reports.view']))
            <div class="sidebar-section-label">Análisis</div>
        @endif

        @can('transactions.view')
            <a href="{{ route('admin.transactions.index') }}" class="sidebar-link {{ request()->routeIs('admin.transactions.*') ? 'active' : '' }}">
                <i class="bi bi-list-check"></i><span>Historial transacciones</span>
            </a>
        @endcan

        @can('statistics.view')
            <a href="{{ route('admin.statistics.index') }}" class="sidebar-link {{ request()->routeIs('admin.statistics.*') ? 'active' : '' }}">
                <i class="bi bi-bar-chart-line"></i><span>Estadísticas</span>
            </a>
        @endcan

        @can('reports.view')
            <a href="{{ route('admin.reports.index') }}" class="sidebar-link {{ request()->routeIs('admin.reports.*') ? 'active' : '' }}">
                <i class="bi bi-file-earmark-spreadsheet"></i><span>Reportes</span>
            </a>
        @endcan

        @if (auth()->user()?->hasAnyPermission(['sync.view', 'binance.configure', 'users.manage', 'roles.manage', 'settings.manage', 'logs.view']))
            <div class="sidebar-section-label">Sistema</div>
        @endif

        @can('sync.view')
            <a href="{{ route('admin.synchronization.index') }}" class="sidebar-link {{ request()->routeIs('admin.synchronization.*') ? 'active' : '' }}">
                <i class="bi bi-arrow-repeat"></i><span>Sincronización</span>
            </a>
        @endcan

        @can('binance.configure')
            <a href="{{ route('admin.binance.configuration') }}" class="sidebar-link {{ request()->routeIs('admin.binance.*') ? 'active' : '' }}">
                <i class="bi bi-key-fill"></i><span>Configuración API</span>
            </a>
        @endcan

        @can('users.manage')
            <a href="{{ route('admin.users.index') }}" class="sidebar-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}">
                <i class="bi bi-person-gear"></i><span>Usuarios</span>
            </a>
        @endcan

        @can('roles.manage')
            <a href="{{ route('admin.roles.index') }}" class="sidebar-link {{ request()->routeIs('admin.roles.*') ? 'active' : '' }}">
                <i class="bi bi-shield-check"></i><span>Roles y permisos</span>
            </a>
        @endcan

        @can('settings.manage')
            <a href="{{ route('admin.settings.index') }}" class="sidebar-link {{ request()->routeIs('admin.settings.*') ? 'active' : '' }}">
                <i class="bi bi-sliders"></i><span>Ajustes generales</span>
            </a>
        @endcan

        @can('logs.view')
            <a href="{{ route('admin.logs.index') }}" class="sidebar-link {{ request()->routeIs('admin.logs.*') ? 'active' : '' }}">
                <i class="bi bi-journal-text"></i><span>Registro de actividad</span>
            </a>
        @endcan
    </nav>

    <div class="sidebar-footer">
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="sidebar-link w-100 border-0 bg-transparent text-start text-danger">
                <i class="bi bi-box-arrow-left"></i><span>Cerrar sesión</span>
            </button>
        </form>
    </div>
</aside>
