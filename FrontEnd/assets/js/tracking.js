// ============================================================
// File: assets/js/tracking.js — V4 (Motorcycle Travel Filter + GPS Watchdog)
// Runs on all pages while logged in & ESP32 is online.
// Starts recording ONLY when real motorcycle travel (>= 9 km/h)
// is detected — walking & stationary GPS drift are ignored.
// ============================================================
(function () {
    'use strict';

    const MAX_GPS_ACCURACY_M     = 200;    // Allow typical mobile outdoor GPS while rejecting coarse cell jumps
    const TRAVEL_START_DIST_M    = 35;     // Confirm motorcycle trip after >= 35m
    const TRAVEL_MIN_SPEED_KMH   = 9.0;    // Walking is ~3-6 km/h; motorcycle >= 9 km/h
    const RIDING_SEGMENT_DIST_M  = 40;     // Record subsequent points every >= 40m
    const RIDING_MIN_SPEED_KMH   = 8.0;    // Minimum speed for mid-ride segments
    const ARRIVAL_FLUSH_DIST_M   = 35;     // Capture final stop when returning from Maps
    const CANDIDATE_SLIDE_MS     = 90000;  // Slide unconfirmed start anchor if walking/idle
    const TRIP_IDLE_RESET_MS     = 180000; // 3 min parked/walking ends active ride state
    const IOT_ONLINE_MAX_AGE_MS  = 75000;  // Tolerate brief ThingSpeak jitter mid-ride
    const IOT_POLL_MS            = 20000;
    const GPS_WATCHDOG_MS        = 6000;   // Actively poll GPS if watchPosition stalls

    let candidateAnchor = null; // Unconfirmed departure point { lat, lng, ts }
    let prevRawFix      = null; // Previous valid GPS fix for instantaneous speed
    let lastSent        = null; // Last point committed to track.php { lat, lng, ts }
    let lastRidingTs    = 0;    // Last timestamp when motorcycle speed was confirmed
    let lastGpsFixTs    = 0;
    let lastAccuracyM   = null;
    let lastMovedM      = 0;
    let lastSpeedKmh    = 0;
    let tripActive      = false;
    let sendQueue       = Promise.resolve();

    let lastFuelPct     = null;
    let iotOnline       = false;
    let gpsErrorMsg     = '';
    let serverSkipMsg   = '';
    let segmentsSaved   = 0;
    let lastLatLng      = null;
    let deviceDbId      = null;
    let deviceLoaded    = false;
    let watchId         = null;
    let pollTimer       = null;
    let gpsWatchdogTimer = null;

    function buildTelemetryState() {
        return {
            iotOnline,
            tripActive,
            recordingReady: Boolean(iotOnline && candidateAnchor),
            segmentsSaved,
            lastSpeedKmh,
            lastAccuracyM,
            lastMovedM,
            lastFuelPct,
            gpsErrorMsg,
            serverSkipMsg,
            lastGpsFixTs,
            lastLatLng,
            statusMode: gpsErrorMsg ? 'gps_error' : (!iotOnline ? 'offline' : (tripActive && lastSent ? 'recording' : (candidateAnchor ? 'ready' : 'acquiring')))
        };
    }

    function emitTelemetry() {
        try {
            window.dispatchEvent(new CustomEvent('ifuelmo:telemetry', { detail: buildTelemetryState() }));
        } catch (e) { /* ignore */ }
    }

    window.getIFuelMoTrackingState = buildTelemetryState;

    function updateRecorderStatus(customText) {
        const el = document.getElementById('tripRecorderStatus');
        const dashBox = document.getElementById('dashTripStatus');
        const dashTxt = document.getElementById('dashTripStatusText');

        const accLabel = lastAccuracyM != null ? `±${Math.round(lastAccuracyM)}m` : '—';
        const metricsLabel = `${accLabel} · ${Math.round(lastMovedM)}m · ${lastSpeedKmh.toFixed(1)} km/h`;

        let text = '';
        let color = '#8b92a5';
        let border = 'rgba(139,146,165,0.25)';
        let bg = 'rgba(139,146,165,0.1)';

        if (customText) {
            text = customText;
        } else if (gpsErrorMsg) {
            color = '#ef4444'; border = 'rgba(239,68,68,0.4)'; bg = 'rgba(239,68,68,0.1)';
            text = '⚠ GPS blocked/timeout: ' + gpsErrorMsg + ' (Turn ON Phone Location & Precise Permission on HTTPS)';
        } else if (!iotOnline) {
            color = '#eab308'; border = 'rgba(234,179,8,0.4)'; bg = 'rgba(234,179,8,0.1)';
            text = '⏸ Trip Recording: Paused — ESP32 is offline.';
        } else if (tripActive && lastSent) {
            color = '#22c55e'; border = 'rgba(34,197,94,0.45)'; bg = 'rgba(34,197,94,0.12)';
            text = `● Trip Recording: ON (${segmentsSaved} pt(s) · ${metricsLabel})`;
        } else if (candidateAnchor) {
            color = '#3b82f6'; border = 'rgba(59,130,246,0.4)'; bg = 'rgba(59,130,246,0.1)';
            text = `● Trip Recording: Ready (${metricsLabel} · need ≥ ${TRAVEL_START_DIST_M}m & ≥ ${TRAVEL_MIN_SPEED_KMH} km/h)`;
            if (serverSkipMsg) text += ` [${serverSkipMsg}]`;
        } else {
            color = '#3b82f6'; border = 'rgba(59,130,246,0.4)'; bg = 'rgba(59,130,246,0.1)';
            text = '● ESP32 Online — acquiring GPS fix…';
        }

        if (el) {
            el.style.color = color;
            el.textContent = text;
        }
        if (dashBox && dashTxt) {
            dashBox.style.borderColor = border;
            dashBox.style.background = bg;
            dashTxt.style.color = color;
            dashTxt.textContent = text;
        }
        emitTelemetry();
    }

    function distanceM(lat1, lng1, lat2, lng2) {
        const R = 6371000;
        const toRad = d => d * Math.PI / 180;
        const dLat = toRad(lat2 - lat1);
        const dLng = toRad(lng2 - lng1);
        const a = Math.sin(dLat / 2) ** 2
                + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) ** 2;
        return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    function resetTripState() {
        candidateAnchor = null;
        prevRawFix = null;
        lastSent = null;
        lastRidingTs = 0;
        lastMovedM = 0;
        lastSpeedKmh = 0;
        tripActive = false;
    }

    function pollGpsOnce(allowLowAccFallback) {
        if (!navigator.geolocation || document.hidden) return;
        navigator.geolocation.getCurrentPosition(
            (pos) => onPosition(pos, false),
            (err) => {
                if (allowLowAccFallback) {
                    navigator.geolocation.getCurrentPosition(
                        (pos) => onPosition(pos, false),
                        (err2) => {
                            gpsErrorMsg = err2.message || 'Location timeout';
                            updateRecorderStatus();
                        },
                        { enableHighAccuracy: false, maximumAge: 5000, timeout: 10000 }
                    );
                } else {
                    gpsErrorMsg = err.message || 'Location error';
                    updateRecorderStatus();
                }
            },
            { enableHighAccuracy: true, maximumAge: 0, timeout: 10000 }
        );
    }

    async function refreshDeviceAndFuel() {
        try {
            const res = await fetch('device_data.php', { cache: 'no-store' });
            const data = await res.json();
            if (!res.ok || !data._device) {
                iotOnline = false;
                resetTripState();
                return false;
            }
            deviceDbId = data._device.id;
            deviceLoaded = true;
            const pct = parseFloat(data.field1);
            if (Number.isFinite(pct)) lastFuelPct = pct;

            const ageMs = data.created_at ? (Date.now() - new Date(data.created_at).getTime()) : Infinity;
            const wasOnline = iotOnline;
            iotOnline = Number.isFinite(ageMs) && ageMs <= IOT_ONLINE_MAX_AGE_MS;
            if (!iotOnline) {
                resetTripState();
            } else if (!wasOnline && !candidateAnchor && !lastSent) {
                pollGpsOnce(true);
            }
            updateRecorderStatus();
            return iotOnline;
        } catch (e) {
            iotOnline = false;
            updateRecorderStatus();
            console.warn('tracking.js: device_data fetch failed', e);
            return false;
        }
    }

    function enqueueSegment(lat, lng, speedKmh, opts) {
        sendQueue = sendQueue.then(() => sendSegment(lat, lng, speedKmh, opts)).catch(() => {});
        return sendQueue;
    }

    async function sendSegment(lat, lng, speedKmh, opts) {
        opts = opts || {};
        if (!deviceLoaded || !iotOnline) {
            const ok = await refreshDeviceAndFuel();
            if (!ok) return;
        }
        if (lastFuelPct === null || !iotOnline) return;

        const payload = {
            device_id:       String(deviceDbId),
            fuel_percentage: String(lastFuelPct),
            gps_lat:         String(lat),
            gps_lng:         String(lng),
        };
        if (Number.isFinite(speedKmh)) {
            payload.gps_speed_kmh = speedKmh.toFixed(2);
        }
        if (Number.isFinite(opts.clientTsSec)) {
            payload.client_ts = String(Math.floor(opts.clientTsSec));
        }
        if (Number.isFinite(opts.segmentDtSec)) {
            payload.segment_dt_sec = String(Math.max(1, Math.round(opts.segmentDtSec)));
        }
        if (opts.isAnchor) payload.is_anchor = '1';
        if (opts.isArrival) payload.is_arrival = '1';

        const body = new URLSearchParams(payload);
        try {
            const res = await fetch('track.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString(),
                keepalive: true,
            });
            if (res.status === 401) {
                stopTracking();
                updateRecorderStatus('⚠ Session ended — please log in again to record trips.');
                return;
            }
            const data = await res.json();
            if (data && data.reason === 'device_offline') {
                iotOnline = false;
                resetTripState();
                updateRecorderStatus();
            } else if (res.ok && data && data.status === 'ok') {
                serverSkipMsg = '';
                segmentsSaved++;
                updateRecorderStatus();
            } else if (data && data.status === 'skipped') {
                serverSkipMsg = 'skip: ' + (data.reason || 'unknown');
                updateRecorderStatus();
                console.warn('tracking.js: skipped by server ->', data.reason);
            } else if (!res.ok) {
                serverSkipMsg = 'err: ' + (data.error || res.status);
                updateRecorderStatus();
                console.warn('tracking.js: rejected', data);
            }
        } catch (e) {
            console.warn('tracking.js: POST failed', e);
        }
    }

    function computeInstantSpeedKmh(pos, lat, lng, now) {
        const nativeSpeedMs = (pos.coords && typeof pos.coords.speed === 'number' && Number.isFinite(pos.coords.speed) && pos.coords.speed >= 0)
            ? pos.coords.speed
            : null;
        const nativeKmh = nativeSpeedMs !== null ? nativeSpeedMs * 3.6 : null;

        let tickKmh = null;
        if (prevRawFix) {
            const dtSec = (now - prevRawFix.ts) / 1000;
            const dM = distanceM(prevRawFix.lat, prevRawFix.lng, lat, lng);
            if (dtSec >= 2 && dM >= 8) {
                tickKmh = (dM / dtSec) * 3.6;
            }
        }

        if (nativeKmh !== null && tickKmh !== null) {
            return Math.max(nativeKmh, tickKmh);
        }
        return nativeKmh !== null ? nativeKmh : (tickKmh !== null ? tickKmh : 0);
    }

    function onPosition(pos, isVisibilityReturn) {
        gpsErrorMsg = '';
        lastGpsFixTs = Date.now();
        const acc = (pos.coords && typeof pos.coords.accuracy === 'number') ? pos.coords.accuracy : 999;
        lastAccuracyM = acc;
        if (pos.coords && Number.isFinite(pos.coords.latitude) && Number.isFinite(pos.coords.longitude)) {
            lastLatLng = {
                lat: pos.coords.latitude,
                lng: pos.coords.longitude,
                acc,
                heading: (typeof pos.coords.heading === 'number' && !isNaN(pos.coords.heading)) ? pos.coords.heading : null,
                ts: lastGpsFixTs
            };
        }

        if (!iotOnline) { updateRecorderStatus(); return; }
        if (acc > MAX_GPS_ACCURACY_M) {
            gpsErrorMsg = `Weak GPS ±${Math.round(acc)}m (enable Precise Location / move outdoors)`;
            updateRecorderStatus();
            return;
        }

        const lat = pos.coords.latitude;
        const lng = pos.coords.longitude;
        const now = Date.now();
        const instantSpeedKmh = computeInstantSpeedKmh(pos, lat, lng, now);
        lastSpeedKmh = instantSpeedKmh;

        if (instantSpeedKmh >= TRAVEL_MIN_SPEED_KMH) {
            lastRidingTs = now;
        }

        const rawMoved = prevRawFix ? distanceM(prevRawFix.lat, prevRawFix.lng, lat, lng) : 0;
        if (!prevRawFix || (now - prevRawFix.ts) >= 5000 || rawMoved >= 25) {
            prevRawFix = { lat, lng, ts: now };
        }

        const movedFromLast = lastSent ? distanceM(lastSent.lat, lastSent.lng, lat, lng) : 0;
        const lastSec = lastSent ? Math.max(1, (now - lastSent.ts) / 1000) : Infinity;
        const lastSpeedKmhVal = lastSent ? (movedFromLast / lastSec) * 3.6 : 0;
        if (tripActive && lastSent) {
            lastMovedM = movedFromLast;
            lastSpeedKmh = Math.max(instantSpeedKmh, lastSpeedKmhVal);
        }

        if (isVisibilityReturn && tripActive && lastSent && lastSec <= 1800 && movedFromLast >= ARRIVAL_FLUSH_DIST_M
            && (movedFromLast >= 100 || lastSpeedKmhVal >= 6.5 || instantSpeedKmh >= RIDING_MIN_SPEED_KMH)) {
            const speedToSend = Math.max(instantSpeedKmh, lastSpeedKmhVal, RIDING_MIN_SPEED_KMH);
            lastSent = { lat, lng, ts: now };
            lastRidingTs = now;
            updateRecorderStatus();
            enqueueSegment(lat, lng, speedToSend, { isArrival: true, clientTsSec: now / 1000, segmentDtSec: lastSec });
            return;
        }

        if (tripActive && lastRidingTs > 0 && (now - lastRidingTs) > TRIP_IDLE_RESET_MS && instantSpeedKmh < RIDING_MIN_SPEED_KMH) {
            tripActive = false;
            lastSent = null;
            candidateAnchor = { lat, lng, ts: now };
            lastMovedM = 0;
            updateRecorderStatus();
            return;
        }

        if (!tripActive) {
            if (!candidateAnchor) {
                candidateAnchor = { lat, lng, ts: now };
                lastMovedM = 0;
                updateRecorderStatus();
                return;
            }

            const movedFromAnchor = distanceM(candidateAnchor.lat, candidateAnchor.lng, lat, lng);
            const anchorSec = Math.max(1, (now - candidateAnchor.ts) / 1000);
            const anchorSpeedKmh = (movedFromAnchor / anchorSec) * 3.6;
            const effectiveSpeedKmh = Math.max(instantSpeedKmh, anchorSpeedKmh);
            lastMovedM = movedFromAnchor;
            lastSpeedKmh = effectiveSpeedKmh;

            const returnTripOk = Boolean(isVisibilityReturn && anchorSec <= 1800 && movedFromAnchor >= 100 && anchorSpeedKmh >= 6.5);

            if ((movedFromAnchor >= TRAVEL_START_DIST_M && effectiveSpeedKmh >= TRAVEL_MIN_SPEED_KMH) || returnTripOk) {
                const startPt = candidateAnchor;
                tripActive = true;
                lastRidingTs = now;
                lastSent = { lat, lng, ts: now };
                candidateAnchor = null;
                updateRecorderStatus();
                enqueueSegment(startPt.lat, startPt.lng, Math.max(effectiveSpeedKmh, TRAVEL_MIN_SPEED_KMH), {
                    isAnchor: true,
                    clientTsSec: startPt.ts / 1000
                });
                enqueueSegment(lat, lng, Math.max(effectiveSpeedKmh, TRAVEL_MIN_SPEED_KMH), {
                    isArrival: Boolean(isVisibilityReturn),
                    clientTsSec: now / 1000,
                    segmentDtSec: anchorSec
                });
                return;
            }

            if (!isVisibilityReturn && (now - candidateAnchor.ts) >= CANDIDATE_SLIDE_MS && anchorSpeedKmh < TRAVEL_MIN_SPEED_KMH) {
                candidateAnchor = { lat, lng, ts: now };
                lastMovedM = 0;
            }
            updateRecorderStatus();
            return;
        }

        const recentRiding = (now - lastRidingTs) <= TRIP_IDLE_RESET_MS;
        const movingFastEnough = instantSpeedKmh >= RIDING_MIN_SPEED_KMH;

        if (lastSent && movedFromLast >= RIDING_SEGMENT_DIST_M && (movingFastEnough || recentRiding)) {
            const speedToSend = movingFastEnough ? instantSpeedKmh : RIDING_MIN_SPEED_KMH;
            lastSent = { lat, lng, ts: now };
            updateRecorderStatus();
            enqueueSegment(lat, lng, speedToSend, {
                isArrival: Boolean(isVisibilityReturn),
                clientTsSec: now / 1000,
                segmentDtSec: lastSec
            });
            return;
        }

        if (isVisibilityReturn && recentRiding && movedFromLast >= ARRIVAL_FLUSH_DIST_M) {
            lastSent = { lat, lng, ts: now };
            updateRecorderStatus();
            enqueueSegment(lat, lng, Math.max(instantSpeedKmh, RIDING_MIN_SPEED_KMH), {
                isArrival: true,
                clientTsSec: now / 1000,
                segmentDtSec: lastSec
            });
            return;
        }

        updateRecorderStatus();
    }

    function startTracking() {
        if (watchId !== null) return;
        if (!navigator.geolocation) {
            gpsErrorMsg = 'Geolocation unsupported';
            updateRecorderStatus();
            return;
        }
        if (window.location.protocol !== 'https:' && window.location.hostname !== 'localhost' && window.location.hostname !== '127.0.0.1') {
            gpsErrorMsg = 'Site must be opened over HTTPS';
            updateRecorderStatus();
        }
        refreshDeviceAndFuel();
        if (!pollTimer) pollTimer = setInterval(refreshDeviceAndFuel, IOT_POLL_MS);

        watchId = navigator.geolocation.watchPosition(
            (pos) => onPosition(pos, false),
            (err) => {
                gpsErrorMsg = err.message || 'Location denied';
                updateRecorderStatus();
                pollGpsOnce(true);
                console.warn('tracking.js: geo error', err);
            },
            { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 }
        );

        if (!gpsWatchdogTimer) {
            gpsWatchdogTimer = setInterval(() => {
                if (document.hidden || !iotOnline) return;
                if ((Date.now() - lastGpsFixTs) >= GPS_WATCHDOG_MS) {
                    pollGpsOnce(true);
                }
            }, GPS_WATCHDOG_MS);
        }
    }

    function flushCurrentPositionOnReturn() {
        if (document.hidden || watchId === null || !navigator.geolocation) return;
        refreshDeviceAndFuel().then((ok) => {
            if (!ok) return;
            navigator.geolocation.getCurrentPosition(
                (pos) => onPosition(pos, true),
                () => {
                    navigator.geolocation.getCurrentPosition(
                        (pos) => onPosition(pos, true),
                        () => {},
                        { enableHighAccuracy: false, maximumAge: 5000, timeout: 10000 }
                    );
                },
                { enableHighAccuracy: true, maximumAge: 0, timeout: 10000 }
            );
        });
    }
    document.addEventListener('visibilitychange', flushCurrentPositionOnReturn);
    window.addEventListener('focus', flushCurrentPositionOnReturn);

    function stopTracking() {
        if (watchId !== null) { navigator.geolocation.clearWatch(watchId); watchId = null; }
        if (pollTimer !== null) { clearInterval(pollTimer); pollTimer = null; }
        if (gpsWatchdogTimer !== null) { clearInterval(gpsWatchdogTimer); gpsWatchdogTimer = null; }
    }

    function initBackgroundTracking() {
        const mainApp = document.getElementById('mainApp');
        const checkAndRun = () => {
            const loggedIn = document.body.classList.contains('logged-in')
                || (mainApp && mainApp.classList.contains('active'));
            if (loggedIn) startTracking();
            else stopTracking();
        };
        if (mainApp) {
            const mo = new MutationObserver(checkAndRun);
            mo.observe(mainApp, { attributes: true, attributeFilter: ['class'] });
        }
        checkAndRun();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initBackgroundTracking);
    } else {
        initBackgroundTracking();
    }
})();
