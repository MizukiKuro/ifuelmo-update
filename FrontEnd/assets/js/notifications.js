// ============================================================
// File: assets/js/notifications.js — V4
// Handles both V3 body/link and V2 message/context_json
// + restores anomaly popup (from V2)
// ============================================================
(function () {
    'use strict';

    const POLL_MS = 30000;
    let panel = null;
    let open  = false;
    let pollInterval = null;

    function escapeHtml(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[c]));
    }

    function fmtTime(iso) {
        if (!iso) return '';
        try {
            const d = new Date(iso.replace(' ', 'T'));
            const diff = (Date.now() - d.getTime()) / 1000;
            if (diff < 60) return 'Just now';
            if (diff < 3600) return Math.floor(diff/60) + 'm ago';
            if (diff < 86400) return Math.floor(diff/3600) + 'h ago';
            return d.toLocaleDateString();
        } catch (e) { return iso; }
    }

    function ensureAnomalyModal() {
        if (document.getElementById('anomalyModal')) return;
        const m = document.createElement('div');
        m.id = 'anomalyModal';
        m.className = 'modal-overlay hidden';
        m.innerHTML = `
            <div class="modal-card">
                <div class="modal-icon error"><i class="fas fa-exclamation-triangle"></i></div>
                <h3 id="anomalyTitle">Fuel consumption alert</h3>
                <p id="anomalyBody"></p>
                <button type="button" id="closeAnomalyBtn" class="btn-primary-green" style="margin-top:15px; width:100%;">Got it</button>
            </div>`;
        document.body.appendChild(m);
        m.addEventListener('click', (e) => {
            if (e.target === m || e.target.id === 'closeAnomalyBtn') m.classList.add('hidden');
        });
    }

    function maybeShowAnomalyPopup(items) {
        ensureAnomalyModal();
        const modal = document.getElementById('anomalyModal');
        if (!modal) return;
        const anomaly = items.find(n => {
            const isAnomaly = (n.type === 'CONSUMPTION_HIGH' || n.type === 'CONSUMPTION_LOW');
            return isAnomaly && !localStorage.getItem('shown_anomaly_' + n.id);
        });
        if (!anomaly) return;
        try { localStorage.setItem('shown_anomaly_' + anomaly.id, '1'); } catch (e) {}
        document.getElementById('anomalyTitle').textContent = anomaly.title;
        document.getElementById('anomalyBody').textContent  = anomaly.message || anomaly.body || '';
        modal.classList.remove('hidden');
    }

    async function fetchNotifications() {
        try {
            const res = await fetch('api/notifications.php', { cache: 'no-store' });
            if (!res.ok) return;
            const data = await res.json();
            if (!data.success) return;
            updateBadge(data.unread_count);
            if (open) renderList(data.notifications);
            maybeShowAnomalyPopup(data.notifications || []);
        } catch (e) { /* silent */ }
    }

    function updateBadge(count) {
        const dot = document.getElementById('userNotifDot')
                 || document.querySelector('.notif-btn .notif-dot');
        if (!dot) return;
        if (count > 0) {
            dot.style.display = 'flex';
            dot.textContent   = count > 9 ? '9+' : String(count);
        } else {
            dot.style.display = 'none';
            dot.textContent   = '';
        }
    }

    function renderList(items) {
        const list = document.getElementById('userNotifList')
                  || (panel && panel.querySelector('.notif-panel-list'));
        if (!list) return;
        if (!items.length) {
            list.innerHTML = '<p style="padding:30px 16px; text-align:center; color:var(--text-muted); font-size:13px;">No notifications yet.</p>';
            return;
        }
        list.innerHTML = items.map(n => {
            const body  = n.body  || n.message || '';
            const href  = n.link  || '#';
            const cls   = n.is_read == 0 ? 'notif-item unread' : 'notif-item';
            return `
                <a class="${cls}" href="${escapeHtml(href)}"
                   onclick="Notifications.markRead(event, ${n.id})">
                    <strong>${escapeHtml(n.title)}</strong>
                    ${body ? `<p>${escapeHtml(body)}</p>` : ''}
                    <span class="time">${fmtTime(n.created_at)}</span>
                </a>`;
        }).join('');
    }

    async function markRead(event, id) {
        if (event.currentTarget.getAttribute('href') === '#') event.preventDefault();
        try {
            await fetch('api/notifications.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'mark_read', id })
            });
            fetchNotifications();
        } catch (e) {}
    }
    async function markAllRead() {
        try {
            await fetch('api/notifications.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'mark_read' })
            });
            fetchNotifications();
        } catch (e) {}
    }

    function buildPanel() {
        if (document.getElementById('userNotifPanel')) {
            panel = document.getElementById('userNotifPanel');
            return;
        }
        panel = document.createElement('div');
        panel.id = 'userNotifPanel';
        panel.className = 'notif-panel hidden';
        panel.innerHTML = `
            <div class="notif-panel-head">
                <strong>Notifications</strong>
                <button class="link-btn" onclick="Notifications.markAllRead()">Mark all read</button>
            </div>
            <div id="userNotifList" class="notif-panel-list">
                <p style="padding:20px; text-align:center; color:var(--text-muted);">Loading...</p>
            </div>`;
        document.body.appendChild(panel);
    }

    function togglePanel(e) {
        e.stopPropagation();
        open = !open;
        panel.classList.toggle('hidden', !open);
        if (open) fetchNotifications();
    }

    function init() {
        buildPanel();
        const bell = document.getElementById('userNotifBtn') || document.querySelector('.notif-btn');
        if (bell) bell.addEventListener('click', togglePanel);

        document.addEventListener('click', (e) => {
            if (!open) return;
            if (panel.contains(e.target)) return;
            if (e.target.closest('.notif-btn')) return;
            open = false;
            panel.classList.add('hidden');
        });

        fetchNotifications();
        pollInterval = setInterval(fetchNotifications, POLL_MS);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();

    window.Notifications = { markRead, markAllRead };
})();