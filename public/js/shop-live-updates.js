(() => {
    const container = document.getElementById('shopLiveContainer');
    if (!container) return;

    const liveUrl = container.dataset.liveUrl;
    if (!liveUrl) return;

    let currentVersion = container.dataset.liveVersion || '';
    let currentCartHash = container.dataset.cartHash || '';
    let currentRecentOrdersHash = '';
    const searchTerm = container.dataset.search || '';
    let inFlight = false;
    let pollTimer = null;
    let purchaseActive = false;
    let pendingSnapshotPayload = null;
    let pendingForceRefresh = false;

    const grid = document.getElementById('shopProductsGrid');
    const catalogCountEl = document.getElementById('shopCatalogCount');
    const cartSection = document.getElementById('shopCartSection');
    const cartCardBody = document.getElementById('shopCartCardBody');
    const cartCountBadge = document.getElementById('shopCartCountBadge');
    const noticeBox = document.getElementById('shopLiveNoticeBox');
    const noticeList = document.getElementById('shopLiveNoticeList');
    const recentOrdersCard = document.getElementById('shopRecentOrdersCard');
    const recentOrdersList = document.getElementById('shopRecentOrdersList');

    const isInteractionFocused = () => {
        const active = document.activeElement;
        if (!active) return false;
        if (cartSection && cartSection.contains(active) && active.matches('input, button, select, textarea')) {
            return true;
        }
        if (grid && grid.contains(active) && active.matches('input[name="quantity"]')) {
            return true;
        }
        return false;
    };

    const isPurchaseInProgress = () => {
        if (purchaseActive) return true;
        const payModal = document.getElementById('checkoutPaymentModal');
        if (payModal && payModal.classList.contains('show')) return true;
        const cancelledModal = document.getElementById('orderCancelledNotificationModal');
        if (cancelledModal && cancelledModal.classList.contains('show')) return true;
        return isInteractionFocused();
    };

    const setPendingFlag = (pending) => {
        if (pending) {
            container.dataset.livePending = '1';
        } else {
            delete container.dataset.livePending;
        }
    };

    const renderNotices = (notices) => {
        if (!Array.isArray(notices) || notices.length === 0 || !noticeBox || !noticeList) {
            return;
        }

        notices.forEach((notice) => {
            if (!notice || !notice.message) return;
            const item = document.createElement('div');
            item.className = 'd-flex align-items-start gap-2 small';

            const icon = document.createElement('i');
            if (notice.type === 'unavailable') {
                icon.className = 'bi bi-exclamation-triangle-fill text-danger mt-1';
            } else if (notice.type === 'restocked') {
                icon.className = 'bi bi-check-circle-fill text-success mt-1';
            } else {
                icon.className = 'bi bi-info-circle-fill text-warning mt-1';
            }

            const text = document.createElement('span');
            text.textContent = String(notice.message);

            item.appendChild(icon);
            item.appendChild(text);
            noticeList.appendChild(item);
        });

        while (noticeList.children.length > 5) {
            noticeList.removeChild(noticeList.firstElementChild);
        }

        noticeBox.classList.remove('d-none');
    };

    const reconcileProducts = (productsHtml, catalogCount) => {
        if (!grid) return;

        const tpl = document.createElement('template');
        tpl.innerHTML = productsHtml || '';

        const incomingCards = Array.from(tpl.content.querySelectorAll('[data-product-id]'));
        const emptyPlaceholder = tpl.content.querySelector('#shopEmptyCatalogCard');
        const incomingIds = new Set(incomingCards.map((el) => el.dataset.productId));

        Array.from(grid.querySelectorAll('[data-product-id]')).forEach((existing) => {
            if (!incomingIds.has(existing.dataset.productId)) {
                existing.remove();
            }
        });

        const existingEmpty = grid.querySelector('#shopEmptyCatalogCard');
        if (incomingCards.length > 0 && existingEmpty) {
            existingEmpty.remove();
        }

        if (incomingCards.length === 0) {
            if (!existingEmpty && emptyPlaceholder) {
                grid.innerHTML = '';
                grid.appendChild(emptyPlaceholder.cloneNode(true));
            }
        } else {
            incomingCards.forEach((incomingCard, idx) => {
                const pid = incomingCard.dataset.productId;
                const existingCard = grid.querySelector(`[data-product-id="${CSS.escape(pid)}"]`);
                const nextNode = incomingCard.cloneNode(true);

                if (!existingCard) {
                    const refNode = grid.children[idx] || null;
                    grid.insertBefore(nextNode, refNode);
                    return;
                }

                if (existingCard.dataset.productHash !== nextNode.dataset.productHash) {
                    const oldQtyInput = existingCard.querySelector('input[name="quantity"]');
                    const preservedQty = oldQtyInput ? oldQtyInput.value : null;
                    const wasFocused = oldQtyInput && document.activeElement === oldQtyInput;
                    const oldImgSrc = existingCard.dataset.imageSrc || '';
                    const newImgSrc = nextNode.dataset.imageSrc || '';

                    // Conservar la etiqueta img existente si la URL versionada no cambió para evitar parpadeos
                    if (oldImgSrc !== '' && oldImgSrc === newImgSrc) {
                        const existingImg = existingCard.querySelector('.shop-product-media img');
                        const incomingMedia = nextNode.querySelector('.shop-product-media');
                        if (existingImg && incomingMedia) {
                            incomingMedia.innerHTML = '';
                            incomingMedia.appendChild(existingImg.cloneNode(true));
                        }
                    }

                    const newQtyInput = nextNode.querySelector('input[name="quantity"]');
                    if (newQtyInput && preservedQty !== null && preservedQty !== '') {
                        newQtyInput.value = preservedQty;
                    }

                    existingCard.replaceWith(nextNode);

                    if (wasFocused) {
                        const replacedQty = nextNode.querySelector('input[name="quantity"]');
                        replacedQty?.focus();
                    }
                } else {
                    const currentAtIdx = grid.children[idx];
                    if (currentAtIdx !== existingCard) {
                        grid.insertBefore(existingCard, currentAtIdx || null);
                    }
                }
            });
        }

        if (catalogCountEl && typeof catalogCount === 'number') {
            catalogCountEl.textContent = `${catalogCount} ${catalogCount === 1 ? 'producto' : 'productos'}`;
        }
    };

    const applyCartUpdate = (payload) => {
        if (!cartCardBody) return;
        if (payload.cart_hash !== currentCartHash) {
            cartCardBody.innerHTML = payload.cart_html || '';
            currentCartHash = payload.cart_hash || '';
        }

        if (cartCountBadge && typeof payload.cart_items_count === 'number') {
            cartCountBadge.textContent = `${payload.cart_items_count} ítem(s)`;
        }
    };

    const applyRecentOrdersUpdate = (payload) => {
        if (!recentOrdersCard || !recentOrdersList) return;
        if (typeof payload.recent_orders_html !== 'string') return;

        const nextHtml = payload.recent_orders_html;
        if (nextHtml === currentRecentOrdersHash) return;
        currentRecentOrdersHash = nextHtml;

        if ((payload.recent_orders_count || 0) > 0) {
            recentOrdersList.innerHTML = nextHtml;
            recentOrdersCard.classList.remove('d-none');
        } else {
            recentOrdersList.innerHTML = '';
            recentOrdersCard.classList.add('d-none');
        }
    };

    const applySnapshotPayload = (data) => {
        if (!data) return;

        const scrollX = window.scrollX;
        const scrollY = window.scrollY;

        reconcileProducts(data.products_html, data.catalog_count);
        applyCartUpdate(data);
        applyRecentOrdersUpdate(data);
        renderNotices(data.notices);

        pendingSnapshotPayload = null;
        setPendingFlag(false);

        if (Math.abs(window.scrollX - scrollX) > 2 || Math.abs(window.scrollY - scrollY) > 2) {
            window.scrollTo(scrollX, scrollY);
        }
    };

    const pollOnce = async (forceRefresh = false, bypassPurchaseGuard = false) => {
        if (inFlight) {
            if (forceRefresh) pendingForceRefresh = true;
            return;
        }
        inFlight = true;

        try {
            const url = new URL(liveUrl, window.location.origin);
            if (!forceRefresh && currentVersion) {
                url.searchParams.set('since_version', currentVersion);
            }
            if (searchTerm) {
                url.searchParams.set('search', searchTerm);
            }

            const resp = await fetch(url.toString(), {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                cache: 'no-store',
            });

            if (!resp.ok) return;
            const data = await resp.json();
            if (!data || !data.changed) return;

            currentVersion = data.version || currentVersion;

            if (!bypassPurchaseGuard && isPurchaseInProgress()) {
                pendingSnapshotPayload = data;
                setPendingFlag(true);
                return;
            }

            applySnapshotPayload(data);
        } catch (_) {
            // Reintentar silenciosamente en el siguiente ciclo
        } finally {
            inFlight = false;
            if (pendingForceRefresh && !isPurchaseInProgress()) {
                const retryForce = pendingForceRefresh;
                pendingForceRefresh = false;
                if (retryForce) {
                    pollOnce(true, false);
                }
            }
        }
    };

    const flushPendingUpdates = (forceRefresh = false) => {
        if (isPurchaseInProgress()) {
            if (forceRefresh) pendingForceRefresh = true;
            return;
        }

        if (forceRefresh) {
            pendingForceRefresh = false;
            pendingSnapshotPayload = null;
            setPendingFlag(false);
            pollOnce(true, false);
            return;
        }

        if (pendingSnapshotPayload) {
            const queued = pendingSnapshotPayload;
            pendingSnapshotPayload = null;
            applySnapshotPayload(queued);
        }
    };

    const scheduleInteractionFlush = () => {
        if (!pendingSnapshotPayload && !pendingForceRefresh) return;
        setTimeout(() => {
            if (!isPurchaseInProgress()) {
                flushPendingUpdates(pendingForceRefresh);
            }
        }, 90);
    };

    cartSection?.addEventListener('focusout', scheduleInteractionFlush);
    grid?.addEventListener('focusout', scheduleInteractionFlush);

    window.shopLiveSetPurchaseActive = (active, options = {}) => {
        purchaseActive = Boolean(active);
        if (!purchaseActive) {
            setTimeout(() => {
                if (!isPurchaseInProgress()) {
                    flushPendingUpdates(Boolean(options.forceRefresh || pendingForceRefresh));
                }
            }, 60);
        }
    };

    window.shopLiveRefresh = () => flushPendingUpdates(true);
    window.shopLiveGetState = () => ({
        purchaseActive,
        inProgress: isPurchaseInProgress(),
        hasPendingUpdate: Boolean(pendingSnapshotPayload),
        currentVersion,
    });
    window.showShopLiveAlert = (type, message) => {
        renderNotices([{ type: type === 'error' ? 'unavailable' : 'price_changed', message }]);
    };

    pollTimer = setInterval(() => {
        if (document.visibilityState === 'visible') {
            pollOnce(false, false);
        }
    }, 3500);

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            pollOnce(false, false);
        }
    });

    window.addEventListener('focus', () => {
        if (document.visibilityState === 'visible') {
            pollOnce(false, false);
        }
    });
})();
