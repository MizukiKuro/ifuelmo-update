// ============================================================
// File: assets/js/profile.js
// ============================================================
(function () {
    'use strict';
    const CSRF = window.CSRF_USER || document.getElementById('csrfToken')?.value || '';
    let loaded = false;

    async function api(url, options = {}) {
        options.headers = Object.assign(
            { 'X-CSRF-Token': CSRF, 'Content-Type': 'application/json' },
            options.headers || {}
        );
        if (options.body && typeof options.body !== 'string') options.body = JSON.stringify(options.body);
        const res = await fetch(url, options);
        const data = await res.json();
        if (!res.ok || data.success === false) throw new Error(data.message || 'Error');
        return data;
    }

    async function loadProfile() {
        if (loaded) return;
        try {
            const data = await api('api/profile.php');
            document.getElementById('profileName').value = data.user.name || '';
            document.getElementById('profileEmail').value = data.user.email || '';
            loaded = true;
        } catch (e) {
            console.error('loadProfile:', e);
        }
    }

    document.getElementById('profileInfoForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
            await api('api/profile.php', {
                method: 'POST',
                body: {
                    action: 'update_info',
                    name: document.getElementById('profileName').value.trim(),
                    email: document.getElementById('profileEmail').value.trim()
                }
            });
            alert('Profile updated!');
            loaded = false;
        } catch (err) { alert(err.message); }
    });

    document.getElementById('profilePasswordForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
            await api('api/profile.php', {
                method: 'POST',
                body: {
                    action: 'change_password',
                    current_password: document.getElementById('currentPassword').value,
                    new_password: document.getElementById('newPassword').value
                }
            });
            alert('Password updated!');
            e.target.reset();
        } catch (err) { alert(err.message); }
    });

    // Hook into page navigation
    const orig = window.initMapOnDemand;
    document.addEventListener('DOMContentLoaded', () => {
        const menuButtons = document.querySelectorAll('.menu-item[data-target]');
        menuButtons.forEach(btn => {
            if (btn.dataset.target === 'profilePage') {
                btn.addEventListener('click', () => setTimeout(loadProfile, 50));
            }
        });
    });
})();