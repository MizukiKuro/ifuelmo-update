// ============================================================
// File: assets/js/my_requests.js
// ============================================================
(function () {
    'use strict';

    function escapeHtml(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[c]));
    }

    function fmtDate(s) {
        if (!s) return '—';
        try { return new Date(s.replace(' ', 'T')).toLocaleString(); }
        catch (e) { return s; }
    }

    function fmtPrice(p) { return p == null ? '—' : '₱' + Number(p).toFixed(2); }

    async function loadMyRequests() {
        const list = document.getElementById('myRequestsList');
        if (!list) return;
        list.innerHTML = '<p class="empty-state">Loading…</p>';

        try {
            const res = await fetch('price_requests.php', { cache: 'no-store' });
            
            // Check if the server returned an error code (500, 404, etc.)
            if (!res.ok) {
                const text = await res.text();
                throw new Error(`Server Error ${res.status}: ${text.substring(0, 100)}`);
            }

            const data = await res.json();
            if (!data.success) throw new Error(data.message || 'Error');

            if (!data.requests || !data.requests.length) {
                list.innerHTML = `<p class="empty-state" style="padding:40px 20px; text-align:center; color:var(--text-muted); font-size:13px;">
                    You haven't submitted any price suggestions yet.
                </p>`;
                return;
            }

            list.innerHTML = data.requests.map(r => `
                <div class="request-card">
                    <div class="req-head">
                        <div>
                            <strong>${escapeHtml(r.station_name)} · ${escapeHtml(r.fuel_name)}</strong>
                            <div class="req-meta">Submitted ${fmtDate(r.created_at)}</div>
                        </div>
                        <span class="badge badge-${r.status}">${r.status}</span>
                    </div>
                    <div class="req-body">
                        <div>At submission: <span class="req-price">${fmtPrice(r.current_price_at_submit)}</span></div>
                        <div>You suggested: <span class="req-price suggested">${fmtPrice(r.suggested_price)}</span></div>
                    </div>
                    ${r.comment ? `<div class="req-comment">"${escapeHtml(r.comment)}"</div>` : ''}
                    ${r.status === 'declined' && r.decline_reason
                        ? `<div class="req-comment" style="color:#ef4444;">Reason: ${escapeHtml(r.decline_reason)}</div>`
                        : ''}
                    ${r.status === 'approved'
                        ? `<div class="req-comment" style="color:#1fa855;"><i class="fa-solid fa-circle-check"></i> Approved ${fmtDate(r.reviewed_at)}</div>`
                        : ''}
                </div>
            `).join('');
        } catch (e) {
            // Show the exact error on screen so we can debug it!
            list.innerHTML = `<p class="empty-state" style="color:#ef4444; padding:20px; font-weight:bold;">${escapeHtml(e.message)}</p>`;
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('.menu-item[data-target="myRequestsPage"]').forEach(btn => {
            btn.addEventListener('click', () => setTimeout(loadMyRequests, 50));
        });
    });
})();