<aside class="admin-sidebar" id="adminSidebar">
    <div class="sidebar-brand">
        <div class="brand-icon">
            <i class="bi bi-bag-check-fill"></i>
        </div>
        <div class="brand-text">
            <div class="brand-title">{{ \App\Models\Setting::getValue('system_name', config('app.name', 'Binance Admin')) }}</div>
            <div class="brand-sub">Sistema Comercial & Pagos</div>
        </div>
    </div>

    <div class="sidebar-menu">
        @if (auth()->user()?->hasPermission('shop.view') || auth()->user()?->hasPermission('shop.orders.own'))
            <div class="sidebar-section-label">Tienda</div>

            @can('shop.view')
                <a href="{{ route('compras.index') }}"
                   class="sidebar-link {{ request()->routeIs('compras.index') ? 'active' : '' }}">
                    <i class="bi bi-bag-check"></i>
                    <span>Compras</span>
                </a>
            @endcan

            @can('shop.orders.own')
                <a href="{{ route('compras.orders.index') }}"
                   class="sidebar-link {{ request()->routeIs('compras.orders.*') ? 'active' : '' }}">
                    <i class="bi bi-receipt"></i>
                    <span>Mis pedidos</span>
                </a>
            @endcan
        @endif

        @can('dashboard.view')
            <div class="sidebar-section-label">General</div>

            <a href="{{ route('admin.dashboard') }}"
               class="sidebar-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                <i class="bi bi-speedometer2"></i>
                <span>Dashboard</span>
            </a>
        @endcan

        @if (auth()->user()?->hasAnyPermission(['dashboard.view', 'pay.view', 'binance.internal.view', 'orders.manage', 'products.manage', 'settings.manage']))
            <div class="sidebar-section-label">Herramientas</div>

            <a href="{{ route('admin.ocr-test.index') }}"
               class="sidebar-link {{ request()->routeIs('admin.ocr-test.*') ? 'active' : '' }}">
                <i class="bi bi-upc-scan"></i>
                <span>Pruebas</span>
            </a>
        @endif

        @if (auth()->user()?->hasPermission('products.manage') || auth()->user()?->hasPermission('orders.manage'))
            <div class="sidebar-section-label">Ventas</div>

            @can('products.manage')
                <a href="{{ route('admin.products.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.products.*') ? 'active' : '' }}">
                    <i class="bi bi-box-seam"></i>
                    <span>Productos</span>
                </a>
            @endcan

            @can('orders.manage')
                <a href="{{ route('admin.orders.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.orders.*') ? 'active' : '' }}">
                    <i class="bi bi-receipt-cutoff"></i>
                    <span>Pedidos</span>
                </a>

                <a href="{{ route('admin.sales.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.sales.*') ? 'active' : '' }}">
                    <i class="bi bi-cash-coin"></i>
                    <span>Ventas</span>
                </a>
            @endcan
        @endif

        @if (auth()->user()?->hasPermission('pay.view') || auth()->user()?->hasPermission('binance.internal.view') || auth()->user()?->hasPermission('settings.manage'))
            <div class="sidebar-section-label">Métodos de pago</div>

            @can('pay.view')
                <a href="{{ route('admin.pay.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.pay.*') ? 'active' : '' }}">
                    <i class="bi bi-qr-code"></i>
                    <span>Binance Transf</span>
                </a>
            @endcan

            @can('binance.internal.view')
                <a href="{{ route('admin.binance.internal.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.binance.internal.*') ? 'active' : '' }}">
                    <i class="bi bi-currency-bitcoin"></i>
                    <span>Binance</span>
                </a>
            @endcan

            @can('settings.manage')
                <a href="{{ route('admin.payment-settings.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.payment-settings.*') ? 'active' : '' }}">
                    <i class="bi bi-qr-code-scan"></i>
                    <span>Configuración de pagos</span>
                </a>
            @endcan
        @endif

        @if (
            auth()->user()?->hasPermission('sync.view')
            || auth()->user()?->hasPermission('settings.manage')
            || auth()->user()?->hasPermission('binance.configure')
            || auth()->user()?->hasPermission('users.manage')
            || auth()->user()?->hasPermission('roles.manage')
            || auth()->user()?->hasPermission('logs.view')
        )
            <div class="sidebar-section-label">Sistema</div>

            @can('sync.view')
                <a href="{{ route('admin.synchronization.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.synchronization.*') ? 'active' : '' }}">
                    <i class="bi bi-arrow-repeat"></i>
                    <span>Sincronización</span>
                </a>
            @endcan

            @can('settings.manage')
                <a href="{{ route('admin.settings.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.settings.*') ? 'active' : '' }}">
                    <i class="bi bi-sliders"></i>
                    <span>Configuración</span>
                </a>
            @endcan

            @can('binance.configure')
                <a href="{{ route('admin.binance.configuration') }}"
                   class="sidebar-link {{ request()->routeIs('admin.binance.configuration') ? 'active' : '' }}">
                    <i class="bi bi-key"></i>
                    <span>Conexión API</span>
                </a>
            @endcan

            @can('users.manage')
                <a href="{{ route('admin.users.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}">
                    <i class="bi bi-people"></i>
                    <span>Usuarios</span>
                </a>
            @endcan

            @can('roles.manage')
                <a href="{{ route('admin.roles.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.roles.*') ? 'active' : '' }}">
                    <i class="bi bi-shield-lock"></i>
                    <span>Roles y permisos</span>
                </a>
            @endcan

            @can('logs.view')
                <a href="{{ route('admin.logs.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.logs.*') ? 'active' : '' }}">
                    <i class="bi bi-journal-text"></i>
                    <span>Registro de actividad</span>
                </a>
            @endcan
        @endif
    </div>

    <div class="sidebar-footer">
        <div class="small text-secondary px-2 text-truncate">
            <i class="bi bi-person-circle me-1"></i>
            <span>{{ auth()->user()?->name }}</span>
        </div>
    </div>
</aside>
