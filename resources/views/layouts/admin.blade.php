<!DOCTYPE html>
<html lang="es" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Panel Administrativo') - {{ $systemName ?? 'Binance Ops Admin' }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/admin.css') }}" rel="stylesheet">
    @stack('styles')
</head>
<body>
    <div class="admin-wrapper">
        <x-admin.sidebar :system-name="$systemName ?? 'Binance Ops Admin'" />

        <div id="sidebarBackdrop" class="sidebar-backdrop"></div>

        <div id="adminMain" class="admin-main">
            <x-admin.header
                :system-name="$systemName ?? 'Binance Ops Admin'"
                :connection="$headerConnection ?? null"
                :last-sync="$headerLastSync ?? null"
                :notifications="$headerNotifications ?? collect()"
            />

            <main class="admin-content">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
                    <div>
                        <h1 class="h4 fw-bold mb-1 text-white">@yield('page-title', 'Panel Administrativo')</h1>
                        @hasSection('page-subtitle')
                            <p class="text-secondary small mb-0">@yield('page-subtitle')</p>
                        @endif
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        @yield('page-actions')
                    </div>
                </div>

                <x-admin.alert />

                @yield('content')
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
    <script src="{{ asset('js/admin.js') }}"></script>
    @stack('scripts')
</body>
</html>
