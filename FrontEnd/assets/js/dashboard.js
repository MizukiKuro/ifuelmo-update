(function () {
    'use strict';

    const badge = document.getElementById('dashLiveBadge');
    const badgeText = document.getElementById('dashLiveText');
    const gaugeFill = document.getElementById('gaugeFill');
    const percentBig = document.getElementById('fuelPercentBig');
    const litersBig = document.getElementById('fuelLitersBig');
    const rangeEl = document.getElementById('dashRange');
    const refuelTimeEl = document.getElementById('dashRefuelTime');
    const tankCapEl = document.getElementById('dashTankCapacity');
    const lastSyncEl = document.getElementById('dashLastSync');
    const syncIconEl = document.getElementById('dashSyncIcon');
    const countdownEl = document.getElementById('dashRefreshCountdown');
    const lowFuelBanner = document.getElementById('lowFuelBanner');
    const mlNoticeEl = document.getElementById('dashMlNotice');
    const mlNoticeTextEl = document.getElementById('dashMlNoticeText');
    const hideMlNoticeBtn = document.getElementById('hideDashMlNoticeBtn');
    const ML_NOTICE_HIDE_KEY = 'ifuelmo_hide_ml_notice';

    if (hideMlNoticeBtn) {
        hideMlNoticeBtn.addEventListener('click', () => {
            try { localStorage.setItem(ML_NOTICE_HIDE_KEY, '1'); } catch (e) {}
            if (mlNoticeEl) mlNoticeEl.classList.add('hidden');
        });
    }

    const offlineModal = document.getElementById('offlineModal');
    const closeModalBtn = document.getElementById('closeModalBtn');
    const onlineModal = document.getElementById('onlineModal');
    const closeOnlineModalBtn = document.getElementById('closeOnlineModalBtn');

    const DEFAULT_KM_PER_L = 40.0;
    const SMART_RESERVE_MINUTES = 20;   // dynamic riding reserve to safely locate & reach a station
    const MAX_ARC_LENGTH = 125;
    const POLL_RATE_MS = 15000;         // poll live data every 15s
    const OFFLINE_THRESHOLD_MS = 25000; // older than 25s → offline

    let isPaired = false;
    let wasOffline = false;
    let forceOfflineMode = false;
    let isFetching = false;
    let mlRate = null;
    let avgSpeedKmh = 28.0;
    let activeTankLiters = window.IFUELMO_TANK_LITERS || 4.2;
    let alertThresholdPct = Number.isFinite(Number(window.IFUELMO_ALERT_THRESHOLD))
        ? Math.max(0, Math.min(100, Number(window.IFUELMO_ALERT_THRESHOLD)))
        : 25;
    let alertMode = ['hybrid', 'auto', 'manual'].includes(window.IFUELMO_ALERT_MODE)
        ? window.IFUELMO_ALERT_MODE
        : 'hybrid';
    let lastValidData = { percent: 0, liters: 0, capacity: activeTankLiters };
    let nextPollAt = Date.now() + POLL_RATE_MS;

    function updateCountdownUI() {
        if (syncIconEl) {
            syncIconEl.classList.toggle('fa-spin', isFetching);
        }
        if (!countdownEl) return;
        if (isFetching) {
            countdownEl.textContent = '(Refreshing…)';
            return;
        }
        const secsLeft = Math.max(0, Math.ceil((nextPollAt - Date.now()) / 1000));
        countdownEl.textContent = `(${secsLeft}s)`;
    }

    if (closeModalBtn) closeModalBtn.addEventListener('click', () => { offlineModal.classList.add('hidden'); forceOfflineMode = true; });
    if (closeOnlineModalBtn) closeOnlineModalBtn.addEventListener('click', () => { onlineModal.classList.add('hidden'); });

    function showOfflineModal() { if (!wasOffline && offlineModal) { wasOffline = true; offlineModal.classList.remove('hidden'); } }
    function showOnlineModal() { if (onlineModal) { onlineModal.classList.remove('hidden'); setTimeout(() => onlineModal.classList.add('hidden'), 4000); } }
    function hideOfflineModal() { if (offlineModal) offlineModal.classList.add('hidden'); forceOfflineMode = false; }

    function formatDurationCompact(mins) {
        const m = Math.max(0, Math.round(mins));
        if (m >= 60) {
            const h = Math.floor(m / 60);
            const rem = m % 60;
            return rem > 0 ? `${h}h ${rem}m` : `${h}h`;
        }
        return `${m}m`;
    }

    function updateUI(percent, liters, tankCapacity, isOnline) {
        if (badge) badge.className = 'live-badge ' + (isOnline ? 'online' : 'offline');
        if (badgeText) badgeText.textContent = isOnline ? 'Live' : 'Offline';

        const effectiveTank = (tankCapacity && Number(tankCapacity) > 0) ? Number(tankCapacity) : activeTankLiters;
        const numericLiters = (liters != null && !isNaN(Number(liters)))
            ? Math.max(0, Number(liters))
            : ((percent != null && !isNaN(Number(percent))) ? Math.max(0, (Number(percent) / 100) * effectiveTank) : 0);
        const displayLiters = numericLiters.toFixed(1);
        const displayPercent = (percent != null) ? Math.round(percent) : 0;

        // Calculate estimated range & dynamic consumption-aware smart refuel reserve
        const effectiveRate = (mlRate && mlRate > 0) ? mlRate : (1 / DEFAULT_KM_PER_L);
        const estRangeKm = numericLiters / effectiveRate;
        const fullRangeKm = effectiveTank / effectiveRate;
        const smartReserveKm = Math.min(
            fullRangeKm * 0.25,
            Math.max(4.0, (Math.max(10, avgSpeedKmh) * SMART_RESERVE_MINUTES) / 60)
        );
        const kmUntilReserve = Math.max(0, estRangeKm - smartReserveKm);
        const minsUntilRefuel = (kmUntilReserve / Math.max(10, avgSpeedKmh)) * 60;
        const totalMinsLeft = (estRangeKm / Math.max(10, avgSpeedKmh)) * 60;

        // Evaluate both Automatic Smart Reserve and Manual Threshold (%)
        const autoLow = isOnline && displayPercent > 0 && estRangeKm <= smartReserveKm;
        const manualLow = isOnline && displayPercent > 0 && alertThresholdPct > 0 && displayPercent <= alertThresholdPct;
        let isLowFuel = false;
        if (alertMode === 'auto') {
            isLowFuel = autoLow;
        } else if (alertMode === 'manual') {
            isLowFuel = manualLow;
        } else {
            isLowFuel = autoLow || manualLow;
        }

        const triggeredByManualOnly = manualLow && (!autoLow || alertMode === 'manual');
        const autoNear = estRangeKm <= smartReserveKm * 2;
        const manualNear = alertThresholdPct > 0 && displayPercent <= Math.min(100, alertThresholdPct + 10);
        const isNearLow = isOnline && displayPercent > 0 && (
            alertMode === 'auto' ? autoNear :
            (alertMode === 'manual' ? manualNear : (autoNear || manualNear))
        );

        if (percentBig) percentBig.innerHTML = displayPercent + '<span>%</span>';
        if (litersBig) litersBig.textContent = displayLiters;
        if (rangeEl) rangeEl.textContent = Math.max(0, Math.round(estRangeKm));
        if (refuelTimeEl) {
            if (displayPercent <= 0) refuelTimeEl.textContent = '—';
            else if (isLowFuel) refuelTimeEl.textContent = 'Now!';
            else refuelTimeEl.textContent = '~' + formatDurationCompact(minsUntilRefuel);
        }
        if (tankCapEl && tankCapacity) { tankCapEl.textContent = Number(tankCapacity).toFixed(1); activeTankLiters = Number(tankCapacity); }

        if (lowFuelBanner) {
            lowFuelBanner.classList.toggle('hidden', !isLowFuel);
            const bannerTextEl = document.getElementById('lowFuelBannerText');
            if (bannerTextEl && isLowFuel) {
                bannerTextEl.textContent = triggeredByManualOnly
                    ? `Low fuel (${displayPercent}% ≤ ${Math.round(alertThresholdPct)}% threshold) — ~${Math.max(0, Math.round(estRangeKm))} km (~${formatDurationCompact(totalMinsLeft)} riding) left!`
                    : `Low fuel — ~${Math.max(0, Math.round(estRangeKm))} km (~${formatDurationCompact(totalMinsLeft)} riding) left!`;
            }
        }

        if (gaugeFill) {
            const offset = MAX_ARC_LENGTH - ((displayPercent / 100) * MAX_ARC_LENGTH);
            gaugeFill.style.strokeDashoffset = offset;
            if (isLowFuel) gaugeFill.style.stroke = '#ef4444';
            else if (isNearLow) gaugeFill.style.stroke = '#eab308';
            else gaugeFill.style.stroke = '#22c55e';
        }

        // --- HYBRID (AUTOMATIC SMART + MANUAL THRESHOLD) LOW FUEL MODAL LOGIC ---
        const lowFuelModal = document.getElementById('lowFuelModal');

        if (isLowFuel) {
            // Check if we are currently in a Snooze period
            const snoozeUntil = localStorage.getItem('lowFuelSnoozeUntil');
            const now = Date.now();

            if (snoozeUntil && now < parseInt(snoozeUntil)) {
                // We are in snooze mode, do not show popup
            } else {
                // Clear the snooze if the time is up
                localStorage.removeItem('lowFuelSnoozeUntil');
                localStorage.removeItem('lastLowFuelAlert');

                // Check if 5 seconds have passed since the last popup (Spam logic)
                const lastAlert = localStorage.getItem('lastLowFuelAlert');
                if (!lastAlert || (now - parseInt(lastAlert)) > 5000) {

                    // Update modal text dynamically from range & riding time
                    const lowRangeEl = document.getElementById('lowFuelRangeText');
                    const lowTimeEl = document.getElementById('lowFuelTimeText');
                    const curFuelEl = document.getElementById('currentFuelText');
                    if (lowRangeEl) lowRangeEl.textContent = `~${Math.max(0, Math.round(estRangeKm))} km`;
                    if (lowTimeEl) lowTimeEl.textContent = `~${formatDurationCompact(totalMinsLeft)}`;
                    if (curFuelEl) curFuelEl.textContent = displayPercent;

                    // Show the modal
                    if (lowFuelModal && lowFuelModal.classList.contains('hidden')) {
                        lowFuelModal.classList.remove('hidden');
                        // Record the time we showed it
                        localStorage.setItem('lastLowFuelAlert', now.toString());
                    }
                }
            }
        } else {
            // Fuel is safe (outside active alert trigger or 0%)
            if (lowFuelModal) lowFuelModal.classList.add('hidden');
            // Clear all alarms if fuel is back in safe range
            if (displayPercent > 0) {
                localStorage.removeItem('lowFuelSnoozeUntil');
                localStorage.removeItem('lastLowFuelAlert');
            }
        }
    }

    window.updateFuelAlertConfig = function (pct, mode) {
        if (pct !== null && pct !== undefined && isFinite(Number(pct))) {
            alertThresholdPct = Math.max(0, Math.min(100, Number(pct)));
        }
        if (['hybrid', 'auto', 'manual'].includes(mode)) {
            alertMode = mode;
        }
        if (lastValidData) {
            updateUI(lastValidData.percent, lastValidData.liters, lastValidData.capacity, badge ? badge.classList.contains('online') : true);
        }
    };

    // --- SNOOZE FUNCTION ---
    window.snoozeLowFuel = function () {
        const snoozeMs = 5 * 60 * 1000; // 5 minutes in milliseconds
        const snoozeUntil = Date.now() + snoozeMs;

        localStorage.setItem('lowFuelSnoozeUntil', snoozeUntil.toString());
        document.getElementById('lowFuelModal').classList.add('hidden');

        // Show a toast
        if (window.showCustomToast) {
            window.showCustomToast('Low fuel alert snoozed for 5 minutes.', 'error');
        }
    };

    // --- STATION FINDER FUNCTIONS ---
    window.findNearestStation = async function () {
        document.getElementById('lowFuelModal').classList.add('hidden');
        sessionStorage.setItem('lowFuelDismissed', 'true');

        // Switch to Map tab
        document.querySelector('.menu-item[data-target="mapPage"]').click();

        // Trigger the map's locate and scan logic
        setTimeout(() => {
            document.getElementById('scanNearestBtn').click();
            // Ensure it sorts by nearest
            document.getElementById('userSortOrder').value = 'nearest';
            document.getElementById('userSortOrder').dispatchEvent(new Event('change'));
        }, 500);
    };

    window.findCheapestStation = async function () {
        document.getElementById('lowFuelModal').classList.add('hidden');
        sessionStorage.setItem('lowFuelDismissed', 'true');

        // Switch to Map tab
        document.querySelector('.menu-item[data-target="mapPage"]').click();

        // Trigger the map's locate and scan logic
        setTimeout(() => {
            document.getElementById('scanNearestBtn').click();
            // Ensure it sorts by cheapest price
            document.getElementById('userSortOrder').value = 'price';
            document.getElementById('userSortOrder').dispatchEvent(new Event('change'));
        }, 500);
    };

    async function refreshMLRate() {
        if (document.hidden) return;
        try {
            const res = await fetch('ml_latest.php', { cache: 'no-store' });
            if (!res.ok) return;
            const data = await res.json();
            if (data && data.available !== false && Number(data.predicted_consumption_rate) > 0) {
                mlRate = Number(data.predicted_consumption_rate);
                if (Number(data.avg_speed_kmh) > 0) avgSpeedKmh = Number(data.avg_speed_kmh);
                if (mlNoticeEl) {
                    try { localStorage.removeItem(ML_NOTICE_HIDE_KEY); } catch (e) {}
                    mlNoticeEl.classList.add('hidden');
                }
                if (lastValidData.liters) updateUI(lastValidData.percent, lastValidData.liters, lastValidData.capacity, badge ? badge.classList.contains('online') : true);
            } else if (mlNoticeEl) {
                const isHiddenByUser = localStorage.getItem(ML_NOTICE_HIDE_KEY) === '1';
                if (mlNoticeTextEl) mlNoticeTextEl.textContent = 'No ML prediction yet — range uses default fallback until enough riding data is recorded.';
                mlNoticeEl.classList.toggle('hidden', isHiddenByUser);
            }
        } catch (e) { /* silent */ }
    }

    async function fetchLiveData() {
        if (document.hidden || isFetching) return;
        isFetching = true;
        updateCountdownUI();
        try {
            const res = await fetch('api/device/latest.php', { cache: 'no-store' });
            if (res.status === 401) {
                isFetching = false;
                if (document.body.classList.contains('logged-in')) {
                    window.location.reload();
                }
                return;
            }
            const data = await res.json();

            if (data.success && data.paired) {
                isPaired = true;
                if (data.device) {
                    if (data.device.alertThresholdPct != null && isFinite(Number(data.device.alertThresholdPct))) {
                        alertThresholdPct = Math.max(0, Math.min(100, Number(data.device.alertThresholdPct)));
                    }
                    if (['hybrid', 'auto', 'manual'].includes(data.device.alertMode)) {
                        alertMode = data.device.alertMode;
                    }
                }

                if (data.reading && data.reading.created_at) {
                    const tsTime = new Date(data.reading.created_at).getTime();
                    const now = new Date().getTime();
                    const diffSeconds = (now - tsTime) / 1000;

                    // OUT OF RANGE SENSOR CHECK
                    let rawPct = Number(data.reading.fuelPercent);
                    if (rawPct < 0 || rawPct > 100) {
                        console.warn("Sensor out of range:", rawPct);
                        // Retain last valid data, don't update UI
                        if (lastSyncEl) lastSyncEl.textContent = 'Sensor Error';
                        throw new Error('Stale or Invalid');
                    }

                    if (diffSeconds > (OFFLINE_THRESHOLD_MS / 1000)) {
                        // Data is old but valid. Update UI with warning.
                        lastValidData = { percent: rawPct, liters: data.reading.fuelLiters, capacity: data.device.tankLiters };
                        updateUI(lastValidData.percent, lastValidData.liters, lastValidData.capacity, false);
                        if (lastSyncEl) {
                            lastSyncEl.textContent = 'Data may be outdated';
                            lastSyncEl.style.color = '#ef4444';
                        }
                        throw new Error('Stale');
                    }

                    // FRESH DATA
                    lastValidData = { percent: rawPct, liters: data.reading.fuelLiters, capacity: data.device.tankLiters };

                    if (wasOffline) { wasOffline = false; hideOfflineModal(); showOnlineModal(); }
                    if (!forceOfflineMode) updateUI(lastValidData.percent, lastValidData.liters, lastValidData.capacity, true);

                    // SYNC TIME LOGIC
                    if (lastSyncEl) {
                        lastSyncEl.style.color = '#8b92a5'; // Reset color
                        const mins = Math.floor(diffSeconds / 60);
                        if (mins < 1) lastSyncEl.textContent = 'Just now';
                        else if (mins === 1) lastSyncEl.textContent = '1 minute ago';
                        else if (mins < 60) lastSyncEl.textContent = `${mins} minutes ago`;
                        else {
                            const hrs = Math.floor(mins / 60);
                            lastSyncEl.textContent = `${hrs} hours ago`;
                            if (hrs >= 24) {
                                lastSyncEl.textContent = 'Over 24 hours ago';
                                lastSyncEl.style.color = '#ef4444'; // Warning color
                            }
                        }
                    }
                } else {
                    throw new Error('No reading');
                }
            } else {
                isPaired = false;
                throw new Error('Not paired');
            }
        } catch (e) {
            if (isPaired && !forceOfflineMode && e.message !== 'Stale or Invalid') {
                if (badge) badge.className = 'live-badge offline';
                if (badgeText) badgeText.textContent = 'Offline';
                // Don't update the UI values, keep last valid
                if (lastSyncEl && e.message !== 'Stale') {
                    lastSyncEl.textContent = 'Connection Lost';
                    lastSyncEl.style.color = '#ef4444';
                }
                showOfflineModal();
            }
        }
        isFetching = false;
        nextPollAt = Date.now() + POLL_RATE_MS;
        updateCountdownUI();
    }

    if (syncIconEl) {
        syncIconEl.addEventListener('click', () => {
            if (!isFetching) fetchLiveData();
        });
    }

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && Date.now() >= nextPollAt) {
            fetchLiveData();
        }
    });

    refreshMLRate();
    fetchLiveData();
    setInterval(() => {
        if (document.hidden) return;
        if (!isFetching && Date.now() >= nextPollAt) {
            fetchLiveData();
        } else {
            updateCountdownUI();
        }
    }, 1000);
    setInterval(refreshMLRate, 60000);
})();