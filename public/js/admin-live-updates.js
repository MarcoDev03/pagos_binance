(() => {
    document.addEventListener('DOMContentLoaded', () => {
        const container = document.querySelector('[data-live-channel]');
        if (!container) return;

        const channel = container.getAttribute('data-live-channel') || '';
        const snapshotUrl = container.getAttribute('data-live-url') || '';
        const orderId = container.getAttribute('data-live-order-id') || '';
        let currentVersion = container.getAttribute('data-live-version') || '';

        if (!channel || !snapshotUrl) return;

        let inFlight = false;
        let pendingForce = false;

        const setTextIfChanged = (id, text) => {
            if (text === undefined || text === null) return;
            const el = document.getElementById(id);
            if (el && el.textContent !== String(text)) {
                el.textContent = String(text);
            }
        };

        const setHtmlIfChanged = (el, html) => {
            if (!el || html === undefined || html === null) return;
            if (el.innerHTML !== html) {
                el.innerHTML = html;
            }
        };

        const applyHeader = (header) => {
            if (!header) return;
            setTextIfChanged('headerLastSyncText', header.last_sync_text);
            const dot = document.getElementById('headerSyncAlertDot');
            if (dot) {
                dot.classList.toggle('d-none', !header.has_failed);
            }
            const list = document.getElementById('headerSyncNotificationsList');
            setHtmlIfChanged(list, header.notifications_html);
        };

        const reconcileOrderModals = (modalsContainer, newHtml) => {
            if (!modalsContainer || newHtml === undefined || newHtml === null) return;
            const tpl = document.createElement('template');
            tpl.innerHTML = newHtml;

            const openModalIds = new Set(
                Array.from(modalsContainer.querySelectorAll('.modal.show'))
                    .map((m) => m.id)
                    .filter(Boolean)
            );

            modalsContainer.querySelectorAll('.modal').forEach((existing) => {
                if (!openModalIds.has(existing.id)) {
                    window.bootstrap?.Modal.getInstance(existing)?.dispose();
                    existing.remove();
                }
            });

            tpl.content.querySelectorAll('.modal').forEach((incoming) => {
                if (!openModalIds.has(incoming.id)) {
                    modalsContainer.appendChild(incoming);
                }
            });
        };

        const applyPayload = (data) => {
            applyHeader(data.header);

            if (channel === 'orders_index') {
                if (data.counts) {
                    setTextIfChanged('ordersCountTotal', data.counts.total);
                    setTextIfChanged('ordersCountPendingVerification', data.counts.pending_verification);
                    setTextIfChanged('ordersCountPaid', data.counts.paid);
                    setTextIfChanged('ordersCountRejectedPending', data.counts.rejected_or_pending);
                }
                setHtmlIfChanged(document.getElementById('ordersTableBody'), data.rows_html);
                setHtmlIfChanged(document.getElementById('ordersTableFooter'), data.pagination_html);
                return;
            }

            if (channel === 'order_show') {
                setHtmlIfChanged(document.getElementById('orderPageActionsContainer'), data.actions_html);
                setHtmlIfChanged(document.getElementById('orderShowInfoSection'), data.info_html);
                setHtmlIfChanged(document.getElementById('orderShowOfficialTxSection'), data.official_tx_html);
                setHtmlIfChanged(document.getElementById('orderShowHistorySection'), data.history_html);
                reconcileOrderModals(document.getElementById('orderShowModalsSection'), data.modals_html);

                const actionsCard = document.getElementById('adminOrderActionsCard');
                if (actionsCard && (data.is_paid || data.is_cancelled)) {
                    const activeInside = document.activeElement && actionsCard.contains(document.activeElement);
                    if (!activeInside) {
                        actionsCard.classList.add('d-none');
                    }
                }
                return;
            }

            if (channel === 'pay_index') {
                if (data.summary) {
                    setTextIfChanged('payTotalCount', data.summary.total_count);
                    setTextIfChanged('payInCount', data.summary.in_count);
                    setTextIfChanged('payOutCount', data.summary.out_count);
                    setTextIfChanged('payLastSyncStatus', data.summary.last_sync_status);
                    setTextIfChanged('payLastSyncSub', data.summary.last_sync_sub);
                }
                setHtmlIfChanged(document.getElementById('payTableBody'), data.rows_html);
                setHtmlIfChanged(document.getElementById('payTableFooter'), data.pagination_html);
                return;
            }

            if (channel === 'binance_internal_index') {
                if (data.summary) {
                    setTextIfChanged('internalConnValue', data.summary.conn_status);
                    setTextIfChanged('internalTotalCount', data.summary.total_count);
                    setTextIfChanged('internalTotalReceived', data.summary.total_received_label);
                    setTextIfChanged('internalTotalSub', data.summary.total_sub);
                    setTextIfChanged('internalLastSyncStatus', data.summary.last_sync_status);
                    setTextIfChanged('internalLastSyncSub', data.summary.last_sync_sub);
                }
                setHtmlIfChanged(document.getElementById('internalTableBody'), data.rows_html);
                setHtmlIfChanged(document.getElementById('internalTableFooter'), data.pagination_html);
                return;
            }

            if (channel === 'synchronization_index') {
                setTextIfChanged('syncPendingJobsCount', data.pending_jobs_count);
                setTextIfChanged('syncLastStartedAt', data.last_started_at);
                setHtmlIfChanged(document.getElementById('syncLogsTableBody'), data.rows_html);
                setHtmlIfChanged(document.getElementById('syncLogsTableFooter'), data.pagination_html);
                return;
            }

            if (channel === 'sales_index') {
                if (data.kpis) {
                    setTextIfChanged('salesTotalRevenue', data.kpis.total_revenue);
                    setTextIfChanged('salesTotalCount', data.kpis.total_count);
                    setTextIfChanged('salesCompletedCount', data.kpis.completed_count);
                    setTextIfChanged('salesVerifiedHint', data.kpis.verified_hint);
                    setTextIfChanged('salesAverageTicket', data.kpis.average_ticket);
                }
                setHtmlIfChanged(document.getElementById('salesTableBody'), data.rows_html);
                setHtmlIfChanged(document.getElementById('salesTableFooter'), data.pagination_html);
                return;
            }

            if (channel === 'dashboard') {
                if (data.kpis) {
                    setTextIfChanged('dashSalesTotal', data.kpis.sales_total);
                    setTextIfChanged('dashSalesAllTime', data.kpis.sales_all_time);
                    setTextIfChanged('dashPendingOrders', data.kpis.pending_orders);
                    setTextIfChanged('dashPendingVerification', data.kpis.pending_verification);
                    setTextIfChanged('dashPaidOrders', data.kpis.paid_orders);
                    setTextIfChanged('dashCompletedOrders', data.kpis.completed_orders);
                    setTextIfChanged('dashPublishedProducts', data.kpis.published_products);
                    setTextIfChanged('dashAvailableProducts', data.kpis.available_products);
                    setTextIfChanged('dashPmPayCount', data.kpis.pm_pay_count);
                    setTextIfChanged('dashPmPayTotal', data.kpis.pm_pay_total);
                    setTextIfChanged('dashPmInternalCount', data.kpis.pm_internal_count);
                    setTextIfChanged('dashPmInternalTotal', data.kpis.pm_internal_total);
                    setTextIfChanged('dashLastSyncText', data.kpis.last_sync);
                }
                setHtmlIfChanged(document.getElementById('dashLatestOrdersBody'), data.latest_orders_html);
                setHtmlIfChanged(document.getElementById('dashLatestPaymentsBody'), data.latest_payments_html);
                setHtmlIfChanged(document.getElementById('dashRecentActivityList'), data.recent_activity_html);

                if (data.charts && window.bnDashboardCharts) {
                    const salesChart = window.bnDashboardCharts.dailySales;
                    if (salesChart && data.charts.daily_sales) {
                        const ds = data.charts.daily_sales;
                        salesChart.data.labels = ds.labels?.length ? ds.labels : ['Sin datos'];
                        salesChart.data.datasets[0].data = ds.revenues?.length ? ds.revenues : [0];
                        salesChart.data.datasets[1].data = ds.orders?.length ? ds.orders : [0];
                        salesChart.update('none');
                    }

                    const statusChart = window.bnDashboardCharts.orderStatuses;
                    if (statusChart && data.charts.order_statuses) {
                        const os = data.charts.order_statuses;
                        statusChart.data.labels = os.labels?.length ? os.labels : ['Sin pedidos'];
                        statusChart.data.datasets[0].data = os.counts?.length ? os.counts : [1];
                        statusChart.data.datasets[0].backgroundColor = os.counts?.length
                            ? ['#0ecb81', '#f0b90b', '#3861fb', '#f6465d', '#2b3139', '#a3a8b3']
                            : ['#2b3139'];
                        statusChart.update('none');
                    }
                }
            }
        };

        const checkSnapshot = async (force = false) => {
            if (!force && document.visibilityState === 'hidden') return;
            if (inFlight) {
                if (force) pendingForce = true;
                return;
            }

            inFlight = true;
            try {
                const params = new URLSearchParams(window.location.search || '');
                params.set('channel', channel);
                params.set('since_version', currentVersion);
                if (orderId) params.set('order_id', orderId);
                if (force) params.set('force', '1');

                const resp = await fetch(`${snapshotUrl}?${params.toString()}`, {
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin',
                });

                if (!resp.ok) return;
                const data = await resp.json();

                if (data.version) {
                    currentVersion = String(data.version);
                    container.setAttribute('data-live-version', currentVersion);
                }

                if (data.changed) {
                    applyPayload(data);
                }
            } catch (_) {
                // Silenciar fallos puntuales de red y reintentar en el próximo ciclo
            } finally {
                inFlight = false;
                if (pendingForce) {
                    pendingForce = false;
                    checkSnapshot(true);
                }
            }
        };

        window.bnTriggerLiveCheck = (force = false) => checkSnapshot(Boolean(force));

        setInterval(() => checkSnapshot(false), 3500);
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                checkSnapshot(false);
            }
        });
        window.addEventListener('focus', () => checkSnapshot(false));
    });
})();
