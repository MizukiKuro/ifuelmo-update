// ============================================================
// File: assets/js/arrival.js — V4 (ported from V2)
// Fires a modal + browser notification when the user arrives
// within ARRIVAL_RADIUS_M of a tracked station.
// ============================================================
(function () {
    'use strict';

    let watchId    = null;
    let targetLat  = null;
    let targetLng  = null;
    let targetName = '';
    let notified   = false;

    const ARRIVAL_RADIUS_M = 50;

    function distanceM(lat1, lng1, lat2, lng2) {
        const R = 6371000;
        const toRad = d => d * Math.PI / 180;
        const dLat = toRad(lat2 - lat1);
        const dLng = toRad(lng2 - lng1);
        const a = Math.sin(dLat/2)**2 + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng/2)**2;
        return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
    }

    function showArrivalModal(stationName) {
        let modal = document.getElementById('arrivalModal');
        if (modal) modal.remove();
        modal = document.createElement('div');
        modal.id = 'arrivalModal';
        modal.style.cssText = `position:fixed;inset:0;background:rgba(0,0,0,0.75);display:flex;align-items:center;justify-content:center;z-index:999999;padding:20px;`;
        modal.innerHTML = `
            <div style="background:#1c2333;border:2px solid #22c55e;border-radius:16px;max-width:380px;width:100%;padding:28px;box-shadow:0 12px 40px rgba(0,0,0,0.8);color:#fff;font-family:inherit;text-align:center;">
                <div style="font-size:48px;margin-bottom:12px;color:#1fa855;"><i class="fa-solid fa-location-dot"></i></div>
                <h2 style="margin:0 0 8px;font-size:22px;color:#22c55e;">You have arrived!</h2>
                <p style="margin:0 0 20px;font-size:14px;color:#c9d1dc;line-height:1.5;">
                    You're at <strong>${stationName}</strong>.<br>Time to refuel your IFUEL-MO motorcycle.
                </p>
                <button onclick="document.getElementById('arrivalModal').remove();if(window.stopArrivalTracking)window.stopArrivalTracking();"
                        style="width:100%;padding:14px;border:0;border-radius:8px;background:#22c55e;color:#000;font-weight:700;cursor:pointer;font-size:15px;">Got it</button>
            </div>`;
        document.body.appendChild(modal);
    }

    function showBrowserNotification(stationName) {
        if (!('Notification' in window)) return;
        if (Notification.permission !== 'granted') return;
        try {
            const n = new Notification('IFUEL-MO — Arrived', {
                body: `You have arrived at ${stationName}. Tap to return to IFUEL-MO.`,
                icon: 'assets/imgs/iFuelMo_logo.png',
                tag: 'ifuelmo-arrival',
                requireInteraction: true,
            });
            n.onclick = function () { window.focus(); n.close(); };
        } catch (e) { console.warn('Browser notification failed:', e); }
    }

    function onPosition(pos) {
        if (targetLat === null || targetLng === null) return;
        if (notified) return;
        const userLat = pos.coords.latitude;
        const userLng = pos.coords.longitude;
        const dist = distanceM(userLat, userLng, targetLat, targetLng);
        if (dist <= ARRIVAL_RADIUS_M) {
            notified = true;
            showArrivalModal(targetName);
            showBrowserNotification(targetName);
            if (watchId !== null) { navigator.geolocation.clearWatch(watchId); watchId = null; }
        }
    }

    window.startArrivalTracking = function (lat, lng, name) {
        if (watchId !== null) { navigator.geolocation.clearWatch(watchId); watchId = null; }
        targetLat  = parseFloat(lat);
        targetLng  = parseFloat(lng);
        targetName = name || 'your destination';
        notified   = false;
        if (!navigator.geolocation) { console.warn('Geolocation not supported'); return; }
        if ('Notification' in window && Notification.permission === 'default') {
            Notification.requestPermission();
        }
        watchId = navigator.geolocation.watchPosition(
            onPosition,
            (err) => console.warn('Arrival watch error:', err),
            { enableHighAccuracy: true, maximumAge: 10000, timeout: 15000 }
        );
    };

    window.stopArrivalTracking = function () {
        if (watchId !== null) { navigator.geolocation.clearWatch(watchId); watchId = null; }
        notified = false;
    };

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible' && notified) {
            const m = document.getElementById('arrivalModal');
            if (m) document.body.appendChild(m);
        }
    });
})();