// ============================================================
// File: assets/js/ifuelmo_nav.js
// Real-time Waze / Google Maps-style navigation & nonstop fuel scanner
// ============================================================
(function () {
    'use strict';

    const DEFAULT_LAT = 10.302315674536668;
    const DEFAULT_LNG = 123.95556311781736;
    const OCCLUSION_RADIUS_M = 100;
    const OCCLUSION_RADIUS_KM = OCCLUSION_RADIUS_M / 1000;
    const FALLBACK_KM_PER_L = 12.8;
    const SMART_RESERVE_MINUTES = 20;
    const DEVICE_POLL_MS = 5000;
    const STATION_REFRESH_MS = 18000;
    const ML_REFRESH_MS = 30000;
    const GPS_WATCHDOG_MS = 2000;
    const REROUTE_DIST_M = 75;
    const PASS_COOLDOWN_MS = 180000; // 3-min cooldown for passed stations

    let navMap = null;
    let lightTileLayer = null;
    let stationsLayer = null;
    let guidedTargetLayer = null;
    let routeLayer = null;
    let motoMarker = null;
    let motoAccuracyCircle = null;
    let cullZoneCircle = null;
    const activeMarkersById = new Map();
    const passedStations = new Map(); // stationId -> cooldown expiry ts

    let isInitialized = false;
    let followMode = true;
    let compassMode = true;
    let compassHeading = 0;
    let smoothHeading = 0;
    let isProgrammaticRotate = false;
    let prevCourseFix = null;
    let hasAbsoluteCompass = false;
    let compassListenersBound = false;
    let compassRaf = null;
    let sortMode = 'recommended';
    let currentPos = null; // { lat, lng, acc, speedKmh, heading, ts }
    let currentHeading = 0;
    let arrowVisualDeg = 0;
    let chevronElRef = null;

    let allStations = [];
    let rankedStations = [];
    let activeTarget = null;
    let targetClosestDistKm = null;
    let targetManualLockId = null;
    let redirectBannerText = '';
    let redirectBannerExpiresAt = 0;
    let lastGuideSummary = null;
    let lastRoutedKey = '';
    let lastRoutedPos = null;

    let fuelPct = null;
    let fuelLiters = null;
    let tankLiters = window.IFUELMO_TANK_LITERS || 4.2;
    let mlRateLPerKm = null;
    let avgSpeedKmh = 28.0;
    let fuelForecastAdvice = '';
    let deviceOnline = false;
    let telemetryState = null;

    let navWatchId = null;
    let deviceTimer = null;
    let stationTimer = null;
    let mlTimer = null;
    let watchdogTimer = null;
    let lastGpsTs = 0;

    function isNavActive() {
        const page = document.getElementById('ifuelmoNavPage');
        return Boolean(page && page.classList.contains('active'));
    }

    function escapeHtml(str) {
        return String(str == null ? '' : str).replace(/[&<>"']/g, c => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[c]));
    }

    function haversineKm(lat1, lng1, lat2, lng2) {
        const R = 6371;
        const toRad = d => d * Math.PI / 180;
        const dLat = toRad(lat2 - lat1);
        const dLng = toRad(lng2 - lng1);
        const a = Math.sin(dLat / 2) ** 2
                + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) ** 2;
        return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    function computeBearingDeg(lat1, lng1, lat2, lng2) {
        const toRad = d => d * Math.PI / 180;
        const f1 = toRad(lat1);
        const f2 = toRad(lat2);
        const dL = toRad(lng2 - lng1);
        const y = Math.sin(dL) * Math.cos(f2);
        const x = Math.cos(f1) * Math.sin(f2) - Math.sin(f1) * Math.cos(f2) * Math.cos(dL);
        return ((Math.atan2(y, x) * 180 / Math.PI) + 360) % 360;
    }

    function getTiltCompensatedHeading(alpha, beta, gamma) {
        const toRad = Math.PI / 180;
        const aR = alpha * toRad;
        const bR = beta * toRad;
        const gR = gamma * toRad;
        const cA = Math.cos(aR), sA = Math.sin(aR);
        const cB = Math.cos(bR), sB = Math.sin(bR);
        const cG = Math.cos(gR), sG = Math.sin(gR);
        const rA = -cA * sG - sA * sB * cG;
        const rB = -sA * sG + cA * sB * cG;
        let heading = Math.atan2(rA, rB) * (180 / Math.PI);
        if (heading < 0) heading += 360;
        return heading;
    }

    function formatDist(km) {
        if (!Number.isFinite(km)) return '—';
        if (km < 1) return `${Math.round(km * 1000)} m`;
        return `${km.toFixed(2)} km`;
    }

    function formatDuration(mins) {
        if (!Number.isFinite(mins) || mins < 0) return '—';
        const m = Math.round(mins);
        if (m >= 60) {
            const h = Math.floor(m / 60);
            const rem = m % 60;
            return rem > 0 ? `${h}h ${rem}m` : `${h}h`;
        }
        return `${Math.max(1, m)}m`;
    }

    function cheapestPriceObj(station) {
        if (!station) return null;
        if (station.preferred_price != null && Number(station.preferred_price) > 0) {
            return { price: Number(station.preferred_price), label: station.preferred_fuel || 'Fuel' };
        }
        if (!Array.isArray(station.prices) || !station.prices.length) return null;
        const active = station.prices.filter(p => Number(p.price) > 0);
        if (!active.length) return null;
        return active.reduce((a, b) => Number(a.price) <= Number(b.price) ? a : b);
    }

    function getEffectiveRateLPerKm() {
        return (mlRateLPerKm && mlRateLPerKm > 0) ? mlRateLPerKm : (1 / FALLBACK_KM_PER_L);
    }

    function getEffectiveSpeedKmh() {
        if (currentPos && Number.isFinite(currentPos.speedKmh) && currentPos.speedKmh >= 10) {
            return Math.min(80, (currentPos.speedKmh * 0.4) + (avgSpeedKmh * 0.6));
        }
        return (avgSpeedKmh && avgSpeedKmh > 0) ? avgSpeedKmh : 28.0;
    }

    // ---------- Telemetry & Fuel HUD ----------
    function renderFuelAndTelemetryHud() {
        const rateLPerKm = getEffectiveRateLPerKm();
        const kmPerL = 1 / rateLPerKm;
        const speedCruising = getEffectiveSpeedKmh();
        const liveSpeed = (telemetryState && Number.isFinite(telemetryState.lastSpeedKmh))
            ? telemetryState.lastSpeedKmh
            : (currentPos && Number.isFinite(currentPos.speedKmh) ? currentPos.speedKmh : 0);

        const pctNum = (fuelPct != null && Number.isFinite(fuelPct)) ? Math.max(0, Math.min(100, fuelPct)) : null;
        const litersNum = (fuelLiters != null && Number.isFinite(fuelLiters))
            ? Math.max(0, fuelLiters)
            : (pctNum != null ? (pctNum / 100) * tankLiters : null);

        const estRangeKm = litersNum != null ? (litersNum / rateLPerKm) : null;
        const fullRangeKm = tankLiters / rateLPerKm;
        const smartReserveKm = Math.min(
            fullRangeKm * 0.25,
            Math.max(4.0, (Math.max(10, speedCruising) * SMART_RESERVE_MINUTES) / 60)
        );

        const fuelCard = document.getElementById('navFuelCard');
        const pctEl = document.getElementById('navFuelPct');
        const litersEl = document.getElementById('navFuelLiters');
        const rangeEl = document.getElementById('navRangeKm');
        const refuelEl = document.getElementById('navRefuelIn');
        const sheetFuelEl = document.getElementById('navSheetFuelChip');

        if (pctEl) pctEl.textContent = pctNum != null ? `${Math.round(pctNum)}%` : '--%';
        if (sheetFuelEl) sheetFuelEl.textContent = pctNum != null ? `${Math.round(pctNum)}%` : '--%';
        if (litersEl) litersEl.textContent = litersNum != null ? `${litersNum.toFixed(1)} L` : '-- L';
        if (rangeEl) rangeEl.textContent = estRangeKm != null ? `~${Math.max(0, Math.round(estRangeKm))} km` : '-- km';

        if (refuelEl) {
            if (pctNum == null || pctNum <= 0) {
                refuelEl.textContent = 'Refuel: —';
            } else if (estRangeKm <= smartReserveKm) {
                refuelEl.textContent = 'Refuel: Now!';
            } else {
                const minsLeft = ((estRangeKm - smartReserveKm) / Math.max(10, speedCruising)) * 60;
                refuelEl.textContent = `Refuel: ~${formatDuration(minsLeft)}`;
            }
        }

        if (fuelCard && estRangeKm != null && pctNum != null) {
            fuelCard.classList.remove('state-warn', 'state-low');
            if (pctNum > 0 && estRangeKm <= smartReserveKm) fuelCard.classList.add('state-low');
            else if (pctNum > 0 && estRangeKm <= smartReserveKm * 2) fuelCard.classList.add('state-warn');
        }

        const speedEl = document.getElementById('navSpeedKmh');
        if (speedEl) speedEl.textContent = Math.max(0, Math.round(liveSpeed));

        const consEl = document.getElementById('navConsumptionRate');
        const mlEl = document.getElementById('navMlRate');
        if (consEl) consEl.textContent = `${kmPerL.toFixed(1)} km/L`;
        if (mlEl) mlEl.textContent = `${rateLPerKm.toFixed(4)} L/km`;

        const badge = document.getElementById('navTelemetryBadge');
        const label = document.getElementById('navStatusLabel');
        const segEl = document.getElementById('navSegmentsChip');
        const readEl = document.getElementById('navReadingText');

        const t = telemetryState || (window.getIFuelMoTrackingState ? window.getIFuelMoTrackingState() : null);
        const mode = t ? t.statusMode : (deviceOnline ? 'acquiring' : 'offline');
        const segs = t ? (t.segmentsSaved || 0) : 0;
        const acc = currentPos && Number.isFinite(currentPos.acc)
            ? `±${Math.round(currentPos.acc)}m`
            : (t && t.lastAccuracyM != null ? `±${Math.round(t.lastAccuracyM)}m` : '');

        if (segEl) segEl.textContent = `${segs} seg`;
        if (badge) badge.className = `ifuelmo-status-badge ${mode}`;

        if (mode === 'recording') {
            if (label) label.textContent = 'Reading';
            if (readEl) readEl.textContent = `Reading consumption live (${acc || 'GPS OK'})`;
        } else if (mode === 'ready') {
            if (label) label.textContent = 'Ready';
            if (readEl) readEl.textContent = `ESP32 Live · Ride ≥9 km/h to record (${acc || 'GPS OK'})`;
        } else if (mode === 'gps_error') {
            if (label) label.textContent = 'GPS Warn';
            if (readEl) readEl.textContent = (t && t.gpsErrorMsg) ? t.gpsErrorMsg : 'Waiting for precise GPS';
        } else if (mode === 'offline' && !deviceOnline) {
            if (label) label.textContent = 'ESP32 Off';
            if (readEl) readEl.textContent = 'ESP32 offline · Live GPS radar still scanning';
        } else {
            if (label) label.textContent = 'Acquiring';
            if (readEl) readEl.textContent = `Syncing ESP32 & GPS (${acc || 'locating'})…`;
        }
    }

    // ---------- Data Fetchers ----------
    async function pollLiveFuelAndDevice() {
        if (!isNavActive() || document.hidden) return;
        try {
            const res = await fetch('api/device/latest.php', { cache: 'no-store' });
            if (!res.ok) return;
            const data = await res.json();
            if (data && data.success && data.paired) {
                if (data.device && Number(data.device.tankLiters) > 0) {
                    tankLiters = Number(data.device.tankLiters);
                }
                if (data.reading && data.reading.fuelPercent != null) {
                    const pct = Number(data.reading.fuelPercent);
                    if (pct >= 0 && pct <= 100) {
                        fuelPct = pct;
                        fuelLiters = data.reading.fuelLiters != null
                            ? Number(data.reading.fuelLiters)
                            : (pct / 100) * tankLiters;
                    }
                    const ageSec = data.reading.created_at
                        ? (Date.now() - new Date(data.reading.created_at).getTime()) / 1000
                        : 9999;
                    deviceOnline = ageSec <= 75;
                }
            }
            renderFuelAndTelemetryHud();
            recalculateAndRenderStations();
        } catch (e) { /* silent */ }
    }

    async function pollMlRate() {
        if (!isNavActive() || document.hidden) return;
        try {
            const [mlRes, fcRes] = await Promise.all([
                fetch('ml_latest.php', { cache: 'no-store' }),
                fetch('api/user_price_forecast.php', { cache: 'no-store' }).catch(() => null)
            ]);
            if (mlRes && mlRes.ok) {
                const data = await mlRes.json();
                if (data && data.available !== false && Number(data.predicted_consumption_rate) > 0) {
                    mlRateLPerKm = Number(data.predicted_consumption_rate);
                    if (Number(data.avg_speed_kmh) > 0) avgSpeedKmh = Number(data.avg_speed_kmh);
                }
            }
            if (fcRes && fcRes.ok) {
                const fc = await fcRes.json();
                if (fc && fc.success && Array.isArray(fc.forecasts)) {
                    const gas = fc.forecasts.find(f => String(f.fuel_group || '').toLowerCase() === 'gasoline') || fc.forecasts[0];
                    if (gas && gas.trend === 'INCREASE') fuelForecastAdvice = 'Prices trending UP — good to fill';
                    else if (gas && gas.trend === 'DECREASE') fuelForecastAdvice = 'Prices trending DOWN — top up partial';
                    else fuelForecastAdvice = '';
                }
            }
            renderFuelAndTelemetryHud();
            recalculateAndRenderStations();
        } catch (e) { /* silent */ }
    }

    async function fetchStationsLive(showPulse) {
        if (!isNavActive() || document.hidden) return;
        const pulseEl = document.getElementById('navScanPulse');
        if (showPulse && pulseEl) pulseEl.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Syncing';
        try {
            const params = new URLSearchParams({ _t: String(Date.now()) });
            if (currentPos) {
                params.set('lat', String(currentPos.lat));
                params.set('lng', String(currentPos.lng));
            }
            const res = await fetch(`api/stations.php?${params.toString()}`, { cache: 'no-store' });
            const data = await res.json();
            if (data && data.success && Array.isArray(data.stations)) {
                allStations = data.stations;
                recalculateAndRenderStations();
            }
        } catch (e) {
            console.warn('ifuelmo_nav stations fetch:', e);
        } finally {
            if (pulseEl) pulseEl.innerHTML = `<i class="fa-solid fa-radar"></i> ${OCCLUSION_RADIUS_M}m Cull`;
        }
    }

    function getEffectiveRiderHeading() {
        if (currentPos && Number.isFinite(currentPos.heading)) return currentPos.heading;
        if (Number.isFinite(currentHeading)) return currentHeading;
        return Number.isFinite(compassHeading) ? compassHeading : 0;
    }

    function describeDirection(bearingDeg, riderHeadingDeg) {
        const signed = ((bearingDeg - riderHeadingDeg + 540) % 360) - 180;
        const absDiff = Math.abs(signed);
        let text = 'Straight ahead';
        if (absDiff <= 35) text = 'Straight ahead';
        else if (absDiff <= 80) text = signed > 0 ? 'Ahead right' : 'Ahead left';
        else if (absDiff <= 120) text = signed > 0 ? 'Turn right' : 'Turn left';
        else text = 'Behind you';
        return {
            signedDiff: signed,
            absDiff,
            text,
            isAhead: absDiff <= 85,
            isBehind: absDiff >= 115
        };
    }

    function prunePassedStations(nowTs) {
        passedStations.forEach((exp, id) => {
            if (exp <= nowTs) passedStations.delete(id);
        });
    }

    // ---------- Continuous 100m Occlusion Culling + Further Lookahead & Pass-By Redirect ----------
    function recalculateAndRenderStations() {
        if (!navMap) return;
        if (!currentPos) {
            rankedStations = [];
            activeTarget = null;
            targetClosestDistKm = null;
            if (routeLayer) routeLayer.clearLayers();
            if (guidedTargetLayer) guidedTargetLayer.clearLayers();
            renderStationMarkers([]);
            updateTopRecommendBanner(null, null, null);
            renderBottomStationList([], null);
            return;
        }

        const nowTs = Date.now();
        prunePassedStations(nowTs);

        const refLat = currentPos.lat;
        const refLng = currentPos.lng;
        const riderHeading = getEffectiveRiderHeading();
        const speed = getEffectiveSpeedKmh();
        const kmPerL = 1 / getEffectiveRateLPerKm();
        const pct = (fuelPct != null && Number.isFinite(fuelPct)) ? fuelPct : 50;
        const litersNum = (fuelLiters != null && Number.isFinite(fuelLiters)) ? fuelLiters : (pct / 100) * tankLiters;
        const estRangeKm = litersNum * kmPerL;
        const litersNeeded = Math.max(0.25, tankLiters * (1 - pct / 100));

        const visible = [];
        const evaluatedAll = [];

        allStations.forEach(s => {
            const lat = parseFloat(s.lat);
            const lng = parseFloat(s.lng);
            if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;

            const distKm = haversineKm(refLat, refLng, lat, lng);
            const bearingDeg = computeBearingDeg(refLat, refLng, lat, lng);
            const dirInfo = describeDirection(bearingDeg, riderHeading);
            const bestP = cheapestPriceObj(s);
            const price = bestP ? Number(bestP.price) : null;
            const evalPrice = price || 85;
            const litersToReach = distKm / Math.max(kmPerL, 1);
            const totalCost = (litersNeeded + litersToReach) * evalPrice;
            const reachable = distKm <= Math.max(estRangeKm * 0.85, 0.5);
            const etaMin = Math.max(1, Math.round((distKm / Math.max(10, speed)) * 60));

            const inRadius = distKm <= OCCLUSION_RADIUS_KM;
            const forwardWeight = dirInfo.absDiff <= 45 ? 0.78 : (dirInfo.absDiff <= 95 ? 1.15 : 2.15);
            const behindPenaltyKm = dirInfo.isBehind ? Math.max(0.8, distKm * 1.1) : 0;
            const smartScore = (reachable ? 0 : 10000) + totalCost + (distKm * 3.5);
            const lookaheadScore = (reachable ? 0 : 10000) + ((distKm * forwardWeight + behindPenaltyKm) * 18) + (totalCost * 0.45);

            const enriched = {
                ...s,
                lat,
                lng,
                distKm,
                bearingDeg,
                dirInfo,
                etaMin,
                price,
                fuelLabel: bestP ? bestP.label : '',
                totalCost,
                reachable,
                inRadius,
                smartScore,
                lookaheadScore
            };

            evaluatedAll.push(enriched);
            if (inRadius) visible.push(enriched);
        });

        const byNearest = [...visible].sort((a, b) => a.distKm - b.distKm);
        const byPrice = [...visible].sort((a, b) => (a.price ?? Infinity) - (b.price ?? Infinity));
        const bySmart = [...visible].sort((a, b) => a.smartScore - b.smartScore);

        const nearestId = byNearest[0] ? byNearest[0].id : null;
        const cheapestId = byPrice[0] ? byPrice[0].id : null;
        const unpassedInRadius = bySmart.filter(s => !passedStations.has(Number(s.id)));
        const bestInRadius = unpassedInRadius[0] || bySmart[0] || byNearest[0] || null;
        const bestInRadiusId = bestInRadius ? bestInRadius.id : null;

        visible.forEach(s => {
            s.isBest = (s.id === bestInRadiusId);
            s.isNearest = (s.id === nearestId);
            s.isCheapest = (s.id === cheapestId);
            s.isNear = true;
        });

        // Lookahead candidates (> 100m), prioritizing unpassed stations AHEAD along rider trajectory
        const furtherPool = evaluatedAll.filter(s => !s.inRadius);
        const unpassedFurther = furtherPool.filter(s => !passedStations.has(Number(s.id)));
        const aheadFurther = unpassedFurther.filter(s => !s.dirInfo.isBehind);
        const lookaheadSorted = (aheadFurther.length ? aheadFurther : (unpassedFurther.length ? unpassedFurther : furtherPool))
            .slice()
            .sort((a, b) => a.lookaheadScore - b.lookaheadScore);
        const bestLookahead = lookaheadSorted[0] || null;
        if (bestLookahead) bestLookahead.isLookaheadPick = true;

        if (sortMode === 'nearest') {
            rankedStations = byNearest;
        } else if (sortMode === 'price') {
            rankedStations = byPrice;
        } else {
            rankedStations = bySmart;
        }

        // Track active target & automatically redirect if rider passes by it
        let passedNameJustNow = '';
        if (activeTarget) {
            const refreshed = evaluatedAll.find(s => Number(s.id) === Number(activeTarget.id));
            if (!refreshed) {
                activeTarget = null;
                targetClosestDistKm = null;
                lastRoutedKey = '';
                lastRoutedPos = null;
                lastGuideSummary = null;
            } else {
                activeTarget = refreshed;
                if (targetClosestDistKm === null || refreshed.distKm < targetClosestDistKm) {
                    targetClosestDistKm = refreshed.distKm;
                }
                const movedAwayKm = refreshed.distKm - targetClosestDistKm;
                const isMoving = Number.isFinite(currentPos.speedKmh) && currentPos.speedKmh >= 5.5;
                const passedClose = (targetClosestDistKm <= 0.22) && (movedAwayKm >= 0.045) && (refreshed.dirInfo.isBehind || movedAwayKm >= 0.085);
                const passedBehind = (refreshed.distKm <= 0.35) && (refreshed.dirInfo.absDiff >= 120) && (movedAwayKm >= 0.025) && isMoving;

                if (passedClose || passedBehind) {
                    passedNameJustNow = refreshed.name || 'previous station';
                    passedStations.set(Number(refreshed.id), nowTs + PASS_COOLDOWN_MS);
                    activeTarget = null;
                    targetClosestDistKm = null;
                    targetManualLockId = null;
                    lastRoutedKey = '';
                    lastRoutedPos = null;
                    lastGuideSummary = null;
                }
            }
        }

        // Priority rule: stations WITHIN 100m always take priority over > 100m lookahead
        let betterSwitchName = '';
        const isManualLocked = targetManualLockId && activeTarget && Number(activeTarget.id) === Number(targetManualLockId);
        if (!isManualLocked) {
            if (unpassedInRadius.length > 0) {
                const candidate = unpassedInRadius[0];
                const shouldSwitchBetter = activeTarget
                    && activeTarget.inRadius
                    && Number(candidate.id) !== Number(activeTarget.id)
                    && (
                        (candidate.smartScore + 1.5 < activeTarget.smartScore)
                        || (activeTarget.dirInfo.isBehind && !candidate.dirInfo.isBehind)
                    );
                if (!activeTarget || !activeTarget.inRadius || passedStations.has(Number(activeTarget.id)) || shouldSwitchBetter) {
                    if (shouldSwitchBetter) betterSwitchName = candidate.name || 'Better station';
                    activeTarget = candidate;
                    targetClosestDistKm = activeTarget.distKm;
                }
            } else if (bestInRadius && !activeTarget) {
                activeTarget = bestInRadius;
                targetClosestDistKm = activeTarget.distKm;
            } else if (!activeTarget && bestLookahead) {
                activeTarget = bestLookahead;
                targetClosestDistKm = activeTarget.distKm;
            } else if (activeTarget && !activeTarget.inRadius && bestLookahead && Number(bestLookahead.id) !== Number(activeTarget.id)) {
                // Smoothly redirect if current further target ended up behind us while a closer station lies ahead
                if (activeTarget.dirInfo.isBehind && !bestLookahead.dirInfo.isBehind) {
                    activeTarget = bestLookahead;
                    targetClosestDistKm = activeTarget.distKm;
                }
            }
        }

        if (passedNameJustNow && activeTarget) {
            redirectBannerText = `Passed ${passedNameJustNow} → Redirecting to ${activeTarget.name}`;
            redirectBannerExpiresAt = nowTs + 7000;
            const banner = document.getElementById('navTopRecommendBanner');
            if (banner) {
                banner.classList.remove('redirected');
                void banner.offsetWidth;
                banner.classList.add('redirected');
            }
        } else if (betterSwitchName && activeTarget) {
            redirectBannerText = `Better in ${OCCLUSION_RADIUS_M}m → Guiding to ${betterSwitchName}`;
            redirectBannerExpiresAt = nowTs + 5000;
            const banner = document.getElementById('navTopRecommendBanner');
            if (banner) {
                banner.classList.remove('redirected');
                void banner.offsetWidth;
                banner.classList.add('redirected');
            }
        }

        updateTopRecommendBanner(bestInRadius, byNearest[0] || null, bestLookahead);
        renderStationMarkers(visible);
        renderGuidedTargetPin();
        renderBottomStationList(rankedStations, (!visible.length ? (activeTarget && !activeTarget.inRadius ? activeTarget : bestLookahead) : null));
        maybeUpdateRoutePreview(Boolean(passedNameJustNow || betterSwitchName));
    }

    function updateTopRecommendBanner(bestInRadius, nearestInRadius, bestLookahead) {
        const banner = document.getElementById('navTopRecommendBanner');
        const eyebrow = document.getElementById('navTopRecEyebrow');
        const nameEl = document.getElementById('navTopRecName');
        const metaEl = document.getElementById('navTopRecMeta');
        const guideEl = document.getElementById('navTopRecGuide');
        const priceEl = document.getElementById('navTopRecPrice');
        const goBtn = document.getElementById('navTopRecGoBtn');
        const wayBtn = document.getElementById('navTopRecGuideBtn');
        const nearestChip = document.getElementById('navNearestQuick');

        const spotlight = activeTarget || bestInRadius || bestLookahead;

        if (nearestChip) {
            if (!currentPos) nearestChip.textContent = 'Waiting GPS…';
            else if (nearestInRadius) nearestChip.textContent = `Nearest: ${formatDist(nearestInRadius.distKm)}`;
            else if (spotlight) nearestChip.textContent = `Next ahead: ${formatDist(spotlight.distKm)}`;
            else nearestChip.textContent = `0 within ${OCCLUSION_RADIUS_M}m`;
        }

        if (!banner) return;
        if (!spotlight) {
            banner.classList.add('hidden');
            return;
        }

        banner.classList.remove('hidden', 'approaching', 'lookahead', 'low-fuel');
        const isInRadius = Boolean(spotlight.inRadius || spotlight.distKm <= OCCLUSION_RADIUS_KM);
        const isLowFuel = Boolean(document.getElementById('navFuelCard')?.classList.contains('state-low')
            || document.getElementById('navFuelCard')?.classList.contains('state-warn'));

        if (isInRadius) {
            banner.classList.add('approaching');
        } else {
            banner.classList.add('lookahead');
            if (isLowFuel) banner.classList.add('low-fuel');
        }

        const dir = spotlight.dirInfo || { signedDiff: 0, text: 'Ahead' };
        const arrowRot = Math.round(dir.signedDiff || 0);
        const dirBadge = `<span style="display:inline-flex;align-items:center;gap:3px;padding:1px 6px;border-radius:999px;background:rgba(255,255,255,0.12);color:#fff;font-size:9px;"><i class="fa-solid fa-arrow-up" style="transform:rotate(${arrowRot}deg);display:inline-block;"></i> ${escapeHtml(dir.text)}</span>`;

        if (eyebrow) {
            if (isInRadius && spotlight.isBest) {
                eyebrow.innerHTML = `<i class="fa-solid fa-award"></i> PRIORITY IN ${OCCLUSION_RADIUS_M}M (${formatDist(spotlight.distKm)}) ${dirBadge}`;
            } else if (isInRadius && spotlight.isNearest) {
                eyebrow.innerHTML = `<i class="fa-solid fa-location-dot"></i> NEAREST IN ${OCCLUSION_RADIUS_M}M (${formatDist(spotlight.distKm)}) ${dirBadge}`;
            } else if (isInRadius) {
                eyebrow.innerHTML = `<i class="fa-solid fa-route"></i> IN ${OCCLUSION_RADIUS_M}M ZONE (${formatDist(spotlight.distKm)}) ${dirBadge}`;
            } else {
                const tagTitle = isLowFuel ? 'REFUEL GUIDE AHEAD' : 'NEXT STATION AHEAD';
                eyebrow.innerHTML = `<i class="fa-solid fa-compass"></i> ${tagTitle} (${formatDist(spotlight.distKm)}) ${dirBadge}`;
            }
        }
        if (nameEl) nameEl.textContent = spotlight.name || 'Gas Station';
        if (metaEl) {
            const routeDistStr = (lastGuideSummary && Number(lastGuideSummary.id) === Number(spotlight.id))
                ? `${formatDist(lastGuideSummary.routeDistKm)} road (~${lastGuideSummary.routeEtaMin} min)`
                : `${formatDist(spotlight.distKm)} (~${spotlight.etaMin} min)`;
            const fuelStr = fuelPct != null ? `${Math.round(fuelPct)}% fuel` : 'Live fuel';
            metaEl.textContent = `${routeDistStr} · ${fuelStr}${spotlight.fuelLabel ? ' · ' + spotlight.fuelLabel : ''}`;
        }
        if (guideEl) {
            const hasRedirectNotice = redirectBannerText && Date.now() < redirectBannerExpiresAt;
            if (hasRedirectNotice) {
                guideEl.textContent = `↪ ${redirectBannerText}`;
                guideEl.classList.remove('hidden');
            } else if (!isInRadius) {
                const tip = fuelForecastAdvice ? ` · ${fuelForecastAdvice}` : ' · Auto-switches if station enters 100m or passed';
                guideEl.textContent = `Guiding route on map${tip}`;
                guideEl.classList.remove('hidden');
            } else if (fuelForecastAdvice) {
                guideEl.innerHTML = `<i class="fa-solid fa-lightbulb" style="color:#e5a00d;margin-right:4px;"></i> `;
                guideEl.appendChild(document.createTextNode(fuelForecastAdvice));
                guideEl.classList.remove('hidden');
            } else {
                guideEl.classList.add('hidden');
            }
        }
        if (priceEl) priceEl.textContent = spotlight.price != null ? `₱${spotlight.price.toFixed(2)}` : '—';

        if (wayBtn) {
            wayBtn.onclick = (e) => {
                e.stopPropagation();
                if (!navMap || !currentPos) return;
                followMode = false;
                updateFollowBtn();
                if (typeof navMap.fitBounds === 'function') {
                    const bounds = L.latLngBounds([[currentPos.lat, currentPos.lng], [spotlight.lat, spotlight.lng]]);
                    navMap.fitBounds(bounds.pad(0.28), { maxZoom: 17, animate: true });
                } else {
                    navMap.flyTo([spotlight.lat, spotlight.lng], 16, { duration: 0.5 });
                }
                maybeUpdateRoutePreview(true);
            };
        }

        if (goBtn) {
            goBtn.onclick = (e) => {
                e.stopPropagation();
                window.ifuelmoNavLaunchExternal(spotlight.id, 'google');
            };
        }
        const tapArea = document.getElementById('navTopRecTap');
        if (tapArea) {
            tapArea.onclick = () => {
                followMode = false;
                updateFollowBtn();
                navMap.flyTo([spotlight.lat, spotlight.lng], 17, { duration: 0.5 });
            };
        }
    }

    function renderGuidedTargetPin() {
        if (!guidedTargetLayer) return;
        guidedTargetLayer.clearLayers();
        if (!activeTarget || activeTarget.inRadius || activeTarget.distKm <= OCCLUSION_RADIUS_KM) return;

        const priceLabel = activeTarget.price != null ? `₱${activeTarget.price.toFixed(1)}` : 'Fuel';
        const iconHtml = `
            <div style="display:flex;flex-direction:column;align-items:center;transform:translate(-50%,-100%);">
                <div style="background:#0ea5e9;color:#fff;border:2px solid #e0f2fe;border-radius:999px;padding:3px 8px;font-size:10px;font-weight:800;white-space:nowrap;box-shadow:0 4px 12px rgba(14,165,233,0.65);display:flex;align-items:center;gap:4px;">
                    <i class="fa-solid fa-diamond-turn-right" style="font-size:9px;"></i>
                    <span>${priceLabel} · ${formatDist(activeTarget.distKm)}</span>
                </div>
                <div style="width:0;height:0;border-left:5px solid transparent;border-right:5px solid transparent;border-top:6px solid #0ea5e9;margin-top:-1px;"></div>
            </div>`;
        const icon = L.divIcon({
            html: iconHtml,
            className: 'ifuelmo-guided-pin',
            iconSize: [0, 0],
            iconAnchor: [0, 0]
        });
        L.marker([activeTarget.lat, activeTarget.lng], { icon, zIndexOffset: 1500 })
            .addTo(guidedTargetLayer)
            .bindPopup(`<strong>${escapeHtml(activeTarget.name)}</strong><br>${formatDist(activeTarget.distKm)} ahead · ${priceLabel}`);
    }

    function renderStationMarkers(stations) {
        if (!stationsLayer) return;
        const visibleIds = new Set(stations.map(s => Number(s.id)));

        // Cull previously rendered markers that are now > 100m away
        activeMarkersById.forEach((marker, id) => {
            if (!visibleIds.has(id)) {
                stationsLayer.removeLayer(marker);
                activeMarkersById.delete(id);
            }
        });

        // Add or update only stations currently inside 100m
        stations.forEach(s => {
            const sid = Number(s.id);
            const bg = s.isBest ? '#22c55e' : (s.isNearest ? '#3b82f6' : (s.isCheapest ? '#eab308' : '#1e293b'));
            const txtColor = (s.isBest || s.isCheapest) ? '#052e16' : '#fff';
            const border = s.isBest ? '#bbf7d0' : '#ffffff';
            const priceLabel = s.price != null ? `₱${s.price.toFixed(1)}` : 'Fuel';
            const iconHtml = `
                <div style="display:flex;flex-direction:column;align-items:center;transform:translate(-50%,-100%);">
                    <div style="background:${bg};color:${txtColor};border:2px solid ${border};border-radius:999px;padding:2px 7px;font-size:10px;font-weight:800;white-space:nowrap;box-shadow:0 3px 10px rgba(0,0,0,0.55);display:flex;align-items:center;gap:4px;">
                        <i class="fas ${s.isBest ? 'fa-award' : (s.isNearest ? 'fa-star' : 'fa-gas-pump')}" style="font-size:9px;"></i>
                        <span>${priceLabel}</span>
                    </div>
                    <div style="width:0;height:0;border-left:5px solid transparent;border-right:5px solid transparent;border-top:6px solid ${bg};margin-top:-1px;"></div>
                </div>`;

            const icon = L.divIcon({
                html: iconHtml,
                className: 'ifuelmo-map-pin',
                iconSize: [0, 0],
                iconAnchor: [0, 0]
            });

            const popupPricesHtml = (Array.isArray(s.prices) && s.prices.length)
                ? s.prices.map(p => `<div style="display:flex;justify-content:space-between;font-size:11px;gap:10px;"><span>${escapeHtml(p.label)}</span><strong style="color:#22c55e;">₱${Number(p.price).toFixed(2)}</strong></div>`).join('')
                : '<div style="font-size:11px;color:#94a3b8;">No prices yet</div>';
            const popup = `
                <div style="min-width:195px;">
                    <strong style="font-size:13px;display:block;margin-bottom:2px;">${escapeHtml(s.name)}</strong>
                    <div style="font-size:11px;color:#94a3b8;margin-bottom:6px;">${formatDist(s.distKm)} (~${s.etaMin} min)</div>
                    <div style="margin-bottom:8px;">${popupPricesHtml}</div>
                    <div style="display:flex;gap:6px;">
                        <button onclick="window.ifuelmoNavSelectStation(${sid})" style="flex:1;background:#3b82f6;color:#fff;border:none;border-radius:6px;padding:6px;font-size:11px;font-weight:700;cursor:pointer;">Target</button>
                        <button onclick="window.ifuelmoNavLaunchExternal(${sid},'google')" style="flex:1;background:#22c55e;color:#052e16;border:none;border-radius:6px;padding:6px;font-size:11px;font-weight:700;cursor:pointer;">Google Maps</button>
                    </div>
                </div>`;

            const existing = activeMarkersById.get(sid);
            if (existing) {
                existing.setLatLng([s.lat, s.lng]);
                existing.setIcon(icon);
                existing.setZIndexOffset(s.isBest ? 1100 : (s.isNearest ? 1000 : 800));
                existing.setPopupContent(popup);
            } else {
                const marker = L.marker([s.lat, s.lng], {
                    icon,
                    zIndexOffset: s.isBest ? 1100 : (s.isNearest ? 1000 : 800)
                }).addTo(stationsLayer).bindPopup(popup);
                activeMarkersById.set(sid, marker);
            }
        });
    }

    function renderBottomStationList(list, lookaheadStation) {
        const listEl = document.getElementById('navStationList');
        const countEl = document.getElementById('navStationCount');
        if (countEl) countEl.textContent = String(list.length);
        if (!listEl) return;

        if (!currentPos) {
            listEl.innerHTML = `<div class="ifuelmo-sheet-empty"><i class="fa-solid fa-satellite-dish fa-spin"></i> Waiting for live GPS position to scan within ${OCCLUSION_RADIUS_M}m…</div>`;
            return;
        }

        const pctStr = fuelPct != null ? `${Math.round(fuelPct)}% fuel` : '--% fuel';
        if (!list.length) {
            if (!lookaheadStation) {
                listEl.innerHTML = `<div class="ifuelmo-sheet-empty"><i class="fa-solid fa-radar"></i> No gas station within ${OCCLUSION_RADIUS_M}m right now — automatically scanning as you ride.</div>`;
                return;
            }
            const s = lookaheadStation;
            const dirText = s.dirInfo ? s.dirInfo.text : 'Ahead';
            const allPricesHtml = (Array.isArray(s.prices) && s.prices.length)
                ? s.prices.map(p => `<span style="background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.1);border-radius:4px;padding:1px 5px;font-size:10px;color:#e2e8f0;">${escapeHtml(p.label)}: <strong style="color:#38bdf8;">₱${Number(p.price).toFixed(2)}</strong></span>`).join('')
                : '<span style="font-size:10px;color:#94a3b8;">No prices in DB</span>';
            listEl.innerHTML = `
                <div style="font-size:11px;color:#94a3b8;padding:4px 2px 8px;">
                    <i class="fa-solid fa-radar"></i> 0 within ${OCCLUSION_RADIUS_M}m — guiding to best station ahead:
                </div>
                <div class="ifuelmo-nav-station-card is-best">
                    <div class="ifuelmo-nav-card-top" onclick="window.ifuelmoNavSelectStation(${s.id})">
                        <div style="min-width:0;flex:1;">
                            <div class="ifuelmo-nav-card-badges">
                                <span class="ifuelmo-tag" style="background:rgba(56,189,248,0.2);color:#7dd3fc;">NEXT AHEAD (${formatDist(s.distKm)})</span>
                                <span class="ifuelmo-tag" style="background:rgba(255,255,255,0.1);color:#e2e8f0;">${escapeHtml(dirText)}</span>
                            </div>
                            <strong style="font-size:13px;color:#fff;display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escapeHtml(s.name)}</strong>
                            <div style="font-size:11px;color:#94a3b8;margin-top:2px;">
                                ${formatDist(s.distKm)} · ~${s.etaMin} min · ${pctStr}
                            </div>
                            <div style="display:flex;flex-wrap:wrap;gap:4px;margin-top:5px;">${allPricesHtml}</div>
                        </div>
                        <div style="text-align:right;flex-shrink:0;">
                            <strong style="font-size:15px;color:#38bdf8;">${s.price != null ? '₱' + s.price.toFixed(2) : '—'}</strong>
                            <div style="font-size:10px;color:#94a3b8;">${s.fuelLabel ? escapeHtml(s.fuelLabel) : 'Guided'}</div>
                        </div>
                    </div>
                    <div class="ifuelmo-nav-card-actions">
                        <button type="button" class="ifuelmo-nav-card-btn" onclick="window.ifuelmoNavSelectStation(${s.id})">
                            <i class="fa-solid fa-route"></i> Way
                        </button>
                        <button type="button" class="ifuelmo-nav-card-btn primary" onclick="window.ifuelmoNavLaunchExternal(${s.id},'google')">
                            <i class="fa-brands fa-google"></i> Maps
                        </button>
                        <button type="button" class="ifuelmo-nav-card-btn waze" onclick="window.ifuelmoNavLaunchExternal(${s.id},'waze')">
                            <i class="fa-brands fa-waze"></i> Waze
                        </button>
                    </div>
                </div>`;
            return;
        }
        listEl.innerHTML = list.map(s => {
            const tags = [];
            if (s.isBest) tags.push('<span class="ifuelmo-tag ifuelmo-tag-best">MOST RECOMMENDED</span>');
            if (s.isNearest) tags.push('<span class="ifuelmo-tag ifuelmo-tag-nearest">NEAREST</span>');
            if (s.isCheapest) tags.push('<span class="ifuelmo-tag ifuelmo-tag-cheapest">CHEAPEST</span>');
            tags.push(`<span class="ifuelmo-tag ifuelmo-tag-near">WITHIN ${OCCLUSION_RADIUS_M}M</span>`);

            const isSelected = activeTarget && activeTarget.id === s.id;
            const allPricesHtml = (Array.isArray(s.prices) && s.prices.length)
                ? s.prices.map(p => `<span style="background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.1);border-radius:4px;padding:1px 5px;font-size:10px;color:#e2e8f0;">${escapeHtml(p.label)}: <strong style="color:#4ade80;">₱${Number(p.price).toFixed(2)}</strong></span>`).join('')
                : '<span style="font-size:10px;color:#94a3b8;">No prices in DB</span>';
            return `
                <div class="ifuelmo-nav-station-card ${s.isBest || isSelected ? 'is-best' : ''}">
                    <div class="ifuelmo-nav-card-top" onclick="window.ifuelmoNavSelectStation(${s.id})">
                        <div style="min-width:0;flex:1;">
                            ${tags.length ? `<div class="ifuelmo-nav-card-badges">${tags.join('')}</div>` : ''}
                            <strong style="font-size:13px;color:#fff;display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escapeHtml(s.name)}</strong>
                            <div style="font-size:11px;color:#94a3b8;margin-top:2px;">
                                ${formatDist(s.distKm)} · ~${s.etaMin} min · ${pctStr}
                            </div>
                            <div style="display:flex;flex-wrap:wrap;gap:4px;margin-top:5px;">${allPricesHtml}</div>
                        </div>
                        <div style="text-align:right;flex-shrink:0;">
                            <strong style="font-size:15px;color:#4ade80;">${s.price != null ? '₱' + s.price.toFixed(2) : '—'}</strong>
                            <div style="font-size:10px;color:#94a3b8;">${s.fuelLabel ? escapeHtml(s.fuelLabel) : (s.reachable === false ? 'Low range' : 'Est. ₱' + s.totalCost.toFixed(0))}</div>
                        </div>
                    </div>
                    <div class="ifuelmo-nav-card-actions">
                        <button type="button" class="ifuelmo-nav-card-btn" onclick="window.ifuelmoNavSelectStation(${s.id})">
                            <i class="fa-solid fa-route"></i> Preview
                        </button>
                        <button type="button" class="ifuelmo-nav-card-btn primary" onclick="window.ifuelmoNavLaunchExternal(${s.id},'google')">
                            <i class="fa-brands fa-google"></i> Maps
                        </button>
                        <button type="button" class="ifuelmo-nav-card-btn waze" onclick="window.ifuelmoNavLaunchExternal(${s.id},'waze')">
                            <i class="fa-brands fa-waze"></i> Waze
                        </button>
                    </div>
                </div>`;
        }).join('');
    }

    // ---------- Live Route Polyline to Active Target ----------
    async function maybeUpdateRoutePreview(force) {
        if (!navMap || !routeLayer || !currentPos || !activeTarget) return;
        const targetKey = String(activeTarget.id);
        const movedM = lastRoutedPos
            ? haversineKm(lastRoutedPos.lat, lastRoutedPos.lng, currentPos.lat, currentPos.lng) * 1000
            : Infinity;

        if (!force && lastRoutedKey === targetKey && movedM < REROUTE_DIST_M) return;

        if (lastRoutedKey !== targetKey) {
            routeLayer.clearLayers();
            // Immediate dashed guide line until OSRM road geometry finishes loading
            L.polyline(
                [[currentPos.lat, currentPos.lng], [activeTarget.lat, activeTarget.lng]],
                { color: '#38bdf8', weight: 4, opacity: 0.75, dashArray: '8, 8' }
            ).addTo(routeLayer);
        }

        lastRoutedKey = targetKey;
        lastRoutedPos = { lat: currentPos.lat, lng: currentPos.lng };
        try {
            const url = `https://router.project-osrm.org/route/v1/driving/${currentPos.lng},${currentPos.lat};${activeTarget.lng},${activeTarget.lat}?overview=full&geometries=geojson`;
            const res = await fetch(url);
            const data = await res.json();
            if (!activeTarget || String(activeTarget.id) !== targetKey) return;
            if (data && data.routes && data.routes[0] && data.routes[0].geometry) {
                routeLayer.clearLayers();
                const routeObj = data.routes[0];
                const latlngs = routeObj.geometry.coordinates.map(c => [c[1], c[0]]);
                L.polyline(latlngs, { color: '#38bdf8', weight: 8, opacity: 0.32 }).addTo(routeLayer);
                L.polyline(latlngs, { color: '#0284c7', weight: 4.5, opacity: 0.96 }).addTo(routeLayer);
                const rDistKm = Number(routeObj.distance || 0) / 1000;
                const rEtaMin = Math.max(1, Math.round(Number(routeObj.duration || 0) / 60));
                lastGuideSummary = { id: activeTarget.id, routeDistKm: rDistKm, routeEtaMin: rEtaMin };
                const metaEl = document.getElementById('navTopRecMeta');
                if (metaEl && rDistKm > 0) {
                    const fuelStr = fuelPct != null ? `${Math.round(fuelPct)}% fuel` : 'Live fuel';
                    metaEl.textContent = `${formatDist(rDistKm)} road (~${rEtaMin} min) · ${fuelStr}${activeTarget.fuelLabel ? ' · ' + activeTarget.fuelLabel : ''}`;
                }
            }
        } catch (e) { /* keep straight fallback dashed line on network hiccup */ }
    }

    function getCurrentMapBearing() {
        return (navMap && typeof navMap.getBearing === 'function') ? Number(navMap.getBearing()) || 0 : 0;
    }

    function unwrapAngle(currentContinuous, targetDeg) {
        const diff = ((targetDeg - currentContinuous + 540) % 360) - 180;
        return currentContinuous + diff;
    }

    function syncVisualRotationOverlays() {
        const bearing = getCurrentMapBearing();
        const chev = (chevronElRef && chevronElRef.isConnected)
            ? chevronElRef
            : document.querySelector('#ifuelmoNavMap .ifuelmo-moto-chevron');
        if (chev) {
            chevronElRef = chev;
            const visualHeading = compassMode ? smoothHeading : currentHeading;
            const targetRelDeg = (visualHeading + bearing + 360) % 360;
            arrowVisualDeg = unwrapAngle(arrowVisualDeg, targetRelDeg);
            chev.style.transform = `rotate(${arrowVisualDeg.toFixed(1)}deg)`;
        }
        const icon = document.querySelector('#navCompassBtn .ifuelmo-compass-icon');
        if (icon) {
            icon.style.transform = `rotate(${Math.round(bearing)}deg)`;
        }
    }

    // ---------- Live Motorcycle Marker ----------
    function renderMotoPosition(lat, lng, acc, speedKmh, headingDeg) {
        if (!navMap) return;
        const canRotate = typeof navMap.setBearing === 'function';
        if (typeof headingDeg === 'number' && !isNaN(headingDeg) && (!speedKmh || speedKmh > 1.0)) {
            const hDiff = ((headingDeg - currentHeading + 540) % 360) - 180;
            currentHeading = (currentHeading + hDiff * 0.45 + 360) % 360;
            if (compassMode && (speedKmh >= 6.0 || !compassListenersBound || !hasAbsoluteCompass)) {
                compassHeading = currentHeading;
                scheduleCompassApply();
            }
        }
        const bearing = getCurrentMapBearing();
        const visualHeading = (compassMode && canRotate) ? smoothHeading : currentHeading;
        const targetRelDeg = canRotate
            ? ((visualHeading + bearing + 360) % 360)
            : currentHeading;
        arrowVisualDeg = unwrapAngle(arrowVisualDeg, targetRelDeg);

        if (motoMarker) {
            // Update position only — never recreate DOM via setIcon() so arrow/pulse never glitch
            motoMarker.setLatLng([lat, lng]);
            syncVisualRotationOverlays();
        } else {
            const icon = L.divIcon({
                html: `
                    <div style="position:relative;width:44px;height:44px;display:flex;align-items:center;justify-content:center;pointer-events:none;">
                        <div class="ifuelmo-moto-pulse"></div>
                        <div style="width:32px;height:32px;border-radius:50%;background:rgba(15,23,42,0.94);border:2.5px solid #38bdf8;display:flex;align-items:center;justify-content:center;box-shadow:0 0 14px rgba(56,189,248,0.85);">
                            <div class="ifuelmo-moto-chevron" style="transform:rotate(${arrowVisualDeg.toFixed(1)}deg);will-change:transform;display:flex;">
                                <svg viewBox="0 0 24 24" width="20" height="20">
                                    <path d="M12 2 L20 20 L12 15.5 L4 20 Z" fill="#38bdf8" stroke="#fff" stroke-width="1.5" stroke-linejoin="round"/>
                                </svg>
                            </div>
                        </div>
                    </div>`,
                className: 'ifuelmo-moto-marker',
                iconSize: [44, 44],
                iconAnchor: [22, 22]
            });
            motoMarker = L.marker([lat, lng], { icon, zIndexOffset: 2000 }).addTo(navMap);
            chevronElRef = document.querySelector('#ifuelmoNavMap .ifuelmo-moto-chevron');
        }

        const safeAcc = Math.min(Math.max(acc || 15, 8), 180);
        if (motoAccuracyCircle) {
            motoAccuracyCircle.setLatLng([lat, lng]).setRadius(safeAcc);
        } else {
            motoAccuracyCircle = L.circle([lat, lng], {
                radius: safeAcc,
                color: '#38bdf8',
                weight: 1,
                fillColor: '#38bdf8',
                fillOpacity: 0.12,
                interactive: false
            }).addTo(navMap);
        }

        if (cullZoneCircle) {
            cullZoneCircle.setLatLng([lat, lng]);
        } else {
            cullZoneCircle = L.circle([lat, lng], {
                radius: OCCLUSION_RADIUS_M,
                color: '#22c55e',
                weight: 1.5,
                dashArray: '6, 6',
                fillColor: '#22c55e',
                fillOpacity: 0.05,
                interactive: false
            }).addTo(navMap);
        }

        if (followMode && isNavActive()) {
            navMap.panTo([lat, lng], { animate: true, duration: 0.45 });
        }
    }

    function onNavGpsPosition(pos) {
        if (!pos || !pos.coords) return;
        lastGpsTs = Date.now();
        const lat = pos.coords.latitude;
        const lng = pos.coords.longitude;
        const speedKmh = (typeof pos.coords.speed === 'number' && pos.coords.speed >= 0)
            ? pos.coords.speed * 3.6
            : (telemetryState && Number.isFinite(telemetryState.lastSpeedKmh) ? telemetryState.lastSpeedKmh : 0);

        // Compute GPS course heading when moving >= 6m (ignores jitter when parked)
        let travelHeading = (typeof pos.coords.heading === 'number' && !isNaN(pos.coords.heading) && pos.coords.heading >= 0)
            ? pos.coords.heading
            : null;
        if (prevCourseFix && (lastGpsTs - prevCourseFix.ts) <= 20000) {
            const movedM = haversineKm(prevCourseFix.lat, prevCourseFix.lng, lat, lng) * 1000;
            if (movedM >= 6) {
                if (travelHeading === null || speedKmh >= 5.0) {
                    travelHeading = computeBearingDeg(prevCourseFix.lat, prevCourseFix.lng, lat, lng);
                }
                prevCourseFix = { lat, lng, ts: lastGpsTs };
            }
        } else {
            prevCourseFix = { lat, lng, ts: lastGpsTs };
        }

        const firstFix = !currentPos;
        currentPos = {
            lat,
            lng,
            acc: pos.coords.accuracy || 20,
            speedKmh,
            heading: travelHeading,
            ts: lastGpsTs
        };

        renderMotoPosition(lat, lng, currentPos.acc, speedKmh, travelHeading);
        recalculateAndRenderStations();
        if (firstFix && navMap && followMode) {
            navMap.setView([lat, lng], 17);
            fetchStationsLive(false);
        }
        renderFuelAndTelemetryHud();
    }

    function updateFollowBtn() {
        const btn = document.getElementById('navFollowBtn');
        if (btn) btn.classList.toggle('active', followMode);
    }

    function updateCompassBtn() {
        const btn = document.getElementById('navCompassBtn');
        if (btn) {
            btn.classList.toggle('active', compassMode);
            btn.title = compassMode
                ? 'Heading-Up Compass ON (Tap for North-Up)'
                : 'North-Up / Manual 360° (Tap to follow heading)';
        }
        syncVisualRotationOverlays();
    }

    function setMapBearingProgrammatic(deg) {
        if (!navMap || typeof navMap.setBearing !== 'function') return;
        isProgrammaticRotate = true;
        try {
            navMap.setBearing(deg);
        } finally {
            isProgrammaticRotate = false;
        }
        syncVisualRotationOverlays();
    }

    function applyCompassRotationFrame() {
        compassRaf = null;
        if (!navMap || !isNavActive()) return;
        if (compassMode) {
            const diff = ((compassHeading - smoothHeading + 540) % 360) - 180;
            smoothHeading = (smoothHeading + (diff * 0.32) + 360) % 360;
            setMapBearingProgrammatic(-smoothHeading);
            if (Math.abs(diff) > 0.5) {
                compassRaf = requestAnimationFrame(applyCompassRotationFrame);
            }
        }
        updateCompassBtn();
    }

    function scheduleCompassApply() {
        if (!compassRaf && compassMode) {
            compassRaf = requestAnimationFrame(applyCompassRotationFrame);
        }
    }

    function handleCompassOrientation(event) {
        if (!event) return;
        const isAbsEvent = (event.type === 'deviceorientationabsolute') || (event.absolute === true);
        if (event.type === 'deviceorientation' && hasAbsoluteCompass && typeof event.webkitCompassHeading !== 'number') {
            return;
        }
        if (isAbsEvent) hasAbsoluteCompass = true;

        let heading = null;
        if (typeof event.webkitCompassHeading === 'number' && !isNaN(event.webkitCompassHeading) && event.webkitCompassHeading >= 0) {
            heading = event.webkitCompassHeading;
        } else if (typeof event.alpha === 'number' && !isNaN(event.alpha) && event.beta !== null && event.gamma !== null) {
            const raw = getTiltCompensatedHeading(event.alpha, event.beta, event.gamma);
            const screenAngle = (window.screen && window.screen.orientation && typeof window.screen.orientation.angle === 'number')
                ? window.screen.orientation.angle
                : (typeof window.orientation === 'number' ? window.orientation : 0);
            heading = (raw + screenAngle + 360) % 360;
        } else if (typeof event.alpha === 'number' && !isNaN(event.alpha)) {
            heading = (360 - event.alpha + 360) % 360;
        }
        if (heading === null || !Number.isFinite(heading)) return;

        // When riding faster (>= 8 km/h), prefer GPS travel bearing over handlebar magnetic compass jitter
        const ridingFast = Boolean(currentPos && currentPos.speedKmh >= 8 && currentPos.heading !== null);
        if (!ridingFast) {
            const diff = ((heading - compassHeading + 540) % 360) - 180;
            if (Math.abs(diff) < 2.2) return; // Ignore tiny sensor jitter while parked
            compassHeading = (compassHeading + diff * 0.25 + 360) % 360;
            currentHeading = compassHeading;
            if (isNavActive()) {
                if (compassMode) scheduleCompassApply();
                else syncVisualRotationOverlays();
            }
        }
    }

    function bindCompassListeners() {
        if (compassListenersBound || !window.DeviceOrientationEvent) return;
        window.addEventListener('deviceorientationabsolute', handleCompassOrientation, true);
        window.addEventListener('deviceorientation', handleCompassOrientation, true);
        compassListenersBound = true;
    }

    async function requestCompassPermissionIfNeeded() {
        if (typeof DeviceOrientationEvent !== 'undefined' && typeof DeviceOrientationEvent.requestPermission === 'function') {
            try {
                const state = await DeviceOrientationEvent.requestPermission();
                if (state === 'granted') {
                    bindCompassListeners();
                    return true;
                }
                return false;
            } catch (e) {
                return false;
            }
        }
        bindCompassListeners();
        return true;
    }

    // ---------- Global Card Actions ----------
    window.ifuelmoNavSelectStation = function (stationId) {
        const found = allStations.find(s => Number(s.id) === Number(stationId))
            || rankedStations.find(s => Number(s.id) === Number(stationId));
        if (!found || !navMap) return;
        passedStations.delete(Number(stationId));
        targetManualLockId = Number(stationId);
        activeTarget = {
            ...found,
            lat: parseFloat(found.lat),
            lng: parseFloat(found.lng)
        };
        targetClosestDistKm = currentPos ? haversineKm(currentPos.lat, currentPos.lng, activeTarget.lat, activeTarget.lng) : null;
        recalculateAndRenderStations();
        maybeUpdateRoutePreview(true);
        followMode = false;
        updateFollowBtn();
        if (currentPos && typeof navMap.fitBounds === 'function') {
            navMap.fitBounds(L.latLngBounds([[currentPos.lat, currentPos.lng], [activeTarget.lat, activeTarget.lng]]).pad(0.28), { maxZoom: 17, animate: true });
        } else {
            navMap.flyTo([activeTarget.lat, activeTarget.lng], 16, { duration: 0.6 });
        }
    };

    window.ifuelmoNavLaunchExternal = function (stationId, app) {
        const found = rankedStations.find(s => Number(s.id) === Number(stationId))
            || allStations.find(s => Number(s.id) === Number(stationId))
            || activeTarget;
        if (!found) return;
        const lat = parseFloat(found.lat);
        const lng = parseFloat(found.lng);
        const name = String(found.name || 'Gas Station');
        if (typeof window.startArrivalTracking === 'function') {
            window.startArrivalTracking(lat, lng, name);
        }
        const url = app === 'waze'
            ? `https://waze.com/ul?ll=${lat},${lng}&navigate=yes`
            : (currentPos
                ? `https://www.google.com/maps/dir/?api=1&origin=${currentPos.lat},${currentPos.lng}&destination=${lat},${lng}&travelmode=driving`
                : `https://www.google.com/maps/dir/?api=1&destination=${lat},${lng}&travelmode=driving`);
        window.open(url, '_blank');
    };

    // ---------- Lifecycle ----------
    function startActiveLoops() {
        if (navWatchId === null && navigator.geolocation) {
            navWatchId = navigator.geolocation.watchPosition(
                onNavGpsPosition,
                () => {},
                { enableHighAccuracy: true, maximumAge: 0, timeout: 12000 }
            );
        }
        if (!watchdogTimer && navigator.geolocation) {
            watchdogTimer = setInterval(() => {
                if (!isNavActive() || document.hidden) return;
                if ((Date.now() - lastGpsTs) < GPS_WATCHDOG_MS) return;
                navigator.geolocation.getCurrentPosition(
                    onNavGpsPosition,
                    () => {},
                    { enableHighAccuracy: true, maximumAge: 0, timeout: 8000 }
                );
            }, GPS_WATCHDOG_MS);
        }
        if (!deviceTimer) {
            pollLiveFuelAndDevice();
            deviceTimer = setInterval(pollLiveFuelAndDevice, DEVICE_POLL_MS);
        }
        if (!mlTimer) {
            pollMlRate();
            mlTimer = setInterval(pollMlRate, ML_REFRESH_MS);
        }
        if (!stationTimer) {
            fetchStationsLive(true);
            stationTimer = setInterval(() => fetchStationsLive(false), STATION_REFRESH_MS);
        }
    }

    function stopActiveLoops() {
        if (navWatchId !== null && navigator.geolocation) {
            navigator.geolocation.clearWatch(navWatchId);
            navWatchId = null;
        }
        if (watchdogTimer) { clearInterval(watchdogTimer); watchdogTimer = null; }
        if (deviceTimer) { clearInterval(deviceTimer); deviceTimer = null; }
        if (mlTimer) { clearInterval(mlTimer); mlTimer = null; }
        if (stationTimer) { clearInterval(stationTimer); stationTimer = null; }
        if (compassRaf) { cancelAnimationFrame(compassRaf); compassRaf = null; }
    }

    function setupUIControls() {
        const sheet = document.getElementById('navBottomSheet');
        const page = document.getElementById('ifuelmoNavPage');
        const toggle = document.getElementById('navSheetToggle');
        const chevron = document.getElementById('navSheetChevron');
        const detailsToggleBtn = document.getElementById('navToggleDetailsBtn');

        function applyDetailsVisibility(hidden) {
            if (page) page.classList.toggle('hud-details-hidden', hidden);
            if (detailsToggleBtn) {
                detailsToggleBtn.classList.toggle('is-hidden-state', hidden);
                detailsToggleBtn.title = hidden
                    ? 'Show ESP32 status & recommended station'
                    : 'Hide ESP32 status & recommended station';
                detailsToggleBtn.innerHTML = hidden
                    ? '<i class="fa-solid fa-eye"></i> Show Status &amp; Pick'
                    : '<i class="fa-solid fa-eye-slash"></i> Hide Status &amp; Pick';
            }
        }

        const savedDetailsHidden = localStorage.getItem('ifuelmo_nav_details_hidden') === '1';
        applyDetailsVisibility(savedDetailsHidden);

        detailsToggleBtn?.addEventListener('click', () => {
            const nextHidden = !(page?.classList.contains('hud-details-hidden'));
            try { localStorage.setItem('ifuelmo_nav_details_hidden', nextHidden ? '1' : '0'); } catch (e) {}
            applyDetailsVisibility(nextHidden);
        });

        toggle?.addEventListener('click', () => {
            if (!sheet) return;
            const expanded = sheet.classList.toggle('expanded');
            page?.classList.toggle('sheet-expanded', expanded);
            if (chevron) chevron.className = expanded ? 'fa-solid fa-chevron-down' : 'fa-solid fa-chevron-up';
        });

        document.querySelectorAll('#navSheetFilters .ifuelmo-filter-chip').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('#navSheetFilters .ifuelmo-filter-chip').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                sortMode = btn.dataset.sort || 'recommended';
                recalculateAndRenderStations();
            });
        });

        document.getElementById('navFollowBtn')?.addEventListener('click', () => {
            followMode = !followMode;
            updateFollowBtn();
            if (followMode && currentPos && navMap) {
                navMap.flyTo([currentPos.lat, currentPos.lng], 17, { duration: 0.45 });
            }
        });

        document.getElementById('navScanNowBtn')?.addEventListener('click', () => {
            pollLiveFuelAndDevice();
            fetchStationsLive(true);
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(onNavGpsPosition, () => {}, {
                    enableHighAccuracy: true, maximumAge: 0, timeout: 8000
                });
            }
        });

        document.getElementById('navCompassBtn')?.addEventListener('click', async () => {
            await requestCompassPermissionIfNeeded();
            compassMode = !compassMode;
            if (compassMode) {
                followMode = true;
                updateFollowBtn();
                if (currentPos && navMap) {
                    navMap.panTo([currentPos.lat, currentPos.lng], { animate: true, duration: 0.4 });
                }
                scheduleCompassApply();
                if (typeof window.showCustomToast === 'function') {
                    window.showCustomToast('Heading-Up Compass Rotation ON');
                }
            } else {
                setMapBearingProgrammatic(0);
                if (typeof window.showCustomToast === 'function') {
                    window.showCustomToast('North-Up (twist 2 fingers to rotate 360°)');
                }
            }
            updateCompassBtn();
        });
    }

    function initNav() {
        const container = document.getElementById('ifuelmoNavMap');
        if (!container) return;

        if (!isInitialized) {
            navMap = L.map('ifuelmoNavMap', {
                center: [DEFAULT_LAT, DEFAULT_LNG],
                zoom: 17,
                rotate: true,
                bearing: 0,
                touchRotate: true,
                shiftKeyRotate: true,
                rotateControl: false,
                zoomControl: false,
                tap: false
            });

            lightTileLayer = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap'
            }).addTo(navMap);

            stationsLayer = L.layerGroup().addTo(navMap);
            guidedTargetLayer = L.layerGroup().addTo(navMap);
            routeLayer = L.layerGroup().addTo(navMap);

            navMap.on('dragstart', () => {
                if (followMode) {
                    followMode = false;
                    updateFollowBtn();
                }
            });

            // When user manually twists the map 360° with two fingers / Shift+wheel, pause auto-compass so manual rotation sticks
            navMap.on('rotatestart', () => {
                if (!isProgrammaticRotate && compassMode) {
                    compassMode = false;
                    updateCompassBtn();
                }
            });

            navMap.on('rotate', () => {
                syncVisualRotationOverlays();
            });

            setupUIControls();
            updateCompassBtn();
            isInitialized = true;
        }

        requestCompassPermissionIfNeeded();

        if (window.getIFuelMoTrackingState) {
            telemetryState = window.getIFuelMoTrackingState();
            if (telemetryState.lastLatLng) {
                currentPos = {
                    lat: telemetryState.lastLatLng.lat,
                    lng: telemetryState.lastLatLng.lng,
                    acc: telemetryState.lastLatLng.acc || 20,
                    speedKmh: telemetryState.lastSpeedKmh || 0,
                    heading: telemetryState.lastLatLng.heading,
                    ts: telemetryState.lastLatLng.ts
                };
                renderMotoPosition(currentPos.lat, currentPos.lng, currentPos.acc, currentPos.speedKmh, currentPos.heading);
                if (followMode) navMap.setView([currentPos.lat, currentPos.lng], 17);
            }
            if (telemetryState.lastFuelPct != null) fuelPct = telemetryState.lastFuelPct;
        }

        renderFuelAndTelemetryHud();
        startActiveLoops();
        setTimeout(() => { if (navMap) navMap.invalidateSize(); }, 250);
    }

    window.addEventListener('ifuelmo:telemetry', (e) => {
        telemetryState = e.detail;
        if (!isNavActive()) return;
        if (telemetryState && telemetryState.lastFuelPct != null && fuelPct === null) {
            fuelPct = telemetryState.lastFuelPct;
        }
        if (telemetryState && telemetryState.lastLatLng && (!currentPos || telemetryState.lastLatLng.ts > currentPos.ts)) {
            currentPos = {
                lat: telemetryState.lastLatLng.lat,
                lng: telemetryState.lastLatLng.lng,
                acc: telemetryState.lastLatLng.acc || 20,
                speedKmh: telemetryState.lastSpeedKmh || 0,
                heading: telemetryState.lastLatLng.heading,
                ts: telemetryState.lastLatLng.ts
            };
            renderMotoPosition(currentPos.lat, currentPos.lng, currentPos.acc, currentPos.speedKmh, currentPos.heading);
            recalculateAndRenderStations();
        }
        renderFuelAndTelemetryHud();
    });

    window.addEventListener('ifuelmo:pagechange', (e) => {
        const targetId = e.detail && e.detail.targetId;
        if (targetId !== 'ifuelmoNavPage') {
            stopActiveLoops();
        }
    });

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && isNavActive()) {
            pollLiveFuelAndDevice();
            fetchStationsLive(false);
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(onNavGpsPosition, () => {}, {
                    enableHighAccuracy: true, maximumAge: 0, timeout: 8000
                });
            }
        }
    });

    window.initIFuelMoNavOnDemand = initNav;
})();
