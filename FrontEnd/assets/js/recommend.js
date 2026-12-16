(function () {
    'use strict';

    const VEHICLE_TANK_LITERS = window.IFUELMO_TANK_LITERS || 4.2;
    const FALLBACK_KM_PER_LITER = 40.0;
    const SMART_RESERVE_MINUTES = 20;
    const CRITICAL_SAFE_RANGE_FRAC = 0.5;

    let cachedDeviceData = null;
    let cachedMlData = null;
    let cachedStations = null;
    let lastFetchTs = 0;
    let lastStationsFetchTs = 0;
    const CACHE_MS = 5000;

    async function getDeviceData(force) {
        if (!force && cachedDeviceData && (Date.now() - lastFetchTs) < CACHE_MS) return cachedDeviceData;
        const res = await fetch('device_data.php', { cache: 'no-store' });
        if (!res.ok) throw new Error('device_data failed');
        cachedDeviceData = await res.json();
        lastFetchTs = Date.now();
        return cachedDeviceData;
    }
    async function getMlData() {
        if (cachedMlData) return cachedMlData;
        try { const res = await fetch('ml_latest.php', { cache: 'no-store' }); if (!res.ok) return null; cachedMlData = await res.json(); return cachedMlData; } catch (e) { return null; }
    }
    async function getStations(userLoc) {
        if (cachedStations && (Date.now() - lastStationsFetchTs) < CACHE_MS) return cachedStations;
        try {
            const url = `api/stations.php?lat=${userLoc.lat}&lng=${userLoc.lng}&_t=${Date.now()}`;
            const res = await fetch(url, { cache: 'no-store' }); const data = await res.json();
            if (!data.success) return [];
            cachedStations = (data.stations || []).map(s => {
                const active = (s.prices || []).filter(p => Number(p.price) > 0);
                const cheapestObj = active.length ? active.reduce((a, b) => Number(a.price) <= Number(b.price) ? a : b) : null;
                const pref = (s.preferred_price != null && Number(s.preferred_price) > 0)
                    ? Number(s.preferred_price)
                    : (cheapestObj ? Number(cheapestObj.price) : null);
                const prefLabel = s.preferred_fuel || (cheapestObj ? cheapestObj.label : '');
                return { ...s, cheapestPrice: pref, _fuelLabel: prefLabel };
            });
            lastStationsFetchTs = Date.now();
            return cachedStations;
        } catch (e) { return []; }
    }
    function extractFuelPct(deviceData) {
        if (!deviceData) return null;
        if (deviceData.reading && deviceData.reading.fuelPercent != null) {
            let pct = parseFloat(deviceData.reading.fuelPercent);
            if (pct < 0 || pct > 100) return null; // Out of range check
            return pct;
        }
        if (deviceData.field1 != null) {
            let pct = parseFloat(deviceData.field1);
            if (pct < 0 || pct > 100) return null;
            return pct;
        }
        return null;
    }
    function computeKmPer1Pct(mlData, tankLiters) {
        if (!mlData || !mlData.available) return null;
        const rate = parseFloat(mlData.predicted_consumption_rate);
        if (!rate || rate <= 0) return null;
        return (tankLiters / 100) / rate;
    }
    function haversineKm(lat1, lng1, lat2, lng2) {
        const R = 6371; const toRad = d => d * Math.PI / 180;
        const dLat = toRad(lat2 - lat1); const dLng = toRad(lng2 - lng1);
        const a = Math.sin(dLat / 2) ** 2 + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) ** 2;
        return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }
    function getCurrentLocation() {
        return new Promise((resolve, reject) => {
            if (!navigator.geolocation) return reject(new Error('Geolocation not supported'));
            navigator.geolocation.getCurrentPosition(pos => resolve({ lat: pos.coords.latitude, lng: pos.coords.longitude }), err => reject(err), { enableHighAccuracy: true, timeout: 10000, maximumAge: 30000 });
        });
    }

    function pickBestStation(stations, userLoc, mode, fuelPct, kmPerLiter, currentRangeKm, tankLiters) {
        if (!stations || stations.length === 0) return null;
        const litersNeeded = tankLiters * (1 - fuelPct / 100);
        const safeRangeKm = (mode === 'critical') ? Math.max(currentRangeKm * CRITICAL_SAFE_RANGE_FRAC, 0.5) : Infinity;
        const scored = stations.map(s => {
            const dist = haversineKm(userLoc.lat, userLoc.lng, s.lat, s.lng);
            const price = s.cheapestPrice || 85;
            const litersToReach = dist / Math.max(kmPerLiter, 1);
            const totalCost = (litersNeeded + litersToReach) * price;
            return { ...s, _dist: dist, _price: price, _litersToReach: litersToReach, _litersNeeded: litersNeeded, _totalCost: totalCost, _safe: dist <= safeRangeKm };
        });
        if (mode === 'critical') {
            const safe = scored.filter(s => s._safe);
            if (safe.length > 0) { safe.sort((a, b) => a._totalCost - b._totalCost); return safe[0]; }
            scored.sort((a, b) => a._dist - b._dist); return scored[0];
        }
        scored.sort((a, b) => a._totalCost - b._totalCost); return scored[0];
    }

    function buildGoogleMapsUrl(userLoc, station) {
        return `https://www.google.com/maps/dir/?api=1&origin=${userLoc.lat},${userLoc.lng}&destination=${station.lat},${station.lng}&travelmode=driving`;
    }
    function escapeHtml(s) { return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }

    function ensureModal() {
        let modal = document.getElementById('recommendModal');
        if (modal) return modal;
        modal = document.createElement('div');
        modal.id = 'recommendModal';
        modal.style.cssText = `position:fixed;inset:0;background:rgba(0,0,0,0.65);display:none;align-items:center;justify-content:center;z-index:99999;padding:20px;`;
        modal.innerHTML = `
            <div style="background:#1c2333;border:1px solid #2d3348;border-radius:16px;max-width:440px;width:100%;padding:24px;box-shadow:0 12px 40px rgba(0,0,0,0.7);color:#fff;font-family:inherit;">
                <div id="recIcon" style="text-align:center;margin-bottom:12px;"></div>
                <h2 id="recTitle" style="margin:0 0 8px;font-size:20px;text-align:center;"></h2>
                <p id="recSubtitle" style="margin:0 0 16px;font-size:13px;color:#8b92a5;text-align:center;"></p>
                <div id="recBody" style="margin-bottom:18px;"></div>
                <div id="recActions" style="display:flex;gap:10px;"></div>
            </div>`;
        document.body.appendChild(modal);
        modal.addEventListener('click', e => { if (e.target === modal) closeModal(); });
        return modal;
    }
    function closeModal() { const m = document.getElementById('recommendModal'); if (m) m.style.display = 'none'; }

    function renderImageIcon(size = '64px') { return `<img src="assets/imgs/success_recoms.png" style="height:${size}; width:auto; object-fit:contain;" alt="Icon">`; }

    function formatDurationCompact(minutes) {
        if (!Number.isFinite(minutes) || minutes <= 0) return '1m';
        const m = Math.round(minutes);
        if (m >= 60) {
            const h = Math.floor(m / 60);
            const rem = m % 60;
            return rem > 0 ? `~${h}h ${rem}m` : `~${h}h`;
        }
        return `~${m}m`;
    }

    function showNoRefuelNeeded(fuelPct, rangeKm, smartReserveKm, nearestInfo, avgSpeedKmh) {
        const modal = ensureModal();
        const speed = (avgSpeedKmh && avgSpeedKmh > 0) ? avgSpeedKmh : 28.0;
        const totalRideMins = (rangeKm / speed) * 60;
        document.getElementById('recIcon').innerHTML = renderImageIcon('64px');
        document.getElementById('recTitle').textContent = 'No refuel needed yet';
        document.getElementById('recSubtitle').textContent = `Fuel: ${fuelPct.toFixed(1)}% · Range: ~${Math.round(rangeKm)} km (${formatDurationCompact(totalRideMins)} riding)`;

        const kmUntilReserve = rangeKm - smartReserveKm;
        let proactiveMsg = '';

        if (kmUntilReserve > 0) {
            const minUntilReserve = (kmUntilReserve / speed) * 60;
            proactiveMsg = `
                <div style="margin-top:12px; padding-top:12px; border-top:1px solid #2d3348;">
                    <span style="color:#8b92a5; font-size:12px;">⏱️ Predictive Refuel Window:</span><br>
                    You can ride about <strong>${Math.round(kmUntilReserve)} km</strong> (${formatDurationCompact(minUntilReserve)} riding time) before entering your smart low-fuel reserve.
                </div>
            `;
        }

        document.getElementById('recBody').innerHTML = `
            <div style="background:#0f1922;border:1px solid #22c55e;border-radius:10px;padding:14px;color:#c9d1dc;font-size:13px;line-height:1.5;">
                Your remaining range is <strong style="color:#22c55e;">healthy</strong> based on your current consumption rate and average riding speed (${speed.toFixed(0)} km/h).
                ${nearestInfo ? `<br><br><span style="color:#8b92a5;">Nearest station (reference): ${nearestInfo}</span>` : ''}
                ${proactiveMsg}
            </div>`;

        document.getElementById('recActions').innerHTML = `<button onclick="window.closeRecommendModal()" style="flex:1;padding:12px;border:0;border-radius:8px;background:#22c55e;color:#000;font-weight:700;cursor:pointer;font-size:14px;">Got it</button>`;
        modal.style.display = 'flex';
    }

    function showRefuelRecommendation(mode, fuelPct, rangeKm, station, userLoc, avgSpeedKmh) {
        const modal = ensureModal();
        const isCritical = mode === 'critical';
        const speed = (avgSpeedKmh && avgSpeedKmh > 0) ? avgSpeedKmh : 28.0;
        const totalRideMins = (rangeKm / speed) * 60;
        document.getElementById('recIcon').innerHTML = renderImageIcon('64px');
        document.getElementById('recTitle').textContent = isCritical ? 'Refuel now — fuel critical' : 'Refuel recommended';
        document.getElementById('recSubtitle').textContent = isCritical
            ? `Fuel: ${fuelPct.toFixed(1)}% (Critical) · ~${Math.round(rangeKm)} km (${formatDurationCompact(totalRideMins)} left)`
            : `Fuel: ${fuelPct.toFixed(1)}% · ~${Math.round(rangeKm)} km (${formatDurationCompact(totalRideMins)} left)`;

        const priceStr = station._price ? `₱${station._price.toFixed(2)}/L${station._fuelLabel ? ` (${escapeHtml(station._fuelLabel)})` : ''}` : '—';
        const etaMin = Math.max(1, Math.round((station._dist / speed) * 60));
        const badgeLabel = isCritical ? 'SAFE + BEST VALUE' : 'BEST OVERALL';
        const badgeColor = isCritical ? '#f59e0b' : '#22c55e';

        let reason = isCritical
            ? `Your fuel range is critically low (~${Math.round(rangeKm)} km / ${formatDurationCompact(totalRideMins)} riding left). This is the safest station you can reach.`
            : `Based on your current consumption and riding speed, refueling soon is recommended. This station offers the best overall value.`;

        document.getElementById('recBody').innerHTML = `
            <div style="background:#0f1922;border:1px solid ${badgeColor};border-radius:10px;padding:14px;">
                <div style="font-size:11px;font-weight:700;color:${badgeColor};letter-spacing:1px;margin-bottom:8px;">${badgeLabel}</div>
                <div style="font-size:16px;font-weight:700;color:#fff;margin-bottom:6px;">${escapeHtml(station.name || 'Gas Station')}</div>
                <div style="font-size:13px;color:#c9d1dc;"><i class="fa-solid fa-location-dot" style="color:${badgeColor};margin-right:4px;"></i> ${station._dist.toFixed(2)} km away (~${etaMin} min ride) · ${priceStr}</div>
                <div style="margin-top:10px;padding-top:10px;border-top:1px solid #2d3348;font-size:12px;color:#8b92a5;line-height:1.6;">
                    <span style="color:${badgeColor}; font-style:italic;">"${reason}"</span><br><br>
                    Fill: ${station._litersNeeded.toFixed(2)} L · Travel: ${station._litersToReach.toFixed(2)} L<br>
                    <strong style="color:${badgeColor};">Total ≈ ₱${station._totalCost.toFixed(2)}</strong>
                </div>
            </div>`;

        const mapsUrl = buildGoogleMapsUrl(userLoc, station);
        const safeName = escapeHtml(station.name || 'Gas Station').replace(/'/g, "\\'");
        document.getElementById('recActions').innerHTML = `
            <button onclick="window.closeRecommendModal()" style="flex:1;padding:12px;border:0;border-radius:8px;background:#2d3348;color:#fff;font-weight:600;cursor:pointer;font-size:14px;">Cancel</button>
            <button onclick="if(window.startArrivalTracking)window.startArrivalTracking(${station.lat},${station.lng},'${safeName}');window.open('${mapsUrl}','_blank')" style="flex:2;padding:12px;border:0;border-radius:8px;background:${badgeColor};color:${isCritical ? '#fff' : '#000'};font-weight:700;cursor:pointer;font-size:14px;">Open in Google Maps</button>`;
        modal.style.display = 'flex';
    }

    function showError(msg) {
        const modal = ensureModal();
        document.getElementById('recIcon').innerHTML = renderImageIcon('64px');
        document.getElementById('recTitle').textContent = 'Cannot recommend right now';
        document.getElementById('recSubtitle').textContent = msg || '';
        document.getElementById('recBody').innerHTML = `<div style="background:#2a0f0f;border:1px solid #ef4444;border-radius:10px;padding:14px;color:#fecaca;font-size:13px;">Please make sure location services are enabled and the GPS tracker is running.</div>`;
        document.getElementById('recActions').innerHTML = `<button onclick="window.closeRecommendModal()" style="flex:1;padding:12px;border:0;border-radius:8px;background:#2d3348;color:#fff;font-weight:600;cursor:pointer;font-size:14px;">Close</button>`;
        modal.style.display = 'flex';
    }

    window.recommendRefuelStop = async function () {
        try {
            const [deviceData, mlData] = await Promise.all([getDeviceData(true).catch(() => null), getMlData().catch(() => null)]);
            if (!deviceData) { showError('No device data available.'); return; }

            const fuelPct = extractFuelPct(deviceData);
            if (fuelPct === null || isNaN(fuelPct)) { showError('No valid fuel reading available. (Sensor might be out of range).'); return; }

            const tankLiters = (deviceData._device && Number(deviceData._device.tank_liters) > 0)
                ? Number(deviceData._device.tank_liters)
                : VEHICLE_TANK_LITERS;

            let kmPer1Pct = computeKmPer1Pct(mlData, tankLiters);
            if (!kmPer1Pct) kmPer1Pct = (tankLiters / 100) * FALLBACK_KM_PER_LITER;

            const currentRangeKm = fuelPct * kmPer1Pct;
            const currentKmPerLiter = kmPer1Pct * (100 / tankLiters);
            const avgSpeedKmh = (mlData && Number(mlData.avg_speed_kmh) > 0) ? Number(mlData.avg_speed_kmh) : 28.0;
            const fullRangeKm = tankLiters * currentKmPerLiter;
            const smartReserveKm = Math.min(
                fullRangeKm * 0.25,
                Math.max(4.0, (Math.max(10, avgSpeedKmh) * SMART_RESERVE_MINUTES) / 60)
            );

            let userLoc;
            try { userLoc = await getCurrentLocation(); } catch (e) { showError('Cannot access your location.'); return; }

            const stations = await getStations(userLoc);
            if (stations.length === 0) {
                if (currentRangeKm > smartReserveKm) showNoRefuelNeeded(fuelPct, currentRangeKm, smartReserveKm, null, avgSpeedKmh);
                else showError('No nearby stations loaded. Open the Gas Station Finder first.');
                return;
            }

            if (currentRangeKm > smartReserveKm) {
                const nearest = pickBestStation(stations, userLoc, 'critical', fuelPct, currentKmPerLiter, currentRangeKm, tankLiters);
                const info = nearest ? `${escapeHtml(nearest.name)} · ${nearest._dist.toFixed(2)} km away` : null;
                showNoRefuelNeeded(fuelPct, currentRangeKm, smartReserveKm, info, avgSpeedKmh);
                return;
            }

            const mode = (currentRangeKm <= smartReserveKm * 0.5) ? 'critical' : 'recommended';
            const station = pickBestStation(stations, userLoc, mode, fuelPct, currentKmPerLiter, currentRangeKm, tankLiters);
            if (!station) { showError('No stations available nearby.'); return; }

            showRefuelRecommendation(mode, fuelPct, currentRangeKm, station, userLoc, avgSpeedKmh);
        } catch (e) { console.error('recommendRefuelStop:', e); showError(e.message); }
    };

    window.closeRecommendModal = closeModal;
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeModal(); });
})();