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
    <link href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}" rel="stylesheet">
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
    @auth
        <script src="{{ asset('js/admin-live-updates.js') }}?v={{ filemtime(public_path('js/admin-live-updates.js')) }}"></script>
    @endauth
    @auth
        @if (auth()->user()->hasPermission('orders.manage'))
            {{-- Toast global en parte superior (vistas fuera de Pedidos, duración 3s) --}}
            <div id="adminVerificationToastStack" class="position-fixed top-0 start-50 translate-middle-x p-3" style="z-index: 1090; width: min(94vw, 520px); pointer-events: none;"></div>

            {{-- Modal compacto solo en vista de Pedidos y únicamente en el 1er intento de cada pedido (3-5s) --}}
            <div class="modal fade" id="adminFirstVerifyModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-sm" style="max-width: 440px;">
                    <div class="modal-content border-secondary" style="background: #161a21;">
                        <div class="modal-body text-center py-4 px-4">
                            <i id="adminVerifyModalIcon" class="bi bi-patch-check-fill text-success fs-1 d-block mb-2"></i>
                            <h5 id="adminVerifyModalTitle" class="fw-bold text-white mb-2"></h5>
                            <p id="adminVerifyModalBody" class="small text-secondary mb-3"></p>
                            <div class="d-flex justify-content-center gap-2">
                                <a id="adminVerifyModalLink" href="#" class="btn btn-binance btn-sm">Ver pedido</a>
                                <button type="button" class="btn btn-dark-outline btn-sm" data-bs-dismiss="modal">Cerrar</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    const notificationsUrl = @json(route('admin.orders.notifications'));
                    const ackUrl = @json(route('admin.orders.notifications.ack'));
                    const isOrdersView = @json(request()->routeIs('admin.orders.*'));
                    const toastStack = document.getElementById('adminVerificationToastStack');
                    const modalEl = document.getElementById('adminFirstVerifyModal');
                    const adminModal = modalEl ? new bootstrap.Modal(modalEl) : null;
                    const shownIds = new Set();
                    let modalOpen = false;

                    if (modalEl) {
                        modalEl.addEventListener('hidden.bs.modal', () => {
                            modalOpen = false;
                        });
                    }

                    const ack = async (type, ids) => {
                        if (!ids.length) return;
                        try {
                            await fetch(ackUrl, {
                                method: 'POST',
                                headers: {
                                    'Accept': 'application/json',
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': csrfToken,
                                },
                                body: JSON.stringify({ type, ids })
                            });
                        } catch (_) {}
                    };

                    const showTopToast = (item) => {
                        if (!toastStack) return;
                        const borderColor = item.tone === 'success' ? '#0ecb81'
                            : item.tone === 'danger' ? '#f6465d'
                            : '#f0b90b';
                        const iconClass = item.tone === 'success' ? 'bi-patch-check-fill text-success'
                            : item.tone === 'danger' ? 'bi-x-circle-fill text-danger'
                            : 'bi-bell-fill text-warning';

                        const el = document.createElement('div');
                        el.className = 'shadow-lg rounded-3 px-3 py-2 mb-2 d-flex align-items-start gap-2';
                        el.style.cssText = `background: #161a21; border: 1px solid ${borderColor}; pointer-events: auto;`;
                        el.innerHTML = `
                            <i class="bi ${iconClass} fs-5 mt-1 flex-shrink-0"></i>
                            <div class="flex-grow-1 small">
                                <div class="fw-bold text-white"></div>
                                <div class="text-secondary"></div>
                                <a class="small text-warning text-decoration-none d-inline-block mt-1">Ver pedido →</a>
                            </div>
                        `;
                        el.querySelector('.fw-bold').textContent = item.title;
                        el.querySelector('.text-secondary').textContent = item.message;
                        el.querySelector('a').href = item.order_url;

                        toastStack.appendChild(el);
                        setTimeout(() => {
                            el.remove();
                        }, 3000);
                    };

                    const showFirstAttemptModal = (item) => {
                        if (!adminModal || modalOpen) return;
                        modalOpen = true;
                        const isSuccess = item.outcome === 'success';
                        document.getElementById('adminVerifyModalIcon').className = isSuccess
                            ? 'bi bi-patch-check-fill text-success fs-1 d-block mb-2'
                            : 'bi bi-x-circle-fill text-danger fs-1 d-block mb-2';
                        document.getElementById('adminVerifyModalTitle').textContent = item.title;
                        document.getElementById('adminVerifyModalBody').textContent = item.message;
                        document.getElementById('adminVerifyModalLink').href = item.order_url;

                        adminModal.show();
                        setTimeout(() => {
                            if (modalOpen) adminModal.hide();
                        }, 4000);
                    };

                    const pollNotifications = async () => {
                        if (document.visibilityState === 'hidden') return;
                        try {
                            const url = `${notificationsUrl}?is_orders_view=${isOrdersView ? 1 : 0}`;
                            const resp = await fetch(url, { headers: { 'Accept': 'application/json' } });
                            if (!resp.ok) return;
                            const data = await resp.json();

                            const lastSyncEl = document.getElementById('headerLastSyncText');
                            if (lastSyncEl && data.last_sync_text) {
                                lastSyncEl.textContent = data.last_sync_text;
                            }

                            if (Array.isArray(data.toasts) && data.toasts.length) {
                                const fresh = data.toasts.filter(t => !shownIds.has('t-' + t.id));
                                if (fresh.length) {
                                    fresh.forEach(t => {
                                        shownIds.add('t-' + t.id);
                                        showTopToast(t);
                                    });
                                    ack('toast', fresh.map(t => t.id));
                                    window.bnTriggerLiveCheck?.();
                                }
                            }

                            if (isOrdersView && Array.isArray(data.modals) && data.modals.length && !modalOpen) {
                                const item = data.modals.find(m => !shownIds.has('m-' + m.id));
                                if (item) {
                                    shownIds.add('m-' + item.id);
                                    showFirstAttemptModal(item);
                                    ack('modal', [item.id]);
                                    window.bnTriggerLiveCheck?.();
                                }
                            }
                        } catch (_) {}
                    };

                    setTimeout(pollNotifications, 600);
                    setInterval(pollNotifications, 4000);
                });
            </script>
        @endif
    @endauth
    @stack('scripts')
</body>
</html>
