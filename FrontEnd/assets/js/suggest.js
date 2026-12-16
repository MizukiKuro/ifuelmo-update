// ============================================================
// File: assets/js/suggest.js — V5 (Fixed Trend Indicator)
// ============================================================
(function () {
    'use strict';

    const CSRF = window.CSRF_USER || '';
    let stationsCache = null;

    const modal = document.getElementById('suggestModal');
    const form = document.getElementById('suggestForm');
    const stationIdInput = document.getElementById('suggestStation');
    const stationNameDisplay = document.getElementById('suggestStationName');
    const container = document.getElementById('fuelInputsContainer');
    const msg = document.getElementById('suggestMsg');

    if (!modal) return;

    async function loadStations() {
        try {
            // Fetch live data from DB to get accurate prices
            const res = await fetch('api/stations.php?_t=' + Date.now(), { cache: 'no-store' });
            const data = await res.json();
            stationsCache = data.stations || [];
            return stationsCache;
        } catch (e) {
            console.error('Failed to load stations', e);
            return [];
        }
    }

    window.openSuggestModal = async function(stationId) {
        // 1. Show loading state
        stationNameDisplay.textContent = 'Loading...';
        container.innerHTML = '<p style="font-size:12px; color:var(--text-muted);">Fetching station prices...</p>';
        msg.textContent = '';
        modal.classList.remove('hidden');

        // 2. Always fetch fresh station prices
        await loadStations();

        // 3. Find the station
        const station = stationsCache.find(s => s.id == stationId);
        if (!station) {
            container.innerHTML = '<p style="color:#ef4444; font-size:12px;">Station data not found. Please refresh the page.</p>';
            return;
        }

        stationIdInput.value = station.id;
        stationNameDisplay.textContent = station.name;

        // 4. Fetch the ARIMA Price Trend (Using the first fuel type available)
        const trendDiv = document.getElementById('trendIndicator');
        if (trendDiv) trendDiv.style.display = 'none'; // Hide first
        
        if (station.prices && station.prices.length > 0) {
            try {
                // We get the actual fuel type ID from the station's price list (usually ID 1 or 2)
                const primaryFuelId = station.prices[0].fuel_type_id || 1; 
                
                const tRes = await fetch(`api/price_trend.php?station_id=${station.id}&fuel_type_id=${primaryFuelId}`);
                const tData = await tRes.json();
                
                if (tData.success && trendDiv) {
                    const td = tData.trend_data;
                    trendDiv.style.display = 'block';
                    
                    if (td.trend === 'INCREASE') {
                        trendDiv.innerHTML = `<i class="fa-solid fa-arrow-trend-up"></i> Price Trend: Increasing`;
                        trendDiv.style.background = 'rgba(239, 68, 68, 0.15)';
                        trendDiv.style.color = '#ef4444';
                        trendDiv.style.border = '1px solid #ef4444';
                    } else if (td.trend === 'DECREASE') {
                        trendDiv.innerHTML = `<i class="fa-solid fa-arrow-trend-down"></i> Price Trend: Decreasing`;
                        trendDiv.style.background = 'rgba(34, 197, 94, 0.15)';
                        trendDiv.style.color = '#22c55e';
                        trendDiv.style.border = '1px solid #22c55e';
                    } else {
                        trendDiv.innerHTML = `<i class="fa-solid fa-minus"></i> Price Trend: Stable`;
                        trendDiv.style.background = 'rgba(139, 146, 165, 0.15)';
                        trendDiv.style.color = '#8b92a5';
                        trendDiv.style.border = '1px solid #8b92a5';
                    }
                }
            } catch (err) { 
                console.log("Trend fetch failed", err); 
            }
        }

        // 5. Build the dynamic inputs
        container.innerHTML = '';
        if (!station.prices || station.prices.length === 0) {
            container.innerHTML = '<p style="color:#ef4444; font-size:12px;">No prices registered for this station yet.</p>';
        } else {
            station.prices.forEach(p => {
                const row = document.createElement('div');
                row.style.display = 'flex';
                row.style.alignItems = 'center';
                row.style.gap = '10px';
                row.innerHTML = `
                    <div style="flex:1;">
                        <label style="font-size:12px; margin-bottom:2px; display:block; color:#fff;">${p.label}</label>
                        <div style="font-size:10px; color:var(--text-muted);">Current: ₱${Number(p.price).toFixed(2)}</div>
                    </div>
                    <div style="width:100px;">
                        <input type="number" class="new-price-input" data-fuel="${p.fuel}" step="0.01" min="0.01" max="999.99" placeholder="New ₱" style="width:100%; padding:8px; font-size:13px; text-align:right; background:var(--bg-input); border:1px solid var(--border-light); color:#fff; border-radius:6px;">
                    </div>
                `;
                container.appendChild(row);
            });
        }

        document.getElementById('suggestComment').value = '';
        document.getElementById('suggestPhoto').value = '';
    };

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        msg.textContent = 'Submitting…';
        msg.style.color = '#fff';

        const stationId = parseInt(stationIdInput.value, 10);
        const comment = document.getElementById('suggestComment').value.trim();
        const photo = document.getElementById('suggestPhoto').files[0];

        // Gather all filled prices
        const updates = {};
        document.querySelectorAll('.new-price-input').forEach(input => {
            const val = parseFloat(input.value);
            if (!isNaN(val) && val > 0) {
                updates[input.dataset.fuel] = val;
            }
        });

        if (Object.keys(updates).length === 0) {
            msg.textContent = 'Please enter at least one new price to update.';
            msg.style.color = '#ef4444';
            return;
        }

        const fd = new FormData();
        fd.append('csrf_token', CSRF);
        fd.append('station_id', String(stationId));
        fd.append('updates_json', JSON.stringify(updates));
        fd.append('comment', comment);
        if (photo) fd.append('evidence', photo);

        try {
            const res = await fetch('price_requests.php', {
                method: 'POST',
                headers: { 'X-CSRF-Token': CSRF },
                body: fd
            });
            const data = await res.json();
            
            if (!data.success) throw new Error(data.message || 'Submission failed');
            
            msg.style.color = '#22c55e';
            msg.textContent = 'Submitted! You will be notified once an admin reviews it.';
            
            setTimeout(() => {
                modal.classList.add('hidden');
                form.reset();
            }, 2000);
            
        } catch (err) {
            msg.style.color = '#ef4444';
            msg.textContent = err.message;
        }
    });
})();