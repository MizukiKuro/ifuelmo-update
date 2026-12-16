// ============================================================
// File: assets/js/map.js
// DB-driven station map. No Overpass, no random prices.
// ============================================================
(function () {
    'use strict';

    const DEFAULT_LAT = 10.302315674536668;
    const DEFAULT_LNG = 123.95556311781736;

    let map = null;
    let markersLayer = null;
    let userMarker = null;
    let userHeading = 0;
    let isInitialized = false;
    let currentLocation = null;
    let watchId = null;
    let locPollTimer = null;
    let lastLocFixTs = 0;
    let allStations = [];
    let stationMarkers = {};
    let currentBrand = 'all';
    let currentFuelFilter = 'auto';
    let searchTerm = '';

    // ---------- Utils ----------
    function calculateDistance(lat1, lon1, lat2, lon2) {
        const R = 6371; // Radius of the earth in km
        const dLat = (lat2 - lat1) * Math.PI / 180;
        const dLon = (lon2 - lon1) * Math.PI / 180;
        const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                  Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                  Math.sin(dLon / 2) * Math.sin(dLon / 2);
        const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
        return R * c;
    }

    function escMapHtml(str) {
        return String(str == null ? '' : str).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function formatPrice(p) {
        return p == null ? '—' : '₱' + Number(p).toFixed(2);
    }

    function cheapestPrice(station) {
        if (!station) return null;
        const active = Array.isArray(station.prices)
            ? station.prices.filter(p => Number(p.price) > 0)
            : [];
        if (currentFuelFilter !== 'auto') {
            const matched = active.find(p =>
                String(p.fuel || '').toLowerCase() === currentFuelFilter ||
                String(p.label || '').toLowerCase() === currentFuelFilter
            );
            return matched ? { price: Number(matched.price), label: matched.label } : null;
        }
        if (station.preferred_price != null && Number(station.preferred_price) > 0) {
            return { price: Number(station.preferred_price), label: station.preferred_fuel || 'Fuel' };
        }
        if (!active.length) return null;
        return active.reduce((a, b) => Number(a.price) <= Number(b.price) ? a : b);
    }

    // ---------- Map init ----------
    function initMap() {
        if (isInitialized) return;
        const container = document.getElementById('map');
        if (!container) return;

        map = L.map('map', {
            center: [DEFAULT_LAT, DEFAULT_LNG],
            zoom: 14,
            zoomControl: false,
            tap: false,
        });

        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
        }).addTo(map);

        markersLayer = L.layerGroup().addTo(map);

        setupFilters();
        startWatchingLocation();

        isInitialized = true;
        setTimeout(() => { if (map) map.invalidateSize(); }, 300);
    }

    function setupFilters() {
        document.getElementById('userBrandFilter')?.addEventListener('change', function () {
            currentBrand = this.value;
            renderStations();
        });
        document.getElementById('userFuelFilter')?.addEventListener('change', function () {
            currentFuelFilter = this.value;
            renderStations();
        });
        document.getElementById('userScanRadius')?.addEventListener('change', function () {
            renderStations();
        });
        document.getElementById('userSortOrder')?.addEventListener('change', function () {
            renderStations();
        });
        document.getElementById('stationSearch')?.addEventListener('input', function () {
            searchTerm = this.value.trim().toLowerCase();
            renderStations();
        });
        
        document.getElementById('scanNearestBtn')?.addEventListener('click', function () {
            if (!navigator.geolocation) return alert('Geolocation not supported');
            
            const btn = this;
            const originalHtml = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Locating...';
            btn.disabled = true;

            navigator.geolocation.getCurrentPosition(
                pos => {
                    currentLocation = { lat: pos.coords.latitude, lng: pos.coords.longitude };
                    map.setView([currentLocation.lat, currentLocation.lng], 14);
                    updateUserMarker(currentLocation.lat, currentLocation.lng);
                    
                    loadStationsFromDb(); 
                    
                    btn.innerHTML = originalHtml;
                    btn.disabled = false;
                },
                () => {
                    alert('Location permission denied. We need your location to scan nearby.');
                    btn.innerHTML = originalHtml;
                    btn.disabled = false;
                },
                { enableHighAccuracy: true, timeout: 10000 }
            );
        });
    }

    // ---------- Live location marker ----------
    function applyLivePosition(pos) {
        lastLocFixTs = Date.now();
        currentLocation = { lat: pos.coords.latitude, lng: pos.coords.longitude };
        updateUserMarker(currentLocation.lat, currentLocation.lng);
        if (allStations.length > 0) {
            allStations.forEach(s => {
                s.distance_km = calculateDistance(currentLocation.lat, currentLocation.lng, s.lat, s.lng);
            });
        }
    }

    function startWatchingLocation() {
        if (!navigator.geolocation) return;
        watchId = navigator.geolocation.watchPosition(
            applyLivePosition,
            () => {
                navigator.geolocation.getCurrentPosition(
                    applyLivePosition,
                    () => {},
                    { enableHighAccuracy: false, maximumAge: 5000, timeout: 12000 }
                );
            },
            { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 }
        );

        if (!locPollTimer) {
            locPollTimer = setInterval(() => {
                if (document.hidden || !navigator.geolocation) return;
                if ((Date.now() - lastLocFixTs) < 6000) return;
                navigator.geolocation.getCurrentPosition(
                    applyLivePosition,
                    () => {
                        navigator.geolocation.getCurrentPosition(
                            applyLivePosition,
                            () => {},
                            { enableHighAccuracy: false, maximumAge: 5000, timeout: 10000 }
                        );
                    },
                    { enableHighAccuracy: true, maximumAge: 0, timeout: 10000 }
                );
            }, 6000);
        }

        if (window.DeviceOrientationEvent) {
            window.addEventListener('deviceorientationabsolute', handleOrientation, true);
            window.addEventListener('deviceorientation', handleOrientation, true);
        }
    }

    function handleOrientation(event) {
        let heading = null;
        if (typeof event.webkitCompassHeading === 'number' && event.webkitCompassHeading >= 0) {
            heading = event.webkitCompassHeading;
        } else if (typeof event.alpha === 'number') {
            heading = 360 - event.alpha;
        }
        if (heading === null) return;
        userHeading = heading;
        const el = document.querySelector('.user-chevron');
        if (el) el.style.transform = `rotate(${userHeading}deg)`;
    }

    function updateUserMarker(lat, lng) {
        if (!map) return;
        if (userMarker) map.removeLayer(userMarker);
        const icon = L.divIcon({
            html: `<div style="width:40px;height:40px;display:flex;align-items:center;justify-content:center;filter:drop-shadow(0 0 6px rgba(0,0,0,0.5));"><div class="user-chevron" style="width:32px;height:32px;transition:transform 0.2s linear;transform:rotate(${userHeading}deg);"><svg viewBox="0 0 24 24" width="32" height="32"><path d="M12 2 L22 22 L12 17 L2 22 Z" fill="#3b82f6" stroke="#fff" stroke-width="1.5" stroke-linejoin="round"/></svg></div></div>`,
            className: 'custom-user-marker', iconSize: [40, 40], iconAnchor: [20, 20]
        });
        userMarker = L.marker([lat, lng], { icon, zIndexOffset: 1000 }).addTo(map);
    }

    // ---------- DB load & Filter ----------
    async function loadStationsFromDb() {
        const overlay = document.getElementById('mapLoadingOverlay');
        overlay?.classList.remove('hidden');

        try {
            const res = await fetch('api/stations.php?_t=' + Date.now(), { cache: 'no-store' });
            const data = await res.json();
            allStations = data.stations || [];

            // Calculate distance
            if (currentLocation) {
                allStations.forEach(s => {
                    s.distance_km = calculateDistance(currentLocation.lat, currentLocation.lng, s.lat, s.lng);
                });
            }

            // Populate Brand & Fuel Type Dropdowns dynamically
            const brandSel = document.getElementById('userBrandFilter');
            if (brandSel) {
                const brands = new Set();
                allStations.forEach(s => { if (s.brand) brands.add(s.brand); });

                brandSel.innerHTML = '<option value="all">All Brands</option>' +
                    Array.from(brands).sort().map(b => `<option value="${b}">${b}</option>`).join('');
            }

            const fuelSel = document.getElementById('userFuelFilter');
            if (fuelSel) {
                const fuelMap = new Map();
                if (data.available_fuels && typeof data.available_fuels === 'object') {
                    Object.entries(data.available_fuels).forEach(([k, lbl]) => {
                        fuelMap.set(String(k).toLowerCase(), String(lbl));
                    });
                }
                allStations.forEach(s => {
                    (s.prices || []).forEach(p => {
                        if (Number(p.price) > 0 && p.fuel) {
                            fuelMap.set(String(p.fuel).toLowerCase(), String(p.label || p.fuel));
                        }
                    });
                });
                const autoLabel = data.user_fuel_type
                    ? `Auto (${data.user_fuel_type.charAt(0).toUpperCase() + data.user_fuel_type.slice(1)})`
                    : 'Auto (All Fuels)';
                const prevVal = currentFuelFilter;
                fuelSel.innerHTML = `<option value="auto">${autoLabel}</option>` +
                    Array.from(fuelMap.entries()).map(([k, lbl]) => `<option value="${k}">${lbl}</option>`).join('');
                if (prevVal !== 'auto' && fuelMap.has(prevVal)) {
                    fuelSel.value = prevVal;
                } else {
                    currentFuelFilter = 'auto';
                    fuelSel.value = 'auto';
                }
            }

            renderStations();
        } catch (err) {
            console.error('loadStationsFromDb:', err);
        } finally {
            overlay?.classList.add('hidden');
        }
    }

    window.focusStationInFinder = function (stationId) {
        const entry = stationMarkers[stationId];
        if (!entry || !map) return;
        const { marker, station } = entry;
        document.querySelectorAll('#stationCardList .station-card').forEach(c => {
            c.classList.toggle('is-selected', Number(c.dataset.stationId) === Number(stationId));
        });
        document.getElementById('mapPage')?.scrollTo({ top: 0, behavior: 'smooth' });
        map.flyTo([station.lat, station.lng], 16, { duration: 0.45 });
        setTimeout(() => {
            try { marker.openPopup(); } catch (e) {}
        }, 350);
    };

    window.toggleCardDriveMenu = function (btnEl, event) {
        if (event) event.stopPropagation();
        const menu = btnEl?.nextElementSibling;
        if (!menu) return;
        const isOpen = menu.style.display === 'block';
        document.querySelectorAll('#stationCardList .station-drive-menu').forEach(m => { m.style.display = 'none'; });
        menu.style.display = isOpen ? 'none' : 'block';
    };

    // ---------- Render & Filter ----------
    function renderStations() {
        if (!markersLayer) return;
        markersLayer.clearLayers();
        stationMarkers = {};
        const cardList = document.getElementById('stationCardList');
        if (!cardList) return;
        cardList.innerHTML = '';

        if (!currentLocation) {
            cardList.innerHTML = `<div style="text-align:center; padding:40px 20px; color:var(--text-muted);">
                <i class="fa-solid fa-satellite-dish" style="font-size:32px; opacity:0.4; margin-bottom:12px; display:block;"></i>
                <p style="font-size:14px;">Click "Scan Nearest" to find gas stations near you.</p>
            </div>`;
            document.getElementById('stationCount').textContent = '0';
            return;
        }

        const radiusStr = document.getElementById('userScanRadius')?.value || '3';
        const sortOrder = document.getElementById('userSortOrder')?.value || 'nearest';
        
        let filtered = allStations.filter(s => {
            // Radius Filter
            if (radiusStr !== 'all') {
                if (s.distance_km > parseInt(radiusStr)) return false;
            }
            // Brand Filter
            if (currentBrand !== 'all' && (s.brand || '') !== currentBrand) return false;
            // Search Filter
            if (searchTerm) {
                const hay = (s.name + ' ' + (s.brand || '') + ' ' + (s.address || '')).toLowerCase();
                if (!hay.includes(searchTerm)) return false;
            }
            return true;
        });

        // Sorting Logic
        if (sortOrder === 'nearest') {
            filtered.sort((a, b) => a.distance_km - b.distance_km);
        } else if (sortOrder === 'price') {
            // Sort by the cheapest fuel price
            filtered.sort((a, b) => {
                const priceA = cheapestPrice(a)?.price ?? Infinity;
                const priceB = cheapestPrice(b)?.price ?? Infinity;
                return priceA - priceB;
            });
        }

        const countEl = document.getElementById('stationCount');
        if (countEl) countEl.textContent = filtered.length;

        if (!filtered.length) {
            cardList.innerHTML = `<div style="text-align:center; padding:40px 20px; color:var(--text-muted);">
                <i class="fa-solid fa-gas-pump" style="font-size:32px; opacity:0.4; margin-bottom:12px; display:block;"></i>
                <p style="font-size:14px;">No stations found matching your filters.</p>
                <p style="font-size:12px; margin-top:6px;">Try increasing the radius or selecting a different brand.</p>
            </div>`;
            return;
        }

        filtered.forEach(station => {
            const best = cheapestPrice(station);
            const distKm = station.distance_km;
            const safeName = escMapHtml(station.name);
            const safeBrand = escMapHtml(station.brand || '');
            const safeJsName = String(station.name || 'Gas Station').replace(/['"\\<>]/g, '');

            const icon = L.divIcon({
                html: `<div style="background:#22c55e;width:18px;height:18px;border-radius:50%;border:2px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,0.4);display:flex;align-items:center;justify-content:center;"><i class="fas fa-gas-pump" style="font-size:9px;color:#fff;"></i></div>`,
                className: 'station-marker', iconSize: [18, 18], iconAnchor: [9, 9]
            });

            const popupHtml = `
                <div style="text-align:center; padding:6px; min-width:200px;">
                    <strong style="display:block; margin-bottom:4px; font-size:14px;">${safeName}</strong>
                    ${safeBrand ? `<div style="font-size:11px; color:#8b92a5; margin-bottom:6px;">${safeBrand}</div>` : ''}
                    ${station.prices && station.prices.length
                        ? station.prices.map(p => `
                            <div style="display:flex; justify-content:space-between; font-size:12px; margin:3px 0;">
                                <span>${escMapHtml(p.label)}</span>
                                <strong style="color:#22c55e;">₱${Number(p.price).toFixed(2)}</strong>
                            </div>`).join('')
                        : '<div style="font-size:11px; color:#8b92a5;">No prices yet</div>'}
                    ${distKm != null ? `<div style="font-size:11px; color:#8b92a5; margin-top:6px;">${distKm.toFixed(2)} km away</div>` : ''}
                    
                    <div style="margin-top:12px; display:flex; flex-direction:column; gap:8px;">
                        <div style="position:relative;">
                            <button onclick="this.nextElementSibling.style.display = this.nextElementSibling.style.display === 'none' ? 'block' : 'none'" 
                                style="background:#22c55e; color:#000; border:none; padding:8px 12px; border-radius:6px; font-weight:700; width:100%; cursor:pointer; display:flex; justify-content:center; align-items:center; gap:6px;">
                                <i class="fa-solid fa-diamond-turn-right"></i> Drive Now
                            </button>
                            <div style="display:none; position:absolute; bottom:100%; left:0; right:0; background:var(--bg-card); border:1px solid var(--border-light); border-radius:6px; margin-bottom:4px; z-index:10; box-shadow:0 4px 12px rgba(0,0,0,0.5); overflow:hidden;">
                                <a href="https://www.google.com/maps/dir/?api=1&destination=${station.lat},${station.lng}&travelmode=driving" target="_blank" onclick="if(window.startArrivalTracking)window.startArrivalTracking(${station.lat},${station.lng},'${safeJsName}');" style="display:flex; align-items:center; gap:10px; padding:10px; color:var(--text-main); text-decoration:none; font-size:12px; border-bottom:1px solid var(--border-light); transition:background 0.2s;" onmouseover="this.style.background='rgba(255,255,255,0.05)'" onmouseout="this.style.background='transparent'"><i class="fa-brands fa-google" style="color:#4285F4; font-size:14px;"></i> Google Maps</a>
                                <a href="https://waze.com/ul?ll=${station.lat},${station.lng}&navigate=yes" target="_blank" onclick="if(window.startArrivalTracking)window.startArrivalTracking(${station.lat},${station.lng},'${safeJsName}');" style="display:flex; align-items:center; gap:10px; padding:10px; color:var(--text-main); text-decoration:none; font-size:12px; transition:background 0.2s;" onmouseover="this.style.background='rgba(255,255,255,0.05)'" onmouseout="this.style.background='transparent'"><i class="fa-brands fa-waze" style="color:#00D3FF; font-size:14px;"></i> Waze</a>
                            </div>
                        </div>
                        <button onclick="window.openSuggestModal(${station.id})" style="background:transparent; border:1px solid var(--accent-green); color:var(--accent-green); border-radius:6px; padding:8px 12px; font-weight:600; font-size:12px; cursor:pointer; display:flex; justify-content:center; align-items:center; gap:6px; width:100%;"><i class="fa-solid fa-tags"></i> Suggest Price</button>
                    </div>
                </div>`;

            const marker = L.marker([station.lat, station.lng], { icon }).addTo(markersLayer).bindPopup(popupHtml);
            stationMarkers[station.id] = { marker, station };

            const allPricesHtml = (station.prices && station.prices.length)
                ? station.prices
                    .filter(p => Number(p.price) > 0)
                    .map(p => `<span style="display:inline-block; background:rgba(255,255,255,0.06); border:1px solid rgba(255,255,255,0.1); border-radius:4px; padding:2px 6px; font-size:10px; color:#cbd5e1; margin:2px 4px 0 0;">${escMapHtml(p.label)}: <strong style="color:#22c55e;">${formatPrice(p.price)}</strong></span>`)
                    .join('')
                : '<span style="font-size:10px; color:var(--text-muted);">No prices set</span>';

            cardList.innerHTML += `
                <div class="station-card card-green" data-station-id="${station.id}" onclick="window.focusStationInFinder(${station.id})">
                    <div class="station-card-top">
                        <div class="brand-icon" style="background:#22c55e20; color:#22c55e; border:1px solid #22c55e50;"><i class="fas fa-gas-pump"></i></div>
                        <div class="station-info">
                            <h4>${safeName}</h4>
                            ${station.address ? `<div style="font-size:11px; color:var(--text-muted); margin-top:2px;">${escMapHtml(station.address)}</div>` : ''}
                            <p><i class="fas fa-location-arrow"></i> ${distKm != null ? distKm.toFixed(2) + ' km away' : 'Distance unavailable'}</p>
                            <div style="margin-top:4px; display:flex; flex-wrap:wrap;">${allPricesHtml}</div>
                        </div>
                        <div class="station-price" style="text-align:right;">
                            <div>${best ? formatPrice(best.price) : '—'}</div>
                            ${best && best.label ? `<div style="font-size:10px; color:var(--text-muted); font-weight:500;">${escMapHtml(best.label)}</div>` : ''}
                        </div>
                    </div>
                    <div class="station-card-actions" onclick="event.stopPropagation()">
                        <div style="position:relative; flex:1;">
                            <button type="button" class="station-card-btn primary" onclick="window.toggleCardDriveMenu(this, event)">
                                <i class="fa-solid fa-diamond-turn-right"></i> Drive Now
                            </button>
                            <div class="station-drive-menu">
                                <a href="https://www.google.com/maps/dir/?api=1&destination=${station.lat},${station.lng}&travelmode=driving" target="_blank" onclick="if(window.startArrivalTracking)window.startArrivalTracking(${station.lat},${station.lng},'${safeJsName}');">
                                    <i class="fa-brands fa-google" style="color:#4285F4; font-size:14px;"></i> Google Maps
                                </a>
                                <a href="https://waze.com/ul?ll=${station.lat},${station.lng}&navigate=yes" target="_blank" onclick="if(window.startArrivalTracking)window.startArrivalTracking(${station.lat},${station.lng},'${safeJsName}');">
                                    <i class="fa-brands fa-waze" style="color:#00D3FF; font-size:14px;"></i> Waze
                                </a>
                            </div>
                        </div>
                        <button type="button" class="station-card-btn outline" onclick="window.openSuggestModal(${station.id})">
                            <i class="fa-solid fa-tags"></i> Suggest Price
                        </button>
                    </div>
                </div>`;
        });
    }

    // ---------- Fullscreen ----------
    window.toggleFullScreen = function () {
        const page = document.getElementById('mapPage');
        const btnIcon = document.querySelector('#fullscreenBtn i');

        if (!document.fullscreenElement) {
            if (page.requestFullscreen) {
                page.requestFullscreen().then(() => {
                    btnIcon.className = 'fa-solid fa-compress';
                    setTimeout(() => map.invalidateSize(), 300);
                }).catch(() => {
                    page.classList.add('map-fullscreen-active');
                    btnIcon.className = 'fa-solid fa-compress';
                    setTimeout(() => map.invalidateSize(), 300);
                });
            } else {
                page.classList.add('map-fullscreen-active');
                btnIcon.className = 'fa-solid fa-compress';
                setTimeout(() => map.invalidateSize(), 300);
            }
        } else {
            if (document.exitFullscreen) document.exitFullscreen();
            page.classList.remove('map-fullscreen-active');
            btnIcon.className = 'fa-solid fa-expand';
            setTimeout(() => map.invalidateSize(), 300);
        }
    };
    document.addEventListener('fullscreenchange', () => {
        if (!document.fullscreenElement) {
            document.getElementById('mapPage')?.classList.remove('map-fullscreen-active');
            const i = document.querySelector('#fullscreenBtn i');
            if (i) i.className = 'fa-solid fa-expand';
            setTimeout(() => map.invalidateSize(), 300);
        }
    });

    // ---------- Init On Demand ----------
    window.initMapOnDemand = function () {
        if (!isInitialized && document.getElementById('mapPage')?.classList.contains('active')) {
            initMap();
        }
    };

    Object.defineProperty(window, 'map', { get: () => map });
})();