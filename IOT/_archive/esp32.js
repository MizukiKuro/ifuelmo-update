(function () {
    'use strict';
    function $(id) { return document.getElementById(id); }

    // DOM refs
    const hostInput = $('espHost'), connectBtn = $('espConnectBtn'), calibrateBtn = $('espCalibrateBtn'), resetBtn = $('espResetBtn');
    const statusEl = $('espStatus'), statusText = $('espStatusText'), logEl = $('espLog'), terminalClearBtn = $('terminalClearBtn'), clearLogsBtn = $('clearLogsBtn');
    const livePanel = $('espLivePanel'), adcEl = $('espAdc'), voltEl = $('espVolt'), litersEl = $('espLiters'), barEl = $('espBar');
    const pairingCodeInput = $('pairingCodeInput'), pairDeviceBtn = $('pairDeviceBtn'), pairStatus = $('pairStatus'), pairStatusText = $('pairStatusText');
    
    // Wizard refs
    const wizard = $('calWizard'), calCloseBtn = $('calCloseBtn'), calStartBtn = $('calStartBtn'), calEmptyChk = $('calEmptyConfirm'), calCaptureBtn = $('calCaptureBtn'), calRedoBtn = $('calRedoBtn'), calDoneBtn = $('calDoneBtn');
    const calProgress = $('calProgressBar'), calStepBadge = $('calStepBadge'), calInstruction = $('calInstruction'), calTargetLiters = $('calTargetLiters'), calLiveAdc = $('calLiveAdc'), calLiveVolt = $('calLiveVolt'), calStability = $('calStability'), calVerifyGrid = $('calVerifyGrid'), calVerifyLive = $('calVerifyLive'), calVerifyCalc = $('calVerifyCalc'), calError = $('calError');

    if (!connectBtn) return;

    let connected = false, liveInterval = null, stabilityBuf = [], stabilityOk = false;
    let sessionStep = 0, sessionTotal = 5, currentStepLabel = '', currentStepLiters = 0;
    const LOG_STORAGE_KEY = 'espLogHistory', LOG_MAX_LINES = 300;
    let logHistory = [], lineCounter = 0;

    function pad2(n) { return n < 10 ? '0' + n : '' + n; }
    function timestamp() { const d = new Date(); return `${pad2(d.getHours())}:${pad2(d.getMinutes())}:${pad2(d.getSeconds())}`; }
    function escapeHtml(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }

    function log(msg, type = 'info') {
        if (!logEl) return;
        if (!['info','ok','warn','err','cmd'].includes(type)) type = 'info';
        const entry = { ts: timestamp(), type, msg: String(msg), id: ++lineCounter };
        appendLogLine(entry); trimLogDom(); scrollLogToBottom();
        logHistory.push(entry); if (logHistory.length > LOG_MAX_LINES) logHistory.shift();
        try { localStorage.setItem(LOG_STORAGE_KEY, JSON.stringify(logHistory)); } catch (e) {}
    }
    function appendLogLine(entry) {
        if (!logEl) return;
        const line = document.createElement('div'); line.className = 'line ' + entry.type; line.dataset.id = entry.id;
        const lvlLabel = entry.type === 'ok' ? 'OK' : entry.type === 'err' ? 'ERR' : entry.type === 'warn' ? 'WARN' : entry.type === 'cmd' ? 'CMD' : 'INFO';
        line.innerHTML = `<span class="ts">${escapeHtml(entry.ts)}</span><span class="lvl ${entry.type}">${lvlLabel}</span><span class="msg">${escapeHtml(entry.msg)}</span>`;
        logEl.appendChild(line);
    }
    function trimLogDom() { if (!logEl) return; while (logEl.children.length > LOG_MAX_LINES) logEl.removeChild(logEl.firstChild); }
    function scrollLogToBottom() { if (!logEl) return; logEl.scrollTop = logEl.scrollHeight; }
    function showBootPrompt() {
        if (!logEl) return;
        const existing = logEl.querySelector('.prompt'); if (existing && existing.parentNode) existing.parentNode.removeChild(existing.parentNode);
        const line = document.createElement('div'); line.className = 'line cmd';
        line.innerHTML = `<span class="ts">${timestamp()}</span><span class="lvl cmd">SYS</span><span class="msg">ifuelmo@esp32:~$ <span class="prompt">▊</span></span>`;
        logEl.appendChild(line);
    }
    function restoreLogHistory() {
        if (!logEl) return;
        try {
            const raw = localStorage.getItem(LOG_STORAGE_KEY); if (!raw) return;
            const parsed = JSON.parse(raw); if (!Array.isArray(parsed)) return;
            logHistory = parsed.slice(-LOG_MAX_LINES); lineCounter = logHistory.reduce((m, e) => Math.max(m, e.id || 0), 0);
            logEl.innerHTML = ''; logHistory.forEach(appendLogLine); scrollLogToBottom(); showBootPrompt();
        } catch (e) {}
    }
    function clearLogs(from) {
        logHistory = []; lineCounter = 0; try { localStorage.removeItem(LOG_STORAGE_KEY); } catch (e) {}
        if (logEl) logEl.innerHTML = ''; showBootPrompt(); if (from !== 'silent') log(`Log cleared by ${from || 'user'}`, 'ok');
    }

    function baseUrl() { if (!hostInput) return 'http://192.168.4.1'; return `http://${hostInput.value.trim().replace(/^https?:\/\//, '').replace(/\/$/, '')}`; }
    async function api(path, opts = {}, timeoutMs = 6000) {
        const ctrl = new AbortController(); const timer = setTimeout(() => ctrl.abort(), timeoutMs);
        try {
            const res = await fetch(baseUrl() + path, { ...opts, signal: ctrl.signal, headers: { 'Content-Type': 'application/json', ...(opts.headers || {}) } });
            const data = await res.json().catch(() => ({})); if (!res.ok) throw new Error(data.message || `HTTP ${res.status}`); return data;
        } finally { clearTimeout(timer); }
    }

    function setStatus(state, text) { if (!statusEl) return; statusEl.className = 'esp-status ' + state; if (statusText) statusText.textContent = text; }
    function setPairStatus(state, text) { if (!pairStatus) return; pairStatus.className = 'esp-status ' + state; if (pairStatusText) pairStatusText.textContent = text; }
    function showErr(msg) { if (!calError) return; calError.textContent = msg; calError.classList.remove('hidden'); setTimeout(() => calError.classList.add('hidden'), 4000); }

    // ===== PAIR DEVICE =====
    async function refreshPairStatus() {
        try {
            const res = await fetch('api/device/latest.php', { cache: 'no-store' });
            const data = await res.json();
            if (data.success && data.paired) { setPairStatus('connected', `Paired · ${data.device.deviceID}`); log(`Paired device: ${data.device.deviceID}`, 'ok'); }
            else { setPairStatus('idle', 'Not paired'); }
        } catch { setPairStatus('idle', 'Not paired'); }
    }

    if (pairDeviceBtn && pairingCodeInput) {
        pairingCodeInput.addEventListener('input', () => { pairingCodeInput.value = pairingCodeInput.value.toUpperCase(); });
        pairDeviceBtn.addEventListener('click', async () => {
            const code = pairingCodeInput.value.trim().toUpperCase();
            if (!/^[A-Z]{3}-\d{3}$/.test(code)) { setPairStatus('error', 'Format must be ABC-123'); return; }
            pairDeviceBtn.disabled = true; setPairStatus('connecting', 'Pairing…'); log(`Pairing with code ${code} …`, 'cmd');
            try {
                const res = await fetch('api/device/pair.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ pairingCode: code }) });
                const data = await res.json();
                if (data.success) { setPairStatus('connected', `Paired · ${data.deviceID}`); log(`Device paired: ${data.deviceID}`, 'ok'); pairingCodeInput.value = ''; }
                else { setPairStatus('error', data.message || 'Pair failed'); log(`Pair failed: ${data.message || 'unknown'}`, 'err'); }
            } catch (err) { setPairStatus('error', 'Network error'); log('Pair failed: network error', 'err'); }
            finally { pairDeviceBtn.disabled = false; }
        });
        refreshPairStatus();
    }

    // ===== CONNECT (LOCAL) =====
    connectBtn.addEventListener('click', async () => {
        connectBtn.disabled = true; setStatus('connecting', 'Connecting…'); log(`Connecting to ${baseUrl()}/status …`, 'cmd');
        try {
            const data = await api('/status');
            connected = true; setStatus('connected', `Connected · ${data.points} pts`);
            if (calibrateBtn) calibrateBtn.disabled = false; if (resetBtn) resetBtn.disabled = false;
            if (livePanel) livePanel.classList.remove('hidden');
            log(`Device: ${data.device} v${data.firmware} · calibrated=${data.calibrated}`, 'ok');
            startLivePolling();
            window.dispatchEvent(new CustomEvent('esp:connected', { detail: data }));
        } catch (err) {
            connected = false; setStatus('error', 'Connection failed'); log(`Error: ${err.message}`, 'err');
            window.dispatchEvent(new CustomEvent('esp:disconnected'));
        } finally { connectBtn.disabled = false; }
    });

    function startLivePolling() {
        stopLivePolling(true);
        liveInterval = setInterval(async () => {
            try {
                const r = await api('/reading', {}, 3000);
                if (adcEl) adcEl.textContent = r.adc; if (voltEl) voltEl.textContent = (r.voltage != null) ? r.voltage.toFixed(2) + ' V' : '—';
                if (r.calibrated) { if (litersEl) litersEl.textContent = r.liters.toFixed(1) + ' L (' + r.percent.toFixed(0) + '%)'; if (barEl) barEl.style.width = Math.min(100, Math.max(0, r.percent)) + '%'; }
                else { if (litersEl) litersEl.textContent = 'uncalibrated'; if (barEl) barEl.style.width = '0%'; }
                if (wizard && !wizard.classList.contains('hidden')) updateWizardLive(r);
                window.dispatchEvent(new CustomEvent('esp:reading', { detail: r }));
            } catch (e) { window.dispatchEvent(new CustomEvent('esp:disconnected')); }
        }, 1200);
    }
    function stopLivePolling(silent) { if (liveInterval) { clearInterval(liveInterval); liveInterval = null; if (!silent) window.dispatchEvent(new CustomEvent('esp:disconnected')); } }

    // ===== CALIBRATION WIZARD =====
    function showCalStep(name) {
        document.querySelectorAll('.cal-step').forEach(el => el.classList.toggle('hidden', el.dataset.step !== name));
        if (calProgress) calProgress.style.width = name === 'confirm' ? '0%' : name === 'capture' ? (sessionStep / sessionTotal * 100) + '%' : '100%';
    }
    if (calibrateBtn) calibrateBtn.addEventListener('click', () => { if (!connected || !wizard) return; wizard.classList.remove('hidden'); showCalStep('confirm'); if (calEmptyChk) calEmptyChk.checked = false; if (calStartBtn) calStartBtn.disabled = true; if (calError) calError.classList.add('hidden'); });
    if (calCloseBtn && wizard) calCloseBtn.addEventListener('click', () => wizard.classList.add('hidden'));
    if (calEmptyChk && calStartBtn) calEmptyChk.addEventListener('change', () => { calStartBtn.disabled = !calEmptyChk.checked; });

    if (calStartBtn) calStartBtn.addEventListener('click', async () => {
        calStartBtn.disabled = true; calStartBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Starting…';
        try {
            const r = await api('/calibrate/start', { method: 'POST', body: JSON.stringify({ emptyConfirmed: true }) });
            sessionStep = r.currentStep; sessionTotal = r.totalSteps; currentStepLabel = r.stepLabel; currentStepLiters = r.stepLiters;
            log(`Session started · step 1/${sessionTotal}`, 'ok'); renderCaptureStep(); showCalStep('capture');
        } catch (err) { showErr('Start failed: ' + err.message); log('Start failed: ' + err.message, 'err'); }
        finally { calStartBtn.disabled = false; calStartBtn.innerHTML = '<i class="fas fa-play"></i> Begin Calibration'; }
    });

    function renderCaptureStep() {
        if (!calStepBadge) return;
        calStepBadge.textContent = `Step ${sessionStep + 1} of ${sessionTotal}`;
        if (calInstruction) calInstruction.textContent = currentStepLabel; if (calTargetLiters) calTargetLiters.textContent = currentStepLiters + ' L';
        stabilityBuf = []; stabilityOk = false; if (calCaptureBtn) calCaptureBtn.disabled = true;
        if (calStability) calStability.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> <span>Waiting for stable reading…</span>';
    }

    function updateWizardLive(r) {
        if (!r || r.adc === undefined) return;
        if (calLiveAdc) calLiveAdc.textContent = r.adc; if (calLiveVolt) calLiveVolt.textContent = (r.voltage != null) ? r.voltage.toFixed(2) : '—';
        stabilityBuf.push(r.adc); if (stabilityBuf.length > 6) stabilityBuf.shift();
        if (stabilityBuf.length >= 6) {
            const spread = Math.max(...stabilityBuf) - Math.min(...stabilityBuf); stabilityOk = spread <= 40;
            if (stabilityOk) { if (calStability) calStability.innerHTML = '<i class="fas fa-check-circle" style="color:#0a7a3d"></i> <span style="color:#0a7a3d">Ready</span>'; if (calCaptureBtn) calCaptureBtn.disabled = false; }
            else { if (calStability) calStability.innerHTML = `<i class="fas fa-circle-notch fa-spin"></i> <span>Stabilizing… (Δ${spread})</span>`; if (calCaptureBtn) calCaptureBtn.disabled = true; }
        }
    }

    if (calCaptureBtn) calCaptureBtn.addEventListener('click', async () => {
        if (!stabilityOk) return; calCaptureBtn.disabled = true; calCaptureBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Capturing…';
        try {
            const r = await api('/calibrate/point', { method: 'POST', body: JSON.stringify({ liters: currentStepLiters }) }, 8000);
            log(`✓ Captured ADC=${r.capturedAdc} @ ${r.capturedLiters} L`, 'ok');
            if (r.done) { await finishSession(); }
            else { sessionStep = r.nextStep; currentStepLabel = r.nextStepLabel; currentStepLiters = r.nextStepLiters; renderCaptureStep(); }
        } catch (err) { showErr(err.message); log('Capture failed: ' + err.message, 'err'); calCaptureBtn.disabled = false; }
        finally { calCaptureBtn.innerHTML = '<i class="fas fa-check"></i> Capture Point'; }
    });

    async function finishSession() {
        try {
            const r = await api('/calibrate/finish', { method: 'POST', body: '{}' }, 8000);
            log(`Calibration saved · ${r.count} points`, 'ok'); setStatus('connected', `Connected · ${r.count} pts`);
            if (calVerifyGrid) calVerifyGrid.innerHTML = r.points.map(p => `<div class="cal-verify-cell"><span>${p.liters} L</span><small>ADC ${Math.round(p.adc)}</small></div>`).join('');
            if (calVerifyLive) calVerifyLive.textContent = `${r.liveAdc} ADC`; if (calVerifyCalc) calVerifyCalc.textContent = `${r.liveLiters.toFixed(1)} L (${r.livePercent.toFixed(0)}%)`;
            showCalStep('verify');
        } catch (err) { showErr('Finish failed: ' + err.message); log('Finish failed: ' + err.message, 'err'); }
    }

    if (calRedoBtn) calRedoBtn.addEventListener('click', async () => {
        try { await api('/calibrate/reset', { method: 'POST', body: '{}' }, 5000); log('Calibration reset', 'ok'); showCalStep('confirm'); if (calEmptyChk) calEmptyChk.checked = false; if (calStartBtn) calStartBtn.disabled = true; }
        catch (err) { showErr('Reset failed: ' + err.message); }
    });
    if (calDoneBtn && wizard) calDoneBtn.addEventListener('click', () => { wizard.classList.add('hidden'); log('Wizard closed.', 'ok'); });
    if (resetBtn) resetBtn.addEventListener('click', async () => {
        if (!confirm('Erase all calibration points?')) return;
        try { await api('/calibrate/reset', { method: 'POST', body: '{}' }, 5000); setStatus('connected', 'Connected · 0 pts'); log('Calibration cleared', 'warn'); }
        catch (err) { log('Reset failed: ' + err.message, 'err'); }
    });

    if (terminalClearBtn) terminalClearBtn.addEventListener('click', (e) => { e.stopPropagation(); clearLogs('terminal'); });
    if (clearLogsBtn) clearLogsBtn.addEventListener('click', () => { if (confirm('Clear all logs?')) clearLogs('settings'); });

    if (hostInput) { const savedHost = localStorage.getItem('espHost'); if (savedHost) hostInput.value = savedHost; hostInput.addEventListener('input', () => localStorage.setItem('espHost', hostInput.value)); }

    restoreLogHistory(); if (!logHistory.length) { log('iFuelMo ESP32 client ready', 'info'); showBootPrompt(); }
    window.addEventListener('beforeunload', () => stopLivePolling(true));
})();