// ============================================================
// File: assets/js/admin.js — V4
// Changes vs V3:
//   • openStationModal uses ?id= single-station fetch (returns .station)
//   • device edit/unpair/delete now work (backend POST handler restored)
// ============================================================
window.Admin = (function () {
    'use strict';

    const CSRF     = (window.ADMIN_CSRF || document.getElementById('csrfToken')?.value) || '';
    const CURRENCY = document.getElementById('currencySymbol')?.value || '₱';

    let adminMap = null;
    let adminMarker = null;
    let adminStationsLayer = null;
    let adminScannedLayer = null;
    let adminStationsCache = [];
    let priceFuelTypes = [];

    let currentRequestTab = 'pending';
    let currentRequestPage = 1;
    let currentStationPage = 1;
    let devicePage = 1;
    let deviceStationsCache = [];
    let activityChart = null;

    function toast(msg, type) {
        const el = document.getElementById('toast');
        if (!el) return;
        el.textContent = msg;
        el.className = 'toast show ' + (type || '');
        clearTimeout(el._t);
        
        // Keep it on screen for 5 seconds if it's an error/warning, otherwise 3 seconds
        const duration = type === 'error' ? 5000 : 3000; 
        
        el._t = setTimeout(() => { el.className = 'toast ' + (type || ''); }, duration);
    }
    function escapeHtml(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }
    function fmtPrice(p) { return p == null || p === '' ? '—' : CURRENCY + Number(p).toFixed(2); }
    function fmtDateTime(s) { if (!s) return '—'; try { const d = new Date(String(s).replace(' ', 'T')); return d.toLocaleString(undefined, { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' }); } catch (e) { return s; } }
    function fmtDateShort(s) { if (!s) return '—'; try { return new Date(String(s).replace(' ', 'T')).toLocaleDateString(); } catch (e) { return s; } }

    async function api(url, options = {}) {
        // This line is critical: It attaches the CSRF token to every request
        options.headers = Object.assign({ 
            'X-CSRF-Token': CSRF, 
            'Content-Type': 'application/json' 
        }, options.headers || {});
        
        if (options.body && typeof options.body !== 'string') {
            options.body = JSON.stringify(options.body);
        }

        const res = await fetch(url, options);
        let data = {};
        try { data = await res.json(); } catch (e) {}
        
        if (!res.ok || data.success === false) {
            throw new Error(data.message || ('HTTP ' + res.status));
        }
        return data;
    }

    function renderPager(id, current, total, fnName) {
        const el = document.getElementById(id); if (!el) return;
        if (total <= 1) { el.innerHTML = ''; return; }
        let html = '';
        if (current > 1) html += `<button onclick="${fnName}(1)">«</button>`;
        for (let i = Math.max(1, current - 2); i <= Math.min(total, current + 2); i++) html += `<button class="${i === current ? 'active' : ''}" onclick="${fnName}(${i})">${i}</button>`;
        if (current < total) html += `<button onclick="${fnName}(${total})">»</button>`;
        el.innerHTML = html;
    }
    function debounce(fn, ms) { let t; return (...args) => { clearTimeout(t); t = setTimeout(() => fn(...args), ms); }; }

    // ===== DASHBOARD =====
    function setText(id, v) { const el = document.getElementById(id); if (el) el.textContent = v; }
    async function loadDashboard() {
        try {
            const res = await api('api/admin/dashboard_stats.php');
            const s = res.stats;
            setText('kpiUsers', s.total_users); setText('kpiStations', s.total_stations); setText('kpiDevices', s.total_devices);
            setText('kpiPending', s.pending_requests); setText('kpiApproved', s.approved_requests); setText('kpiDeclined', s.declined_requests);
            const badge = document.getElementById('pendingBadge');
            if (badge) { badge.textContent = s.pending_requests; badge.style.display = s.pending_requests > 0 ? 'inline-block' : 'none'; }
            renderActivityChart(s.chart || []); renderRecentActivity(s.recent_activity || []);
        } catch (e) { console.error(e); }
    }
    function renderActivityChart(series) {
        const ctx = document.getElementById('activityChart'); if (!ctx || !window.Chart) return;
        const labels = series.map(d => new Date(d.date).toLocaleDateString(undefined, { month: 'short', day: 'numeric' }));
        if (activityChart) activityChart.destroy();
        activityChart = new Chart(ctx, {
            type: 'bar', data: { labels, datasets: [
                { label: 'Users', data: series.map(d => d.users || 0), backgroundColor: '#22c55e', borderRadius: 6 },
                { label: 'Stations', data: series.map(d => d.stations || 0), backgroundColor: '#3b82f6', borderRadius: 6 },
                { label: 'Requests', data: series.map(d => d.requests || 0), backgroundColor: '#eab308', borderRadius: 6 }
            ]}, options: { responsive: true, plugins: { legend: { labels: { color: '#8b92a5' } } }, scales: { x: { ticks: { color: '#8b92a5' }, grid: { display: false } }, y: { beginAtZero: true, ticks: { color: '#8b92a5' }, grid: { color: 'rgba(255,255,255,0.05)' } } } }
        });
    }
    function renderRecentActivity(entries) {
        const el = document.getElementById('recentActivity');
        if (!entries.length) { el.innerHTML = '<p class="empty-state" style="padding:20px; text-align:center; color:var(--text-muted);">No activity yet.</p>'; return; }
        el.innerHTML = entries.map(e => `<div class="activity-item"><div class="activity-icon"><i class="fa-solid fa-bolt"></i></div><div class="activity-body"><strong>${escapeHtml(e.admin_name)} — ${escapeHtml(e.action)}</strong><span>${fmtDateTime(e.created_at)}</span></div></div>`).join('');
    }

    // ===== STATIONS =====
    function initMap() {
        if (adminMap) { setTimeout(() => { try { adminMap.invalidateSize(); } catch (e) {} }, 200); return; }
        const el = document.getElementById('adminStationMap'); if (!el || !window.L) return;

        adminMap = L.map('adminStationMap', { center: [10.3023, 123.9555], zoom: 13 });
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(adminMap);

        adminStationsLayer = L.layerGroup().addTo(adminMap);
        adminScannedLayer  = L.layerGroup().addTo(adminMap);

        adminMap.on('click', (e) => {
            const modal = document.getElementById('stationModal');
            if (modal && modal.classList.contains('hidden')) {
                openStationModal({ lat: e.latlng.lat, lng: e.latlng.lng });
            }
        });

        setTimeout(() => { try { adminMap.invalidateSize(); } catch (e) {} }, 250);
    }

    async function locateMe() {
        if (!adminMap) return;
        const btn = document.getElementById('locateMeBtn');
        const originalHtml = btn.innerHTML;
        if (!navigator.geolocation) {
            toast('Geolocation is not supported by your browser.', 'error');
            return;
        }
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Locating...';
        btn.disabled = true;
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                const lat = pos.coords.latitude;
                const lng = pos.coords.longitude;
                adminMap.setView([lat, lng], 15);
                const userIcon = L.divIcon({
                    html: `<div style="background:#3b82f6;width:24px;height:24px;border-radius:50%;border:3px solid #fff;box-shadow:0 0 10px rgba(59,130,246,0.8);display:flex;align-items:center;justify-content:center;"><i class="fas fa-street-view" style="font-size:12px;color:#fff;"></i></div>`,
                    className: 'user-location-marker', iconSize: [24, 24], iconAnchor: [12, 12]
                });
                if (window._userLocationMarker) adminMap.removeLayer(window._userLocationMarker);
                window._userLocationMarker = L.marker([lat, lng], { icon: userIcon, zIndexOffset: 1000 })
                    .addTo(adminMap)
                    .bindPopup("<b>Your Location</b><br>You can click 'Scan Map Area' now.")
                    .openPopup();
                toast('Location found!', 'success');
                btn.innerHTML = originalHtml;
                btn.disabled = false;
            },
            () => {
                toast('Location permission denied or unavailable.', 'error');
                btn.innerHTML = originalHtml;
                btn.disabled = false;
            },
            { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
        );
    }

    async function scanMapCenter() {
        if (!adminMap) return;
        const center = adminMap.getCenter();
        const radius = document.getElementById('scanRadiusSelect')?.value || 5000;
        const loader = document.getElementById('scanLoading');
        loader.classList.remove('hidden');
        adminScannedLayer.clearLayers();
        try {
            const res = await fetch(`api/admin/scan_stations.php?lat=${center.lat}&lng=${center.lng}&radius=${radius}`);
            const data = await res.json();
            if (!data.success) throw new Error(data.message);
            if (data.stations.length === 0) {
                toast('No gas stations found in this area. Try increasing the range.', 'error');
                return;
            }
            let alreadySavedCount = 0;
            data.stations.forEach(s => {
                const existing = adminStationsCache.find(saved =>
                    saved.name.toLowerCase().trim() === s.name.toLowerCase().trim() &&
                    Math.abs(parseFloat(saved.lat) - parseFloat(s.lat)) < 0.0001 &&
                    Math.abs(parseFloat(saved.lng) - parseFloat(s.lng)) < 0.0001
                );
                let markerColor = '#3b82f6'; let markerIcon = 'fa-search'; let tooltipText = `Found: ${s.name}`;
                if (existing) { markerColor = '#22c55e'; markerIcon = 'fa-check'; tooltipText = `Saved: ${s.name}`; alreadySavedCount++; }
                const icon = L.divIcon({
                    html: `<div style="background:${markerColor};width:20px;height:20px;border-radius:50%;border:2px solid #fff;display:flex;align-items:center;justify-content:center;box-shadow:0 2px 6px rgba(0,0,0,0.4);"><i class="fas ${markerIcon}" style="font-size:10px;color:#fff;"></i></div>`,
                    className: 'scanned-marker', iconSize: [20, 20], iconAnchor: [10, 10]
                });
                const marker = L.marker([s.lat, s.lng], { icon }).addTo(adminScannedLayer).bindTooltip(tooltipText);
                marker.on('click', () => {
                    marker.setIcon(L.divIcon({
                        html: `<div style="background:#22c55e;width:20px;height:20px;border-radius:50%;border:2px solid #fff;display:flex;align-items:center;justify-content:center;"><i class="fas fa-check" style="font-size:10px;color:#fff;"></i></div>`,
                        className: 'saved-marker', iconSize: [20, 20], iconAnchor: [10, 10]
                    }));
                    if (existing) openStationModal(existing);
                    else openStationModal(s);
                });
            });
            if (alreadySavedCount > 0) toast(`Found ${data.stations.length} stations. ${alreadySavedCount} are already saved.`, 'success');
            else toast(`Found ${data.stations.length} new stations!`, 'success');
            if (radius >= 10000) adminMap.setZoom(11);
        } catch (e) {
            toast(e.message, 'error');
        } finally {
            loader.classList.add('hidden');
        }
    }

    async function loadStations(page) {
        currentStationPage = page || 1;
        const tbody = document.getElementById('stationsTable');
        if (tbody) tbody.innerHTML = '<tr><td colspan="6" class="empty-state">Loading…</td></tr>';
        try {
            const qs = new URLSearchParams({
                q: document.getElementById('stationSearchAdmin')?.value || '',
                status: document.getElementById('stationStatusFilter')?.value || 'all',
                page: currentStationPage,
                limit: 100,
                _t: String(Date.now())
            });
            const data = await api('api/admin/stations.php?' + qs.toString(), { cache: 'no-store' });
            adminStationsCache = data.rows || [];
            renderStationsTable(adminStationsCache);
            renderPager('stationsPager', data.page || 1, data.pages || 1, 'Admin.loadStations');
            if (adminStationsLayer) {
                adminStationsLayer.clearLayers();
                adminStationsCache.forEach(s => {
                    const icon = L.divIcon({
                        html: `<div style="background:#22c55e;width:20px;height:20px;border-radius:50%;border:2px solid #fff;display:flex;align-items:center;justify-content:center;"><i class="fas fa-gas-pump" style="font-size:10px;color:#fff;"></i></div>`,
                        className: 'admin-station-marker', iconSize: [20, 20], iconAnchor: [10, 10]
                    });
                    L.marker([s.lat, s.lng], { icon }).addTo(adminStationsLayer).on('click', () => openStationModal(s));
                });
            }
        } catch (e) {
            if (tbody) tbody.innerHTML = `<tr><td colspan="6" class="empty-state" style="color:#ef4444;">${escapeHtml(e.message)}</td></tr>`;
        }
    }

    function renderStationsTable(rows) {
        const tbody = document.getElementById('stationsTable'); if (!tbody) return;
        if (!rows.length) { tbody.innerHTML = '<tr><td colspan="6" class="empty-state">No stations saved.</td></tr>'; return; }
        tbody.innerHTML = rows.map(s => {
            const prices = (s.prices || []).map(p => `<span class="badge" style="background:rgba(59,130,246,0.15); color:#3b82f6; margin:2px 4px 2px 0;">${escapeHtml(p.display_name)}: ${fmtPrice(p.price)}</span>`).join('') || '<span style="color:var(--text-muted);font-size:12px;">No prices</span>';
            const safeJson = JSON.stringify({ id: s.id, name: s.name, brand: s.brand, address: s.address, lat: s.lat, lng: s.lng, status: s.status, prices: s.prices }).replace(/'/g, "&#39;");
            return `
            <tr>
                <td><strong>${escapeHtml(s.name)}</strong></td>
                <td>${escapeHtml(s.brand || '—')}</td>
                <td>${escapeHtml(s.address)}</td>
                <td>${prices}</td>
                <td><span class="badge badge-${s.status}">${s.status}</span></td>
                <td>
                    <div class="actions-cell">
                        <button class="btn-icon price" onclick="Admin.jumpToPrices(${s.id})"><i class="fa-solid fa-tags"></i></button>
                        <button class="btn-icon edit" onclick='Admin.openStationModal(${safeJson})'><i class="fa-solid fa-pen"></i></button>
                        <button class="btn-icon delete" onclick="Admin.deleteStation(${s.id}, '${escapeHtml(s.name).replace(/'/g, "\\'")}')"><i class="fa-solid fa-trash"></i></button>
                    </div>
                </td>
            </tr>`;
        }).join('');
    }

    async function openStationModal(data) {
        initMap();
        const modal = document.getElementById('stationModal');
        if (!modal) return;

        let stationData = data;
        if (data && data.id) {
            try {
                const res = await fetch(`api/admin/stations.php?id=${data.id}&_t=${Date.now()}`, { cache: 'no-store' });
                const dbData = await res.json();
                if (dbData.success && dbData.station) {
                    stationData = dbData.station;
                }
            } catch (e) {
                console.error('Failed to fetch exact station data:', e);
            }
        }

        const isEdit = stationData && stationData.id;

        document.getElementById('stationModalTitle').textContent = isEdit ? 'Edit Station & Prices' : 'Save Scanned Station';
        document.getElementById('stationId').value = isEdit ? stationData.id : '';
        document.getElementById('stationName').value = stationData?.name || '';
        document.getElementById('stationBrand').value = stationData?.brand || '';
        document.getElementById('stationAddress').value = stationData?.address || '';
        document.getElementById('stationStatus').value = stationData?.status || 'active';

        const lat = stationData?.lat || (adminMap ? adminMap.getCenter().lat : 0);
        const lng = stationData?.lng || (adminMap ? adminMap.getCenter().lng : 0);
        document.getElementById('stationLat').value = Number(lat).toFixed(7);
        document.getElementById('stationLng').value = Number(lng).toFixed(7);

        ['regular', 'premium', 'diesel', 'kerosene'].forEach(f => { const el = document.getElementById('price_' + f); if (el) el.value = ''; });
        if (isEdit && stationData.prices) stationData.prices.forEach(p => { const el = document.getElementById('price_' + p.fuel); if (el) el.value = Number(p.price).toFixed(2); });

        if (adminMap) adminMap.setView([lat, lng], 16);
        modal.classList.remove('hidden');
    }

    function closeStationModal() { document.getElementById('stationModal')?.classList.add('hidden'); }

    async function ensureFuelTypes() {
        if (priceFuelTypes.length) return priceFuelTypes;
        try {
            const res = await fetch('api/admin/fuel_types.php?_t=' + Date.now(), { cache: 'no-store' });
            const data = await res.json();
            if (data && data.success && Array.isArray(data.fuel_types)) {
                priceFuelTypes = data.fuel_types;
            }
        } catch (e) { /* fallback below */ }
        return priceFuelTypes;
    }

    async function submitStationForm(e) {
        e.preventDefault();
        const id = document.getElementById('stationId').value;
        await ensureFuelTypes();
        const keyToId = {};
        priceFuelTypes.forEach(ft => {
            if (ft.key_name) keyToId[String(ft.key_name).toLowerCase()] = Number(ft.id);
        });
        const prices = {};
        const inputs = { regular: 'price_regular', premium: 'price_premium', diesel: 'price_diesel', kerosene: 'price_kerosene' };
        const fallbackIds = { regular: 1, premium: 2, diesel: 3, kerosene: 4 };
        for (const [key, inputId] of Object.entries(inputs)) {
            const val = parseFloat(document.getElementById(inputId).value);
            const fuelId = keyToId[key] || fallbackIds[key];
            if (!isNaN(val) && val > 0 && fuelId) prices[fuelId] = val;
        }
        const payload = {
            name: document.getElementById('stationName').value.trim(),
            brand: document.getElementById('stationBrand').value.trim(),
            address: document.getElementById('stationAddress').value.trim(),
            lat: parseFloat(document.getElementById('stationLat').value),
            lng: parseFloat(document.getElementById('stationLng').value),
            status: document.getElementById('stationStatus').value,
            prices: prices
        };
        try {
            if (id) {
                payload.id = parseInt(id, 10);
                await api('api/admin/stations.php', { method: 'PUT', body: payload });
                toast('Station updated', 'success');
            } else {
                await api('api/admin/save_scanned_station.php', { method: 'POST', body: payload });
                toast('New station saved!', 'success');
                adminScannedLayer.clearLayers();
            }
            closeStationModal();
            loadStations(currentStationPage);
            loadPriceDropdown();
        } catch (err) { toast(err.message, 'error'); }
    }

    async function deleteStation(id, name) {
        if (!confirm(`Archive station "${name}"?`)) return;
        try {
            await api('api/admin/stations.php?id=' + id, { method: 'DELETE' });
            toast('Station archived', 'success');
            loadStations(currentStationPage);
            loadPriceDropdown();
        } catch (err) { toast(err.message, 'error'); }
    }

    // ===== PRICES & REQUESTS =====
    let pendingPriceStationId = null;

    async function loadPriceDropdown(preselectId) {
        if (preselectId) pendingPriceStationId = String(preselectId);
        const sel = document.getElementById('priceStationSelect');
        if (!sel) return;
        const currentVal = pendingPriceStationId || sel.value;
        sel.innerHTML = '<option value="">Loading stations...</option>';
        try {
            const res = await fetch('api/admin/stations.php?status=active&limit=500&_t=' + Date.now(), { cache: 'no-store' });
            if (!res.ok) throw new Error("HTTP Error " + res.status);
            const data = await res.json();
            if (!data.success) throw new Error(data.message || "API Error");
            let html = '<option value="">— Choose a station —</option>';
            (data.rows || []).forEach(s => {
                let shortAddress = s.address ? s.address.split(',')[0] : 'No Address';
                let brandText = s.brand ? ` (${s.brand})` : '';
                html += `<option value="${s.id}">${escapeHtml(s.name)}${escapeHtml(brandText)} — ${escapeHtml(shortAddress)}</option>`;
            });
            sel.innerHTML = html;
            if (currentVal) {
                sel.value = String(currentVal);
                pendingPriceStationId = null;
                if (sel.value === String(currentVal)) loadPriceEditor(currentVal);
            }
        } catch (e) {
            console.error(e);
            sel.innerHTML = `<option value="">Error: ${escapeHtml(e.message)}</option>`;
        }
    }

    function formatPriceSourceBadge(p) {
        if (p.price == null) {
            return '<span style="display:inline-block;margin-left:6px;padding:2px 7px;border-radius:999px;font-size:0.72rem;background:rgba(148,163,184,0.18);color:#64748b;">Not set</span>';
        }
        if (Number(p.is_manual_override) === 0 || p.price_source === 'online_sync') {
            return '<span style="display:inline-block;margin-left:6px;padding:2px 7px;border-radius:999px;font-size:0.72rem;background:rgba(14,165,233,0.14);color:#0284c7;font-weight:600;">Online Sync</span>';
        }
        if (p.price_source === 'request_approved') {
            return '<span style="display:inline-block;margin-left:6px;padding:2px 7px;border-radius:999px;font-size:0.72rem;background:rgba(16,185,129,0.14);color:#059669;font-weight:600;">Rider Approved (Locked)</span>';
        }
        return '<span style="display:inline-block;margin-left:6px;padding:2px 7px;border-radius:999px;font-size:0.72rem;background:rgba(245,158,11,0.16);color:#d97706;font-weight:600;">Manual Override (Locked)</span>';
    }

    async function loadPriceEditor(stationId) {
        const container = document.getElementById('priceEditor'); if (!container) return;
        if (!stationId) { container.innerHTML = '<p class="empty-state">Choose a station above.</p>'; return; }
        container.innerHTML = '<p class="empty-state">Loading…</p>';
        try {
            const data = await api('api/admin/prices.php?station_id=' + encodeURIComponent(stationId) + '&_t=' + Date.now(), { cache: 'no-store' });
            container.innerHTML = (data.prices || []).map(p => {
                const isLocked = p.price != null && Number(p.is_manual_override) !== 0 && p.price_source !== 'online_sync';
                const unlockBtn = isLocked
                    ? `<button type="button" class="btn-outline" style="padding:6px 10px;font-size:0.78rem;white-space:nowrap;" title="Allow Online Sync to update this fuel row" onclick="Admin.unlockPriceOverride(${stationId}, ${p.fuel_type_id})"><i class="fa-solid fa-lock-open"></i> Allow Sync</button>`
                    : '';
                return `<div class="price-row" data-fuel="${p.fuel_type_id}"><div><label>${escapeHtml(p.display_name)}${formatPriceSourceBadge(p)}</label><div class="price-current">Current: <strong>${fmtPrice(p.price)}</strong></div></div><div style="display:flex;align-items:center;gap:8px;"><input type="number" step="0.01" class="input-inline price-input" data-fuel="${p.fuel_type_id}" value="${p.price != null ? Number(p.price).toFixed(2) : ''}"><button class="btn-icon edit" title="Save manual override" onclick="Admin.savePrice(${stationId}, ${p.fuel_type_id})"><i class="fa-solid fa-check"></i></button>${unlockBtn}</div></div>`;
            }).join('');
        } catch (e) { container.innerHTML = `<p class="empty-state" style="color:#ef4444;">${escapeHtml(e.message)}</p>`; }
    }

    async function savePrice(stationId, fuelTypeId) {
        const input = document.querySelector(`.price-input[data-fuel="${fuelTypeId}"]`); if (!input) return;
        const val = parseFloat(input.value); if (!isFinite(val) || val <= 0) { toast('Enter valid price', 'error'); return; }
        try {
            await api('api/admin/prices.php', { method: 'POST', body: { station_id: stationId, fuel_type_id: fuelTypeId, price: val } });
            toast('Manual override saved', 'success');
            loadPriceEditor(stationId);
            loadStations(currentStationPage);
            fetchOnlinePricesPreview(true);
        } catch (e) { toast(e.message, 'error'); }
    }

    async function unlockPriceOverride(stationId, fuelTypeId) {
        try {
            await api('api/admin/prices.php', { method: 'POST', body: { station_id: stationId, fuel_type_id: fuelTypeId, unlock_override: 1 } });
            toast('Row unlocked for online price sync', 'success');
            loadPriceEditor(stationId);
            fetchOnlinePricesPreview(true);
        } catch (e) { toast(e.message, 'error'); }
    }

    let lastOnlineSourceLabel = 'online_benchmark';
    const onlineSyncState = {
        data: null,
        strategy: 'brand_hybrid',
        view: 'branch',
        globalPrices: {},
        brandPrices: {},
        branchPrices: {},
        branchOverrides: {},
        checkedBranches: new Set()
    };

    function getStationLockSummary(st, fuelTypes) {
        const fts = fuelTypes || onlineSyncState.data?.fuel_types || [];
        let lockedCount = 0;
        let autoCount = 0;
        let missingCount = 0;
        fts.forEach(ft => {
            const cell = st?.fuels?.[String(ft.id)];
            if (!cell || cell.current_price == null) {
                missingCount++;
            } else if (Number(cell.is_manual_override) === 1) {
                lockedCount++;
            } else {
                autoCount++;
            }
        });
        const total = fts.length;
        const unlockedCount = autoCount + missingCount;
        let state = 'unlocked';
        if (lockedCount > 0 && unlockedCount === 0 && total > 0) {
            state = 'locked';
        } else if (lockedCount > 0) {
            state = 'partial';
        }
        return { lockedCount, autoCount, missingCount, unlockedCount, total, state };
    }

    function clampFuelPrice(val) {
        if (!isFinite(val)) return null;
        return Number(Math.max(10, Math.min(500, val)).toFixed(2));
    }

    function seedStrategyPrices(strategy, keepManualBranchOverrides = false) {
        const data = onlineSyncState.data;
        if (!data) return;

        if (!keepManualBranchOverrides) {
            onlineSyncState.branchOverrides = {};
        }

        const brands = data.brand_summaries || [];
        const branches = data.branches || [];
        const fts = data.fuel_types || [];

        onlineSyncState.brandPrices = {};
        brands.forEach(b => {
            const map = {};
            fts.forEach(ft => {
                const fid = String(ft.id);
                const cell = b.fuels?.[fid];
                let val = null;
                if (strategy === 'global_flat') {
                    val = onlineSyncState.globalPrices[fid] ?? ft.suggested_price;
                } else {
                    val = cell?.suggested_price ?? onlineSyncState.globalPrices[fid] ?? ft.suggested_price;
                }
                if (val != null && isFinite(Number(val))) {
                    map[fid] = clampFuelPrice(Number(val));
                }
            });
            onlineSyncState.brandPrices[b.brand] = map;
        });

        onlineSyncState.branchPrices = {};
        branches.forEach(st => {
            const sid = String(st.id);
            const map = {};
            fts.forEach(ft => {
                const fid = String(ft.id);
                const overrideVal = onlineSyncState.branchOverrides[sid]?.[fid];
                if (overrideVal != null) {
                    map[fid] = overrideVal;
                    return;
                }
                const cell = st.fuels?.[fid];
                let val = null;
                if (strategy === 'global_flat') {
                    val = onlineSyncState.globalPrices[fid] ?? cell?.uniform_suggested ?? null;
                } else if (strategy === 'branch_hybrid') {
                    val = cell?.branch_suggested ?? onlineSyncState.brandPrices[st.brand]?.[fid] ?? null;
                } else {
                    val = onlineSyncState.brandPrices[st.brand]?.[fid] ?? cell?.brand_suggested ?? null;
                }
                if (val != null && isFinite(Number(val))) {
                    map[fid] = clampFuelPrice(Number(val));
                }
            });
            onlineSyncState.branchPrices[sid] = map;
        });
    }

    function getFilteredSyncBrands() {
        const data = onlineSyncState.data;
        if (!data) return [];
        const brandFilter = (document.getElementById('onlineSyncBrandFilter')?.value || '').toLowerCase();
        const areaFilter = (document.getElementById('onlineSyncAreaFilter')?.value || '').toLowerCase();
        const q = (document.getElementById('onlineSyncSearch')?.value || '').trim().toLowerCase();

        return (data.brand_summaries || []).filter(b => {
            if (brandFilter && b.brand.toLowerCase() !== brandFilter) return false;
            if (areaFilter && !(b.areas || []).some(a => a.toLowerCase() === areaFilter)) return false;
            if (q && !b.brand.toLowerCase().includes(q) && !(b.areas || []).some(a => a.toLowerCase().includes(q))) {
                const hasBranchMatch = (data.branches || []).some(st =>
                    st.brand === b.brand && `${st.name} ${st.area} ${st.address}`.toLowerCase().includes(q)
                );
                if (!hasBranchMatch) return false;
            }
            return true;
        });
    }

    function getFilteredSyncBranches() {
        const data = onlineSyncState.data;
        if (!data) return [];
        const brandFilter = (document.getElementById('onlineSyncBrandFilter')?.value || '').toLowerCase();
        const areaFilter = (document.getElementById('onlineSyncAreaFilter')?.value || '').toLowerCase();
        const lockFilter = (document.getElementById('onlineSyncLockFilter')?.value || 'all').toLowerCase();
        const q = (document.getElementById('onlineSyncSearch')?.value || '').trim().toLowerCase();
        const fts = data.fuel_types || [];

        return (data.branches || []).filter(st => {
            if (brandFilter && (st.brand || '').toLowerCase() !== brandFilter) return false;
            if (areaFilter && (st.area || '').toLowerCase() !== areaFilter) return false;
            if (lockFilter !== 'all') {
                const lockInfo = getStationLockSummary(st, fts);
                if (lockInfo.state !== lockFilter) return false;
            }
            if (q) {
                const hay = `${st.name || ''} ${st.brand || ''} ${st.area || ''} ${st.address || ''}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });
    }

    function updateOnlineSyncSelectionSummary() {
        const el = document.getElementById('onlineSyncSelectionSummary');
        const checkedInfo = document.getElementById('onlineSyncCheckedInfo');
        const actionBar = document.getElementById('onlineSyncSelectionActions');
        const actionInfo = document.getElementById('onlineSyncSelectionBarInfo');
        const checkedCount = onlineSyncState.checkedBranches.size;

        if (checkedInfo) {
            checkedInfo.textContent = `${checkedCount} station(s) checked`;
        }

        const fts = onlineSyncState.data?.fuel_types || [];
        const branches = onlineSyncState.data?.branches || [];

        // Sync Check All checkbox state for visible rows
        const checkAllEl = document.getElementById('onlineSyncCheckAll');
        if (checkAllEl) {
            const visible = getFilteredSyncBranches();
            const checkedVisible = visible.filter(st => onlineSyncState.checkedBranches.has(Number(st.id))).length;
            checkAllEl.checked = visible.length > 0 && checkedVisible === visible.length;
            checkAllEl.indeterminate = checkedVisible > 0 && checkedVisible < visible.length;
        }

        if (actionBar) {
            if (checkedCount > 0) {
                actionBar.classList.remove('hidden');
                let selUnlocked = 0;
                let selLocked = 0;
                branches.forEach(st => {
                    if (!onlineSyncState.checkedBranches.has(Number(st.id))) return;
                    const info = getStationLockSummary(st, fts);
                    selUnlocked += info.unlockedCount;
                    selLocked += info.lockedCount;
                });
                if (actionInfo) {
                    actionInfo.innerHTML =
                        `<i class="fa-solid fa-square-check" style="color:#2563eb;"></i> ` +
                        `<strong>${checkedCount} station(s) selected</strong> &mdash; ` +
                        `<span style="color:#10b981;">${selUnlocked} unlocked row(s) will update</span>` +
                        (selLocked > 0 ? ` · <span style="color:#d97706;">${selLocked} locked row(s) skipped</span>` : '');
                }
            } else {
                actionBar.classList.add('hidden');
            }
        }

        if (!el || !onlineSyncState.data) return;

        const scope = document.getElementById('onlineSyncScope')?.value || 'all';
        const brandFilter = document.getElementById('onlineSyncBrandFilter')?.value || '';
        const areaFilter = document.getElementById('onlineSyncAreaFilter')?.value || '';
        let targetCount = branches.length;
        let scopeDesc = 'All active stations';

        if (scope === 'brand') {
            targetCount = brandFilter ? branches.filter(b => b.brand === brandFilter).length : 0;
            scopeDesc = brandFilter ? `Brand: ${brandFilter}` : 'Pick a brand in Filter Brand';
        } else if (scope === 'area') {
            targetCount = areaFilter ? branches.filter(b => b.area === areaFilter).length : 0;
            scopeDesc = areaFilter ? `Area: ${areaFilter}` : 'Pick an area in Filter Area';
        } else if (scope === 'branches') {
            targetCount = checkedCount;
            scopeDesc = 'Checked branches only';
        }

        const overrideCount = Object.values(onlineSyncState.branchOverrides).reduce((acc, m) => acc + Object.keys(m || {}).length, 0);
        const strategyLabels = {
            brand_hybrid: 'Brand-Tiered Hybrid',
            branch_hybrid: 'Branch-Specific Hybrid',
            global_flat: 'Uniform Global Benchmark'
        };
        el.innerHTML = `<strong>Scope:</strong> ${escapeHtml(scopeDesc)} (${targetCount} station(s)) &middot; <strong>Strategy:</strong> ${strategyLabels[onlineSyncState.strategy] || 'Hybrid'}` +
            (overrideCount > 0 ? ` &middot; <span style="color:#2563eb;font-weight:600;">${overrideCount} custom branch cell(s)</span>` : '');
    }

    function renderOnlineSyncMatrix() {
        const data = onlineSyncState.data;
        if (!data) return;
        const fts = data.fuel_types || [];
        const filteredBrands = getFilteredSyncBrands();
        const filteredBranches = getFilteredSyncBranches();

        const brandCountEl = document.getElementById('onlineSyncBrandCount');
        const branchCountEl = document.getElementById('onlineSyncBranchCount');
        if (brandCountEl) brandCountEl.textContent = String(filteredBrands.length);
        if (branchCountEl) branchCountEl.textContent = String(filteredBranches.length);

        const brandGrid = document.getElementById('onlineSyncBrandGrid');
        if (brandGrid) {
            if (!filteredBrands.length) {
                brandGrid.innerHTML = '<div style="grid-column:1/-1;color:var(--text-muted,#64748b);font-size:0.86rem;">No brands match the current filter.</div>';
            } else {
                brandGrid.innerHTML = filteredBrands.map(b => {
                    const bPrices = onlineSyncState.brandPrices[b.brand] || {};
                    const areasTxt = (b.areas || []).join(', ');
                    const inputsHtml = fts.map(ft => {
                        const fid = String(ft.id);
                        const cell = b.fuels?.[fid] || {};
                        const val = bPrices[fid] != null ? Number(bPrices[fid]).toFixed(2) : '';
                        const avgTxt = cell.brand_average != null ? `Avg ₱${Number(cell.brand_average).toFixed(2)}` : 'No avg';
                        const spreadTxt = cell.cebu_spread ? `${cell.cebu_spread > 0 ? '+' : ''}${Number(cell.cebu_spread).toFixed(2)}` : '±0.00';
                        return `
                            <div class="hybrid-mini-field">
                                <span><strong>${escapeHtml(ft.display_name)}</strong><em>${avgTxt} (${spreadTxt})</em></span>
                                <input type="number" step="0.01" min="10" max="500"
                                       class="hybrid-num"
                                       value="${val}"
                                       oninput="Admin.onBrandPriceEdit('${escapeHtml(b.brand).replace(/'/g, "\\'")}', '${fid}', this.value)" />
                            </div>`;
                    }).join('');

                    return `
                        <div class="hybrid-brand-card">
                            <div class="hybrid-brand-head">
                                <div>
                                    <div style="font-weight:700;font-size:0.95rem;">${escapeHtml(b.brand)}</div>
                                    <div style="font-size:0.74rem;color:var(--text-muted,#64748b);">${escapeHtml(areasTxt || 'Cebu')}</div>
                                </div>
                                <div style="display:flex;flex-direction:column;align-items:flex-end;gap:3px;">
                                    <span class="hybrid-pill">${b.station_count} branch${b.station_count === 1 ? '' : 'es'}</span>
                                    ${b.manual_overrides > 0 ? `<span class="hybrid-pill warn">${b.manual_overrides} locked</span>` : `<span class="hybrid-pill ok">Auto-syncable</span>`}
                                </div>
                            </div>
                            <div class="hybrid-brand-inputs">${inputsHtml}</div>
                        </div>`;
                }).join('');
            }
        }

        const lockSummaryEl = document.getElementById('onlineSyncLockSummary');
        if (lockSummaryEl) {
            let unlockedSt = 0, partialSt = 0, lockedSt = 0;
            (data.branches || []).forEach(st => {
                const info = getStationLockSummary(st, fts);
                if (info.state === 'locked') lockedSt++;
                else if (info.state === 'partial') partialSt++;
                else unlockedSt++;
            });
            lockSummaryEl.innerHTML =
                `<span class="hybrid-pill ok"><i class="fa-solid fa-lock-open"></i> ${unlockedSt} Not Locked</span> ` +
                (partialSt > 0 ? `<span class="hybrid-pill partial">${partialSt} Partial</span> ` : '') +
                `<span class="hybrid-pill warn"><i class="fa-solid fa-lock"></i> ${lockedSt} Locked</span>`;
        }

        const branchBody = document.getElementById('onlineSyncBranchBody');
        if (branchBody) {
            if (!filteredBranches.length) {
                branchBody.innerHTML = '<tr><td colspan="8" style="text-align:center;color:var(--text-muted,#64748b);">No branches match the current filter.</td></tr>';
            } else {
                const keyOrder = ['regular', 'premium', 'diesel', 'kerosene'];
                const ftByKey = {};
                fts.forEach(ft => { ftByKey[(ft.key_name || '').toLowerCase()] = ft; });

                branchBody.innerHTML = filteredBranches.map(st => {
                    const sid = String(st.id);
                    const checked = onlineSyncState.checkedBranches.has(Number(st.id)) ? 'checked' : '';
                    const stPrices = onlineSyncState.branchPrices[sid] || {};
                    const stOverrides = onlineSyncState.branchOverrides[sid] || {};
                    const lockInfo = getStationLockSummary(st, fts);

                    let lockBadgeHtml = `<span class="hybrid-pill ok"><i class="fa-solid fa-lock-open"></i> Not Locked</span>`;
                    if (lockInfo.state === 'locked') {
                        lockBadgeHtml = `<span class="hybrid-pill warn"><i class="fa-solid fa-lock"></i> Locked (${lockInfo.lockedCount}/${lockInfo.total})</span>`;
                    } else if (lockInfo.state === 'partial') {
                        lockBadgeHtml = `<span class="hybrid-pill partial"><i class="fa-solid fa-lock-open"></i> ${lockInfo.unlockedCount} Open · ${lockInfo.lockedCount} Locked</span>`;
                    }

                    const fuelCellsHtml = keyOrder.map(k => {
                        const ft = ftByKey[k];
                        if (!ft) return '<td>—</td>';
                        const fid = String(ft.id);
                        const cell = st.fuels?.[fid] || {};
                        const isLockedCell = cell.current_price != null && Number(cell.is_manual_override) === 1;
                        const val = isLockedCell
                            ? Number(cell.current_price).toFixed(2)
                            : (stPrices[fid] != null ? Number(stPrices[fid]).toFixed(2) : '');
                        const curTxt = cell.current_price != null ? `Now ₱${Number(cell.current_price).toFixed(2)}` : 'Missing';
                        const lockTag = isLockedCell
                            ? '<span style="color:#d97706;font-weight:700;"><i class="fa-solid fa-lock"></i> Locked</span>'
                            : (cell.current_price != null ? '<span style="color:#10b981;font-weight:600;">Not Locked</span>' : '<span style="color:#3b82f6;font-weight:600;">New</span>');
                        const isCustom = !isLockedCell && stOverrides[fid] != null;
                        return `
                            <td>
                                <div class="hybrid-branch-cell">
                                    <input type="number" step="0.01" min="10" max="500"
                                           class="hybrid-num${isLockedCell ? ' is-locked' : ''}"
                                           style="${isCustom ? 'border-color:#2563eb;box-shadow:0 0 0 1px rgba(37,99,235,0.25);' : ''}"
                                           value="${val}"
                                           ${isLockedCell ? 'readonly title="Locked manual override — skipped unless unlocked"' : ''}
                                           oninput="Admin.onBranchPriceEdit('${sid}', '${fid}', this.value)" />
                                    <span class="hybrid-branch-sub">${curTxt} · ${lockTag}${isCustom ? ' · Edited' : ''}</span>
                                </div>
                            </td>`;
                    }).join('');

                    return `
                        <tr>
                            <td><input type="checkbox" class="hybrid-check" ${checked} onchange="Admin.toggleBranchCheck(${st.id}, this.checked)" /></td>
                            <td>
                                <div style="font-weight:600;">${escapeHtml(st.name)}</div>
                                <span class="hybrid-pill">${escapeHtml(st.brand)}</span>
                            </td>
                            <td>${escapeHtml(st.area || 'Cebu')}</td>
                            <td>${lockBadgeHtml}</td>
                            ${fuelCellsHtml}
                        </tr>`;
                }).join('');
            }
        }

        updateOnlineSyncSelectionSummary();
    }

    function setOnlineSyncView(view) {
        onlineSyncState.view = view === 'branch' ? 'branch' : 'brand';
        document.getElementById('onlineSyncTabBrand')?.classList.toggle('active', onlineSyncState.view === 'brand');
        document.getElementById('onlineSyncTabBranch')?.classList.toggle('active', onlineSyncState.view === 'branch');
        document.getElementById('onlineSyncBrandWrap')?.classList.toggle('hidden', onlineSyncState.view !== 'brand');
        document.getElementById('onlineSyncBranchWrap')?.classList.toggle('hidden', onlineSyncState.view !== 'branch');
        if (onlineSyncState.data) {
            renderOnlineSyncMatrix();
        }
    }

    function setOnlineSyncStrategy(strategy) {
        onlineSyncState.strategy = ['brand_hybrid', 'branch_hybrid', 'global_flat'].includes(strategy) ? strategy : 'brand_hybrid';
        seedStrategyPrices(onlineSyncState.strategy, true);
        renderOnlineSyncMatrix();
    }

    function onOnlineSyncFilterChange() {
        renderOnlineSyncMatrix();
    }

    function resetOnlineSyncSuggestions() {
        if (!onlineSyncState.data) return;
        const fts = onlineSyncState.data.fuel_types || [];
        fts.forEach(ft => {
            if (ft.suggested_price != null) {
                onlineSyncState.globalPrices[String(ft.id)] = clampFuelPrice(Number(ft.suggested_price));
            }
        });
        document.querySelectorAll('.online-sync-input[data-fuel-id]').forEach(inp => {
            const v = onlineSyncState.globalPrices[inp.dataset.fuelId];
            if (v != null) inp.value = Number(v).toFixed(2);
        });
        seedStrategyPrices(onlineSyncState.strategy, false);
        renderOnlineSyncMatrix();
        toast('Reset hybrid brand & branch prices from benchmark', 'info');
    }

    function applyOnlineSyncOffset() {
        if (!onlineSyncState.data) return;
        const rawDelta = parseFloat(document.getElementById('onlineSyncAdjustVal')?.value || '0');
        const unit = document.getElementById('onlineSyncAdjustUnit')?.value || 'php';
        if (!isFinite(rawDelta) || Math.abs(rawDelta) < 0.0001) {
            toast('Enter a non-zero offset (+ or -) to apply', 'info');
            return;
        }
        const fts = onlineSyncState.data.fuel_types || [];
        const adjustVal = (v) => {
            const base = Number(v);
            if (!isFinite(base)) return v;
            const next = unit === 'pct' ? base * (1 + rawDelta / 100) : base + rawDelta;
            return clampFuelPrice(next);
        };

        if (onlineSyncState.view === 'branch') {
            const visibleBranches = getFilteredSyncBranches();
            visibleBranches.forEach(st => {
                const sid = String(st.id);
                if (!onlineSyncState.branchPrices[sid]) onlineSyncState.branchPrices[sid] = {};
                if (!onlineSyncState.branchOverrides[sid]) onlineSyncState.branchOverrides[sid] = {};
                fts.forEach(ft => {
                    const fid = String(ft.id);
                    const cur = onlineSyncState.branchPrices[sid][fid];
                    if (cur != null) {
                        const next = adjustVal(cur);
                        onlineSyncState.branchPrices[sid][fid] = next;
                        onlineSyncState.branchOverrides[sid][fid] = next;
                    }
                });
            });
            toast(`Adjusted ${visibleBranches.length} visible branch(es)`, 'success');
        } else {
            const visibleBrands = getFilteredSyncBrands();
            const visibleBrandNames = new Set(visibleBrands.map(b => b.brand));
            visibleBrands.forEach(b => {
                if (!onlineSyncState.brandPrices[b.brand]) onlineSyncState.brandPrices[b.brand] = {};
                fts.forEach(ft => {
                    const fid = String(ft.id);
                    const cur = onlineSyncState.brandPrices[b.brand][fid];
                    if (cur != null) {
                        onlineSyncState.brandPrices[b.brand][fid] = adjustVal(cur);
                    }
                });
            });
            (onlineSyncState.data.branches || []).forEach(st => {
                if (!visibleBrandNames.has(st.brand)) return;
                const sid = String(st.id);
                fts.forEach(ft => {
                    const fid = String(ft.id);
                    if (onlineSyncState.branchOverrides[sid]?.[fid] == null) {
                        onlineSyncState.branchPrices[sid][fid] = onlineSyncState.brandPrices[st.brand][fid];
                    }
                });
            });
            toast(`Adjusted ${visibleBrands.length} visible brand(s)`, 'success');
        }

        renderOnlineSyncMatrix();
    }

    function onBrandPriceEdit(brandName, fid, rawVal) {
        const val = parseFloat(rawVal);
        if (!onlineSyncState.brandPrices[brandName]) onlineSyncState.brandPrices[brandName] = {};
        if (isFinite(val) && val >= 10 && val <= 500) {
            const rounded = clampFuelPrice(val);
            onlineSyncState.brandPrices[brandName][fid] = rounded;
            (onlineSyncState.data?.branches || []).forEach(st => {
                if (st.brand === brandName && onlineSyncState.branchOverrides[String(st.id)]?.[fid] == null) {
                    if (!onlineSyncState.branchPrices[String(st.id)]) onlineSyncState.branchPrices[String(st.id)] = {};
                    onlineSyncState.branchPrices[String(st.id)][fid] = rounded;
                }
            });
        } else if (rawVal === '') {
            delete onlineSyncState.brandPrices[brandName][fid];
        }
        updateOnlineSyncSelectionSummary();
    }

    function onBranchPriceEdit(sid, fid, rawVal) {
        const val = parseFloat(rawVal);
        if (!onlineSyncState.branchPrices[sid]) onlineSyncState.branchPrices[sid] = {};
        if (!onlineSyncState.branchOverrides[sid]) onlineSyncState.branchOverrides[sid] = {};
        if (isFinite(val) && val >= 10 && val <= 500) {
            const rounded = clampFuelPrice(val);
            onlineSyncState.branchPrices[sid][fid] = rounded;
            onlineSyncState.branchOverrides[sid][fid] = rounded;
        } else if (rawVal === '') {
            delete onlineSyncState.branchOverrides[sid][fid];
        }
        updateOnlineSyncSelectionSummary();
    }

    function toggleBranchCheck(sid, checked) {
        const idNum = Number(sid);
        if (checked) onlineSyncState.checkedBranches.add(idNum);
        else onlineSyncState.checkedBranches.delete(idNum);
        updateOnlineSyncSelectionSummary();
    }

    function toggleAllOnlineBranches(checked) {
        getFilteredSyncBranches().forEach(st => {
            if (checked) onlineSyncState.checkedBranches.add(Number(st.id));
            else onlineSyncState.checkedBranches.delete(Number(st.id));
        });
        renderOnlineSyncMatrix();
    }

    function selectUnlockedBranches() {
        const fts = onlineSyncState.data?.fuel_types || [];
        let added = 0;
        getFilteredSyncBranches().forEach(st => {
            const info = getStationLockSummary(st, fts);
            if (info.unlockedCount > 0) {
                onlineSyncState.checkedBranches.add(Number(st.id));
                added++;
            } else {
                onlineSyncState.checkedBranches.delete(Number(st.id));
            }
        });
        renderOnlineSyncMatrix();
        toast(`Selected ${added} station(s) with unlocked or missing fuel rows`, 'info');
    }

    function clearBranchSelection() {
        onlineSyncState.checkedBranches.clear();
        renderOnlineSyncMatrix();
    }

    async function applyCheckedOnlineSync(syncMode = 'update_unlocked') {
        if (onlineSyncState.checkedBranches.size === 0) {
            toast('Select at least one station square first', 'error');
            return;
        }
        const scopeEl = document.getElementById('onlineSyncScope');
        const modeEl = document.getElementById('onlineSyncMode');
        if (scopeEl) scopeEl.value = 'branches';
        if (modeEl) modeEl.value = (syncMode === 'fill_missing') ? 'fill_missing' : 'update_unlocked';
        await applyOnlinePricesSync();
        onlineSyncState.checkedBranches.clear();
        updateOnlineSyncSelectionSummary();
    }

    function onGlobalPriceInput(fid, rawVal) {
        const val = parseFloat(rawVal);
        if (!isFinite(val) || val < 10 || val > 500) return;
        const prev = onlineSyncState.globalPrices[fid];
        const next = clampFuelPrice(val);
        onlineSyncState.globalPrices[fid] = next;

        if (onlineSyncState.strategy === 'global_flat') {
            seedStrategyPrices('global_flat', true);
            renderOnlineSyncMatrix();
        } else if (prev != null && isFinite(prev)) {
            const delta = next - prev;
            if (Math.abs(delta) >= 0.005) {
                Object.keys(onlineSyncState.brandPrices).forEach(br => {
                    if (onlineSyncState.brandPrices[br]?.[fid] != null) {
                        onlineSyncState.brandPrices[br][fid] = clampFuelPrice(onlineSyncState.brandPrices[br][fid] + delta);
                    }
                });
                (onlineSyncState.data?.branches || []).forEach(st => {
                    const sid = String(st.id);
                    if (onlineSyncState.branchOverrides[sid]?.[fid] == null && onlineSyncState.branchPrices[sid]?.[fid] != null) {
                        onlineSyncState.branchPrices[sid][fid] = clampFuelPrice(onlineSyncState.branchPrices[sid][fid] + delta);
                    }
                });
                renderOnlineSyncMatrix();
            }
        }
    }

    async function fetchOnlinePricesPreview(silent = false, retryAttempt = 0) {
        const metaEl = document.getElementById('onlineSyncMeta');
        const inputsEl = document.getElementById('onlineSyncInputs');
        const workbenchEl = document.getElementById('onlineSyncWorkbench');
        const btn = document.getElementById('btnFetchOnlinePrices');
        if (!metaEl || !inputsEl) return;

        if (!silent) {
            if (btn) btn.disabled = true;
            metaEl.innerHTML = retryAttempt > 0
                ? '<i class="fa-solid fa-spinner fa-spin"></i> Render ML server finished waking up — retrying online price fetch...'
                : '<i class="fa-solid fa-spinner fa-spin"></i> Checking Philippines online fuel benchmark prices &amp; Cebu brand/branch matrix...';
        }
        try {
            const data = await api('api/admin/sync_online_prices.php?action=preview&_t=' + Date.now(), { cache: 'no-store' });
            if (!silent && retryAttempt === 0 && !data.online_available && /waking up|timed out/i.test(String(data.error || ''))) {
                metaEl.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> ML server on Render is waking up — retrying automatically in 3s...';
                await new Promise(r => setTimeout(r, 3000));
                return fetchOnlinePricesPreview(false, 1);
            }
            lastOnlineSourceLabel = data.source || 'unavailable';
            onlineSyncState.data = data;

            const st = data.stats || {};
            const sourceBadge = data.online_available
                ? `<span style="color:#059669;font-weight:700;"><i class="fa-solid fa-circle-check"></i> Online source: ${escapeHtml(data.source || 'online')}</span>`
                : `<span style="color:#d97706;font-weight:700;"><i class="fa-solid fa-triangle-exclamation"></i> Online source unavailable (${escapeHtml(data.error || data.source || 'offline')}) — showing Cebu Brand &amp; Branch DB averages</span>`;

            metaEl.innerHTML = `
                <div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:4px;">
                    <div>${sourceBadge}</div>
                    <div>${data.fetched_at_utc ? `Checked: <strong>${escapeHtml(data.fetched_at_utc)}</strong>` : ''}</div>
                </div>
                <div>
                    Active Stations: <strong>${st.active_stations ?? 0}</strong> |
                    Brands Detected: <strong>${(data.brand_summaries || []).length}</strong> |
                    Manual Overrides (Protected): <strong>${st.manual_overrides ?? 0}</strong> |
                    Online Synced: <strong>${st.online_synced_rows ?? 0}</strong> |
                    Missing Fuel Rows: <strong>${st.missing_pairs ?? 0}</strong>
                </div>`;

            onlineSyncState.globalPrices = {};
            inputsEl.innerHTML = (data.fuel_types || []).map(ft => {
                const suggested = ft.suggested_price != null ? Number(ft.suggested_price).toFixed(2) : '';
                if (ft.suggested_price != null) {
                    onlineSyncState.globalPrices[String(ft.id)] = clampFuelPrice(Number(ft.suggested_price));
                }
                const onlineTxt = ft.online_price != null ? `₱${Number(ft.online_price).toFixed(2)}` : '—';
                const localTxt = ft.local_average != null ? `₱${Number(ft.local_average).toFixed(2)}` : '—';
                return `
                    <div style="padding:10px 12px;border:1px solid var(--border-color,rgba(148,163,184,0.25));border-radius:10px;">
                        <label style="display:block;font-weight:600;margin-bottom:6px;">${escapeHtml(ft.display_name)} (PH Base)</label>
                        <input type="number" step="0.01" min="10" max="500"
                               class="input-inline online-sync-input"
                               data-fuel-id="${ft.id}"
                               value="${suggested}"
                               placeholder="Enter PHP/L"
                               style="width:100%;margin-bottom:6px;">
                        <div style="font-size:0.76rem;color:var(--text-muted,#64748b);">
                            Online: <strong>${onlineTxt}</strong> · Cebu Avg: <strong>${localTxt}</strong>
                        </div>
                    </div>`;
            }).join('');

            inputsEl.querySelectorAll('.online-sync-input[data-fuel-id]').forEach(inp => {
                inp.addEventListener('change', () => onGlobalPriceInput(inp.dataset.fuelId, inp.value));
            });

            const brandSel = document.getElementById('onlineSyncBrandFilter');
            if (brandSel) {
                const prev = brandSel.value;
                const brandNames = (data.brand_summaries || []).map(b => b.brand);
                brandSel.innerHTML = '<option value="">All Brands</option>' +
                    brandNames.map(br => `<option value="${escapeHtml(br)}">${escapeHtml(br)}</option>`).join('');
                if (prev && brandNames.includes(prev)) brandSel.value = prev;
            }
            const areaSel = document.getElementById('onlineSyncAreaFilter');
            if (areaSel) {
                const prev = areaSel.value;
                const areas = data.areas || [];
                areaSel.innerHTML = '<option value="">All Areas</option>' +
                    areas.map(ar => `<option value="${escapeHtml(ar)}">${escapeHtml(ar)}</option>`).join('');
                if (prev && areas.includes(prev)) areaSel.value = prev;
            }

            const stratEl = document.getElementById('onlineSyncStrategy');
            if (stratEl) onlineSyncState.strategy = stratEl.value || 'brand_hybrid';

            seedStrategyPrices(onlineSyncState.strategy, false);
            if (workbenchEl) workbenchEl.classList.remove('hidden');
            setOnlineSyncView(onlineSyncState.view);
        } catch (e) {
            metaEl.innerHTML = `<span style="color:#ef4444;">Failed to load preview: ${escapeHtml(e.message)}</span>`;
            if (!silent) toast(e.message, 'error');
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    async function applyOnlinePricesSync() {
        const mode = document.getElementById('onlineSyncMode')?.value || 'update_unlocked';
        const scopeType = document.getElementById('onlineSyncScope')?.value || 'all';
        const brandFilter = document.getElementById('onlineSyncBrandFilter')?.value || '';
        const areaFilter = document.getElementById('onlineSyncAreaFilter')?.value || '';
        const btn = document.getElementById('btnApplyOnlineSync');
        const btnChkSkip = document.getElementById('btnApplyCheckedSkipLocked');
        const btnChkFill = document.getElementById('btnApplyCheckedFillMissing');

        const prices = {};
        document.querySelectorAll('.online-sync-input[data-fuel-id]').forEach(inp => {
            const val = parseFloat(inp.value);
            if (isFinite(val) && val >= 10 && val <= 500) {
                prices[inp.dataset.fuelId] = clampFuelPrice(val);
            }
        });

        if (scopeType === 'brand' && !brandFilter) {
            toast('Select a brand in Filter Brand (or switch Sync Scope Target)', 'error');
            return;
        }
        if (scopeType === 'area' && !areaFilter) {
            toast('Select an area in Filter Area / City (or switch Sync Scope Target)', 'error');
            return;
        }
        if (scopeType === 'branches' && onlineSyncState.checkedBranches.size === 0) {
            setOnlineSyncView('branch');
            toast('Check at least one branch in the By Branch / Station tab', 'error');
            return;
        }

        const stationPricesPayload = {};
        if (onlineSyncState.strategy === 'branch_hybrid') {
            Object.assign(stationPricesPayload, onlineSyncState.branchPrices);
        } else {
            Object.entries(onlineSyncState.branchOverrides).forEach(([sid, map]) => {
                if (map && Object.keys(map).length > 0) {
                    stationPricesPayload[sid] = map;
                }
            });
        }

        if (
            Object.keys(prices).length === 0 &&
            Object.keys(onlineSyncState.brandPrices).length === 0 &&
            Object.keys(stationPricesPayload).length === 0
        ) {
            toast('Enter at least one valid benchmark price (₱10–₱500)', 'error');
            return;
        }
        if (mode === 'overwrite_all' && !confirm('Overwrite station prices in the selected scope and clear manual override locks?')) {
            return;
        }
        if (btn) btn.disabled = true;
        if (btnChkSkip) btnChkSkip.disabled = true;
        if (btnChkFill) btnChkFill.disabled = true;
        try {
            const res = await api('api/admin/sync_online_prices.php', {
                method: 'POST',
                body: {
                    mode,
                    scope_type: scopeType,
                    strategy: onlineSyncState.strategy,
                    brands: scopeType === 'brand' ? [brandFilter] : [],
                    areas: scopeType === 'area' ? [areaFilter] : [],
                    station_ids: scopeType === 'branches' ? Array.from(onlineSyncState.checkedBranches) : [],
                    prices,
                    brand_prices: onlineSyncState.brandPrices,
                    station_prices: stationPricesPayload,
                    source_note: lastOnlineSourceLabel
                }
            });
            toast(res.message || 'Online price sync applied', 'success');
            if (scopeType === 'branches') {
                onlineSyncState.checkedBranches.clear();
            }
            fetchOnlinePricesPreview(true);
            const sel = document.getElementById('priceStationSelect');
            if (sel && sel.value) loadPriceEditor(sel.value);
            loadStations(currentStationPage);
        } catch (e) {
            toast(e.message, 'error');
        } finally {
            if (btn) btn.disabled = false;
            if (btnChkSkip) btnChkSkip.disabled = false;
            if (btnChkFill) btnChkFill.disabled = false;
        }
    }

    function jumpToPrices(stationId) {
        pendingPriceStationId = String(stationId);
        document.querySelector('.menu-item[data-target="pagePrices"]')?.click();
    }

    async function loadRequests(page) {
        currentRequestPage = page || 1;
        const list = document.getElementById('requestsList');
        if (!list) return;
        list.innerHTML = '<p class="empty-state">Loading…</p>';
        try {
            if (!currentRequestTab) currentRequestTab = 'pending';
            const qs = new URLSearchParams({
                status: currentRequestTab,
                page: currentRequestPage,
                limit: 20,
                _t: String(Date.now())
            });
            const res = await fetch('api/admin/price_requests.php?' + qs.toString(), { cache: 'no-store' });
            if (!res.ok) throw new Error(`API Error ${res.status}`);
            const data = await res.json();
            if (data.success === false) throw new Error(data.message);
            const rows = data.rows || [];
            if (!rows.length) {
                list.innerHTML = `<p class="empty-state" style="padding:30px; text-align:center; color:var(--text-muted);">No ${currentRequestTab} requests found.</p>`;
                renderPager('requestsPager', 0, 0, 'Admin.loadRequests');
                return;
            }
            list.innerHTML = rows.map(r => {
                const diff = Number(r.suggested_price) - Number(r.current_price_at_submit);
                const evidenceHtml = r.evidence_path ? `<div style="margin-top:8px;"><a href="${r.evidence_path}" target="_blank" style="color:#3b82f6;font-size:12px;text-decoration:none;"><i class="fa-solid fa-image"></i> View Evidence</a></div>` : '';
                return `
                <div class="request-card">
                    <div class="req-head">
                        <div>
                            <strong>${escapeHtml(r.station_name)} · ${escapeHtml(r.fuel_name)}</strong>
                            <div class="req-meta">By ${escapeHtml(r.user_name)} (${escapeHtml(r.user_email)})</div>
                        </div>
                        <span class="badge badge-${r.status}">${r.status}</span>
                    </div>
                    <div class="req-body">
                        <div>Current: <span class="req-price">${fmtPrice(r.current_price_at_submit)}</span></div>
                        <div>Suggested: <span class="req-price suggested">${fmtPrice(r.suggested_price)}</span></div>
                        <div>Diff: <strong style="color:${diff > 0 ? '#22c55e' : diff < 0 ? '#ef4444' : '#fff'}">${diff > 0 ? '+'+fmtPrice(diff) : diff < 0 ? '-'+fmtPrice(Math.abs(diff)) : '0'}</strong></div>
                    </div>
                    ${r.comment ? `<div style="font-size:12px; color:var(--text-muted); font-style:italic;">"${escapeHtml(r.comment)}"</div>` : ''}
                    ${evidenceHtml}
                    ${r.status === 'pending' ? `<div class="req-actions" style="margin-top:10px; display:flex; gap:10px;"><button class="btn-primary-green btn-sm" onclick="Admin.approveRequest(${r.id})"><i class="fa-solid fa-check"></i> Approve</button><button class="btn-danger btn-sm" onclick="Admin.openDecline(${r.id})"><i class="fa-solid fa-xmark"></i> Decline</button></div>` : ''}
                    ${r.status === 'declined' && r.decline_reason ? `<div class="req-comment" style="color:#ef4444; margin-top:8px;">Reason: ${escapeHtml(r.decline_reason)}</div>` : ''}
                </div>`;
            }).join('');
            renderPager('requestsPager', data.page || 1, data.pages || 1, 'Admin.loadRequests');
        } catch (e) {
            list.innerHTML = `<p class="empty-state" style="color:#ef4444; padding:20px;">Error: ${escapeHtml(e.message)}</p>`;
        }
    }

    async function approveRequest(id) {
        if (!confirm('Approve?')) return;
        try {
            await api('api/admin/price_requests.php?action=approve', { method: 'POST', body: { id } });
            toast('Approved & price updated', 'success');
            loadRequests(currentRequestPage);
            loadDashboard();
            loadStations(currentStationPage);
            loadPriceDropdown();
        } catch (e) { toast(e.message, 'error'); }
    }
    function openDecline(id) { document.getElementById('declineId').value = id; document.getElementById('declineModal')?.classList.remove('hidden'); }
    function closeDecline() { document.getElementById('declineModal')?.classList.add('hidden'); }
    async function submitDecline(e) {
        e.preventDefault(); const id = parseInt(document.getElementById('declineId').value, 10); const reason = document.getElementById('declineReason').value.trim();
        if (!reason) return;
        try { await api('api/admin/price_requests.php?action=decline', { method: 'POST', body: { id, reason } }); toast('Declined', 'success'); closeDecline(); loadRequests(currentRequestPage); loadDashboard(); } catch (err) { toast(err.message, 'error'); }
    }

    // ===== DEVICES =====
    function closeModal(id) { document.getElementById(id)?.classList.add('hidden'); }

    async function loadDevices(page) {
        devicePage = page || 1; const tbody = document.getElementById('devicesTableBody'); if (!tbody) return;
        tbody.innerHTML = '<tr><td colspan="6" class="empty-state">Loading…</td></tr>';
        try {
            const qs = new URLSearchParams({ q: document.getElementById('deviceSearchInput')?.value || '', status: document.getElementById('deviceStatusFilter')?.value || 'all', page: devicePage, limit: 20 });
            const res = await fetch('api/admin/devices.php?' + qs.toString());
            if (!res.ok) throw new Error("API Error");
            const data = await res.json(); if (!data.success) throw new Error(data.message);
            deviceStationsCache = data.stations || [];
            const options = '<option value="">— None —</option>' + deviceStationsCache.map(s => `<option value="${s.id}">${escapeHtml(s.name)}</option>`).join('');
            ['provStationId', 'editStationId'].forEach(id => { const el = document.getElementById(id); if (el) el.innerHTML = options; });
            const rows = data.rows || [];
            if (!rows.length) { tbody.innerHTML = '<tr><td colspan="6" class="empty-state">No devices found.</td></tr>'; return; }
            tbody.innerHTML = rows.map(d => `<tr><td><strong>${escapeHtml(d.device_id)}</strong></td><td><span class="badge badge-${d.status === 'registered' ? 'active' : 'pending'}">${d.status}</span></td><td>${d.owner_name ? escapeHtml(d.owner_name) : '—'}</td><td>${d.station_name ? escapeHtml(d.station_name) : '—'}</td><td>${fmtDateShort(d.last_seen_at)}</td><td><div class="actions-cell"><button class="btn-icon" onclick="Admin.showTelemetry(${d.id})"><i class="fa-solid fa-chart-line"></i></button><button class="btn-icon edit" onclick="Admin.openDeviceEdit(${d.id})"><i class="fa-solid fa-pen"></i></button>${d.owner_id ? `<button class="btn-icon delete" onclick="Admin.forceUnpair(${d.id})"><i class="fa-solid fa-link-slash"></i></button>` : ''}<button class="btn-icon delete" onclick="Admin.deleteDevice(${d.id})"><i class="fa-solid fa-trash"></i></button></div></td></tr>`).join('');
            renderPager('devicesPager', data.page || 1, data.pages || 1, 'Admin.loadDevices');
        } catch (e) {
            tbody.innerHTML = `<tr><td colspan="6" class="empty-state" style="color:#ef4444;">Error: ${escapeHtml(e.message)}</td></tr>`;
        }
    }

    function openDeviceProvision() { document.getElementById('deviceProvisionForm')?.reset(); document.getElementById('deviceProvisionModal')?.classList.remove('hidden'); }

    async function submitDeviceProvision(e) {
        e.preventDefault();
        try {
            await api('api/admin/devices_provision.php', {
                method: 'POST',
                body: {
                    device_id:          document.getElementById('provDeviceId').value.trim(),
                    pairing_code:       document.getElementById('provPairingCode').value.trim(),
                    station_id:         document.getElementById('provStationId').value || null,
                    data_channel_id:    document.getElementById('provDataChannel').value.trim(),
                    data_read_key:      document.getElementById('provDataRead').value.trim(),
                    data_write_key:     document.getElementById('provDataWrite').value.trim(),
                    command_channel_id: document.getElementById('provCmdChannel').value.trim(),
                    command_read_key:   document.getElementById('provCmdRead').value.trim(),
                    command_write_key:  document.getElementById('provCmdWrite').value.trim(),
                }
            });
            toast('Device provisioned', 'success');
            closeModal('deviceProvisionModal');
            loadDevices(devicePage);
        } catch (err) { toast(err.message, 'error'); }
    }

    async function openDeviceEdit(id) {
        try {
            const data = await api('api/admin/devices.php?action=telemetry&id=' + id);
            const d = data.device;
            document.getElementById('editDeviceId').value   = d.id;
            document.getElementById('editDeviceName').value = d.device_id;
            document.getElementById('editStationId').value  = d.station_id || '';
            document.getElementById('editNotes').value      = d.notes || '';
            document.getElementById('editDataChannel').value = d.data_channel_id || '';
            document.getElementById('editDataRead').value    = d.data_read_key || '';
            document.getElementById('editDataWrite').value   = d.data_write_key || '';
            document.getElementById('editCmdChannel').value  = d.command_channel_id || '';
            document.getElementById('editCmdRead').value     = d.command_read_key || '';
            document.getElementById('editCmdWrite').value    = d.command_write_key || '';
            document.getElementById('deviceEditModal').classList.remove('hidden');
        } catch (e) { toast(e.message, 'error'); }
    }

    async function submitDeviceEdit(e) {
        e.preventDefault();
        const id = parseInt(document.getElementById('editDeviceId').value, 10);
        try {
            await api('api/admin/devices.php', {
                method: 'POST',
                body: {
                    action:             'update',
                    id,
                    station_id:         document.getElementById('editStationId').value || null,
                    notes:              document.getElementById('editNotes').value,
                    data_channel_id:    document.getElementById('editDataChannel').value,
                    data_read_key:      document.getElementById('editDataRead').value,
                    data_write_key:     document.getElementById('editDataWrite').value,
                    command_channel_id: document.getElementById('editCmdChannel').value,
                    command_read_key:   document.getElementById('editCmdRead').value,
                    command_write_key:  document.getElementById('editCmdWrite').value,
                }
            });
            toast('Device updated', 'success');
            closeModal('deviceEditModal');
            loadDevices(devicePage);
        } catch (err) { toast(err.message, 'error'); }
    }

    async function showTelemetry(id) {
        const modal = document.getElementById('telemetryModal');
        const body  = document.getElementById('telemetryBody');
        body.innerHTML = 'Loading…';
        modal.classList.remove('hidden');
        try {
            const data = await api('api/admin/devices.php?action=telemetry&id=' + id);
            const d = data.device;
            const live = data.live;
            const readings = data.readings || [];
            body.innerHTML = `
                <div style="margin-bottom:16px;">
                    <strong>${escapeHtml(d.device_id)}</strong>
                    <p style="font-size:12px; color:var(--text-muted);">Owner: ${escapeHtml(d.owner_name || '—')} · Status: ${escapeHtml(d.status)}</p>
                </div>
                ${live && live.field1 != null
                    ? `<div class="stat-card" style="margin-bottom:12px;"><div class="stat-icon green"><i class="fa-solid fa-gas-pump"></i></div><div><strong>${Number(live.field1).toFixed(2)}%</strong><span>Live fuel level</span></div></div>`
                    : '<p style="font-size:12px; margin-bottom:12px;">No live reading.</p>'}
                <h4 style="margin:12px 0 8px; font-size:13px; color:var(--text-muted);">Recent Readings</h4>
                ${readings.length
                    ? `<div style="max-height:300px; overflow-y:auto;"><table class="admin-table" style="font-size:11px;"><thead><tr><th>Time</th><th>%</th><th>Liters</th></tr></thead><tbody>${readings.map(r => `<tr><td>${fmtDateTime(r.recorded_at)}</td><td>${r.fuel_percentage != null ? Number(r.fuel_percentage).toFixed(1) : '—'}</td><td>${r.fuel_liters != null ? Number(r.fuel_liters).toFixed(2) : '—'}</td></tr>`).join('')}</tbody></table></div>`
                    : '<p style="font-size:12px;">No readings.</p>'}`;
        } catch (e) {
            body.innerHTML = `<p style="color:#ef4444;">${escapeHtml(e.message)}</p>`;
        }
    }

    async function forceUnpair(id) {
        if (!confirm('Force-unpair?')) return;
        try { await api('api/admin/devices.php', { method: 'POST', body: { action: 'force_unpair', id } }); toast('Unpaired', 'success'); loadDevices(devicePage); } catch (e) { toast(e.message, 'error'); }
    }

    async function deleteDevice(id) {
        if (!confirm('Delete permanently?')) return;
        try { await api('api/admin/devices.php', { method: 'POST', body: { action: 'delete', id } }); toast('Deleted', 'success'); loadDevices(devicePage); } catch (e) { toast(e.message, 'error'); }
    }

    // ===== REPORTS & SETTINGS =====
    function downloadReport(type) {
        const start = document.getElementById('reportStartDate')?.value || '';
        const end   = document.getElementById('reportEndDate')?.value || '';
        let url = `api/admin/reports.php?type=${encodeURIComponent(type)}&format=csv`;
        if (start && end) url += `&start=${encodeURIComponent(start)}&end=${encodeURIComponent(end)}`;
        const a = document.createElement('a');
        a.href = url;
        a.download = '';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        toast('Downloading CSV report...', 'success');
    }

    function getSelectedReportModules() {
        return Array.from(document.querySelectorAll('.report-module-chk:checked'))
            .map(el => String(el.value || '').trim())
            .filter(Boolean);
    }

    function updateReportSelectionUi() {
        const selected = getSelectedReportModules();
        const sumEl = document.getElementById('reportSelectionSummary');
        const btn = document.getElementById('btnExportSelectedPdf');
        if (sumEl) {
            sumEl.innerHTML = selected.length > 0
                ? `<strong>${selected.length} section(s)</strong> selected &mdash; exports into <strong>1 PDF file</strong>`
                : `<span style="color:#d97706;"><strong>0 sections selected</strong> &mdash; check at least one report section above.</span>`;
        }
        if (btn) {
            btn.disabled = selected.length === 0;
            btn.style.opacity = selected.length === 0 ? '0.55' : '1';
        }
    }

    function setReportPresets(preset) {
        const chks = document.querySelectorAll('.report-module-chk');
        chks.forEach(chk => {
            if (preset === 'all') chk.checked = true;
            else if (preset === 'none') chk.checked = false;
            else chk.checked = (chk.value === 'mis_report' || chk.value === 'executive_summary');
        });
        updateReportSelectionUi();
    }

    function downloadSelectedPdfReport(triggerBtn) {
        const selected = getSelectedReportModules();
        if (selected.length === 0) {
            toast('Check at least one report section to generate a PDF.', 'error');
            return;
        }
        const start = document.getElementById('reportStartDate')?.value || '';
        const end   = document.getElementById('reportEndDate')?.value || '';
        if ((start && !end) || (!start && end)) {
            toast('Please select both Start Date and End Date (or clear both).', 'error');
            return;
        }
        const typeParam = selected.length === 1 ? selected[0] : 'combined';
        let url = `api/admin/reports.php?type=${encodeURIComponent(typeParam)}&format=json&_t=${Date.now()}`;
        if (selected.length > 1) {
            url += `&modules=${encodeURIComponent(selected.join(','))}`;
        }
        if (start && end) {
            url += `&start=${encodeURIComponent(start)}&end=${encodeURIComponent(end)}`;
        }
        if (!window.IFuelMoPdf || typeof window.IFuelMoPdf.exportPdfFromUrl !== 'function') {
            toast('PDF export module not loaded. Refresh the page.', 'error');
            return;
        }
        const slug = selected.length === 1 ? 'admin_' + selected[0] : 'admin_' + selected.join('_');
        window.IFuelMoPdf.exportPdfFromUrl(url, slug.slice(0, 60), triggerBtn, toast);
    }

    function downloadPdfReport(type, triggerBtn) {
        const start = document.getElementById('reportStartDate')?.value || '';
        const end   = document.getElementById('reportEndDate')?.value || '';
        if ((start && !end) || (!start && end)) {
            toast('Please select both Start Date and End Date (or clear both).', 'error');
            return;
        }
        let url = `api/admin/reports.php?type=${encodeURIComponent(type)}&format=json&_t=${Date.now()}`;
        if (start && end) url += `&start=${encodeURIComponent(start)}&end=${encodeURIComponent(end)}`;
        if (!window.IFuelMoPdf || typeof window.IFuelMoPdf.exportPdfFromUrl !== 'function') {
            toast('PDF export module not loaded. Refresh the page.', 'error');
            return;
        }
        window.IFuelMoPdf.exportPdfFromUrl(url, 'admin_' + type, triggerBtn, toast);
    }

    async function loadSettings() {
        try {
            const data = await api('api/admin/settings.php');
            if (!data.success) throw new Error(data.message);
            
            // Populate form fields
            document.getElementById('setCurrency').value = data.settings.currency_symbol || '₱';
            document.getElementById('setTankCap').value  = data.settings.default_tank_liters || '4.2';
            
            // Temporarily remove listener to prevent triggering while setting value
            const maintChk = document.getElementById('setMaintenance');
            maintChk.removeEventListener('change', toggleMaintenanceMode);
            maintChk.checked = data.settings.maintenance_mode === '1';
            maintChk.addEventListener('change', toggleMaintenanceMode);
            
            // --- NEW: Helper function to format JSON details ---
            const formatDetails = (jsonStr) => {
                if (!jsonStr) return '—';
                try {
                    const obj = JSON.parse(jsonStr);
                    let parts = [];
                    
                    if (obj.name) parts.push(`Station: ${obj.name}`);
                    if (obj.device_id) parts.push(`Device: ${obj.device_id}`);
                    if (obj.currency_symbol) parts.push(`Currency: ${obj.currency_symbol}`);
                    if (obj.default_tank_liters) parts.push(`Tank: ${obj.default_tank_liters} L`);
                    if (obj.maintenance_mode !== undefined) {
                        parts.push(`Maintenance: ${obj.maintenance_mode === '1' ? 'ON' : 'OFF'}`);
                    }
                    
                    return parts.length > 0 ? parts.join(' · ') : jsonStr;
                } catch (e) {
                    return jsonStr;
                }
            };

            // Populate Audit Log
            const tbody = document.getElementById('auditLogBody');
            if (!data.audit || !data.audit.length) {
                tbody.innerHTML = '<tr><td colspan="4" class="empty-state">No activity logged yet.</td></tr>';
            } else {
                tbody.innerHTML = data.audit.map(log => `
                    <tr>
                        <td style="font-size:11px;">${fmtDateTime(log.created_at)}</td>
                        <td><strong>${escapeHtml(log.admin_name || 'System')}</strong></td>
                        <td><span class="badge" style="background:rgba(59,130,246,0.15); color:#3b82f6;">${escapeHtml(log.action)}</span></td>
                        <td style="font-size:12px; color:var(--text-muted);">${formatDetails(log.details_json)}</td>
                    </tr>`).join('');
            }
        } catch (e) {
            toast('Failed to load settings: ' + e.message, 'error');
        }
    }

    // --- NEW: Auto-save function for the toggle ---
    async function toggleMaintenanceMode() {
        const isMaintenance = document.getElementById('setMaintenance').checked;
        const payload = {
            currency: document.getElementById('setCurrency').value.trim(),
            tank_cap: document.getElementById('setTankCap').value.trim(),
            maintenance_mode: isMaintenance ? 1 : 0
        };

        try {
            await api('api/admin/settings.php', { method: 'POST', body: payload });
            
            if (isMaintenance) {
                toast('System is now UNDER MAINTENANCE.', 'error');
            } else {
                toast('System is LIVE. Regular users can log in.', 'success');
            }
            loadSettings(); // Refresh audit log
        } catch (err) {
            toast(err.message, 'error');
            // Revert the toggle if the save failed
            document.getElementById('setMaintenance').checked = !isMaintenance;
        }
    }

    // --- Keep this for the Currency and Tank Cap form ---
    async function submitSettingsForm(e) {
        e.preventDefault();
        const isMaintenance = document.getElementById('setMaintenance').checked;

        try {
            const payload = {
                currency: document.getElementById('setCurrency').value.trim(),
                tank_cap: document.getElementById('setTankCap').value.trim(),
                maintenance_mode: isMaintenance ? 1 : 0
            };
            
            await api('api/admin/settings.php', { method: 'POST', body: payload });
            toast('Settings saved successfully.', 'success');
            loadSettings(); 
        } catch (err) {
            toast(err.message, 'error');
        }
    }

    // ===== INIT =====
    function init() {
        
                // Add listener for the toggle switch
        const maintChk = document.getElementById('setMaintenance');
        if (maintChk) {
            maintChk.addEventListener('change', toggleMaintenanceMode);
        }
        
        document.getElementById('stationForm')?.addEventListener('submit', submitStationForm);
        document.getElementById('declineForm')?.addEventListener('submit', submitDecline);
        document.getElementById('settingsForm')?.addEventListener('submit', submitSettingsForm);

        document.getElementById('stationSearchAdmin')?.addEventListener('input', debounce(() => loadStations(1), 300));
        document.getElementById('stationStatusFilter')?.addEventListener('change', () => loadStations(1));
        document.getElementById('priceStationSelect')?.addEventListener('change', function () { loadPriceEditor(this.value); });
        document.querySelectorAll('.tab[data-status]').forEach(tab => {
            tab.addEventListener('click', () => {
                document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
                tab.classList.add('active');
                currentRequestTab = tab.dataset.status;
                loadRequests(1);
            });
        });

        document.getElementById('deviceProvisionForm')?.addEventListener('submit', submitDeviceProvision);
        document.getElementById('deviceEditForm')?.addEventListener('submit', submitDeviceEdit);
        document.getElementById('deviceSearchInput')?.addEventListener('input', debounce(() => loadDevices(1), 300));
        document.getElementById('deviceStatusFilter')?.addEventListener('change', () => loadDevices(1));

        document.querySelectorAll('.menu-item[data-target="pageStations"]').forEach(btn => btn.addEventListener('click', () => setTimeout(() => { initMap(); }, 300)));
        document.querySelectorAll('.modal-overlay').forEach(m => m.addEventListener('click', (e) => { if (e.target === m && m.id !== 'stationModal') m.classList.add('hidden'); }));

        loadDashboard();
        loadPriceDropdown();
        if (document.getElementById('pageStations')?.classList.contains('active')) {
            initMap();
            loadStations(1);
        }
    }
    document.addEventListener('DOMContentLoaded', init);

    return {
        loadDashboard, initMap, loadStations, openStationModal, closeStationModal, deleteStation, jumpToPrices,
        scanMapCenter, locateMe,
        loadPriceDropdown, loadPriceEditor, savePrice, unlockPriceOverride, fetchOnlinePricesPreview, applyOnlinePricesSync,
        setOnlineSyncView, setOnlineSyncStrategy, onOnlineSyncFilterChange, resetOnlineSyncSuggestions, applyOnlineSyncOffset,
        onBrandPriceEdit, onBranchPriceEdit, toggleBranchCheck, toggleAllOnlineBranches,
        selectUnlockedBranches, clearBranchSelection, applyCheckedOnlineSync,
        loadRequests, approveRequest, openDecline, closeDecline,
        loadDevices, openProvision: openDeviceProvision, openDeviceEdit, showTelemetry, forceUnpair, deleteDevice,
        downloadReport, downloadPdfReport, downloadSelectedPdfReport, updateReportSelectionUi, setReportPresets, loadSettings,
        close: closeModal, toast
    };
})();