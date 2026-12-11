// ============================================================
// File: assets/js/admin_users_crud.js
// ============================================================
(function () {
    'use strict';

    const CSRF = window.ADMIN_CSRF || '';
    let allUsers = [];        
    let filteredUsers = [];

    function toast(msg, type) {
        const el = document.getElementById('toast') || (() => {
            const t = document.createElement('div');
            t.id = 'toast';
            t.className = 'toast';
            document.body.appendChild(t);
            return t;
        })();
        el.textContent = msg;
        el.className = 'toast show ' + (type || '');
        clearTimeout(el._t);
        el._t = setTimeout(() => { el.className = 'toast ' + (type || ''); }, 3000);
    }

    function escapeHtml(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[c]));
    }

    function fmtDate(s) {
        if (!s) return '—';
        try { return new Date(s.replace(' ', 'T')).toLocaleDateString(); }
        catch (e) { return s; }
    }

    async function api(url, options = {}) {
        options.headers = Object.assign(
            { 'X-CSRF-Token': CSRF, 'Content-Type': 'application/json' },
            options.headers || {}
        );
        if (options.body && typeof options.body !== 'string') {
            options.body = JSON.stringify(options.body);
        }
        const res = await fetch(url, options);
        let data = {};
        try { data = await res.json(); } catch (e) {}
        if (!res.ok || data.success === false) {
            throw new Error(data.message || ('HTTP ' + res.status));
        }
        return data;
    }

    async function loadUsers() {
        const tbody = document.getElementById('usersTableBody');
        if (!tbody) return;
        tbody.innerHTML = '<tr><td colspan="6" class="empty-state">Loading…</td></tr>';

        try {
            // Based on your tree, this is the correct path
            const data = await api('api/admin/users.php'); 
            if (data.success === false) throw new Error(data.message || 'Failed to load users');
            allUsers = Array.isArray(data) ? data : (data.users || []);
            applyFilter();
        } catch (e) {
            tbody.innerHTML = `<tr><td colspan="6" class="empty-state" style="color:#ef4444;">Error: ${escapeHtml(e.message)}</td></tr>`;
        }
    }

    function applyFilter() {
        const q    = (document.getElementById('userSearchInput')?.value || '').toLowerCase().trim();
        const role = document.getElementById('userRoleFilter')?.value || '';

        filteredUsers = allUsers.filter(u => {
            if (role && (u.role || 'user') !== role) return false;
            if (q) {
                const hay = ((u.name || '') + ' ' + (u.email || '')).toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });

        renderTable();
    }

    function renderTable() {
        const tbody = document.getElementById('usersTableBody');
        if (!tbody) return;

        if (!filteredUsers.length) {
            tbody.innerHTML = '<tr><td colspan="6" class="empty-state">No users found.</td></tr>';
            return;
        }

        tbody.innerHTML = filteredUsers.map(u => {
            const role = u.role || 'user';
            const roleBadge = role === 'admin'
                ? '<span class="badge-role admin">Admin</span>'
                : '<span class="badge-role user">User</span>';
            return `
                <tr>
                    <td>#${u.id}</td>
                    <td><strong>${escapeHtml(u.name)}</strong></td>
                    <td>${escapeHtml(u.email)}</td>
                    <td>${roleBadge}</td>
                    <td>${fmtDate(u.created_at)}</td>
                    <td>
                        <div class="actions-cell">
                            <button class="btn-icon edit" title="Edit"
                                onclick='UserCRUD.openEdit(${JSON.stringify({ id: u.id, name: u.name, email: u.email, role: role }).replace(/'/g, "&#39;")})'>
                                <i class="fa-solid fa-pen"></i>
                            </button>
                            <button class="btn-icon delete" title="Delete"
                                onclick="UserCRUD.openDelete(${u.id}, '${escapeHtml(u.name).replace(/'/g, "\\'")}')">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </div>
                    </td>
                </tr>`;
        }).join('');
    }

    function openCreate() {
        document.getElementById('userCreateForm').reset();
        document.getElementById('cuMsg').textContent = '';
        document.getElementById('userCreateModal').classList.remove('hidden');
        setTimeout(() => document.getElementById('cuName').focus(), 100);
    }

    async function submitCreate(e) {
        e.preventDefault();
        const msg = document.getElementById('cuMsg');
        msg.textContent = 'Creating…';
        msg.style.color = '#fff';

        try {
            const data = await api('api/admin/users.php', {
                method: 'POST',
                body: {
                    name:     document.getElementById('cuName').value.trim(),
                    email:    document.getElementById('cuEmail').value.trim(),
                    password: document.getElementById('cuPassword').value,
                    role:     document.getElementById('cuRole').value,
                },
            });
            toast(`User "${data.user.name}" created`, 'success');
            close('userCreateModal');
            await loadUsers();
        } catch (err) {
            msg.textContent = err.message;
            msg.style.color = '#ef4444';
        }
    }

    function openEdit(user) {
        document.getElementById('euId').value = user.id;
        document.getElementById('euName').value = user.name || '';
        document.getElementById('euEmail').value = user.email || '';
        document.getElementById('euRole').value = user.role || 'user';
        document.getElementById('euPassword').value = '';
        document.getElementById('euMsg').textContent = '';
        document.getElementById('userEditModal').classList.remove('hidden');
    }

    async function submitEdit(e) {
        e.preventDefault();
        const msg = document.getElementById('euMsg');
        msg.textContent = 'Saving…';
        msg.style.color = '#fff';

        try {
            await api('api/admin/users.php', {
                method: 'PUT',
                body: {
                    id:       parseInt(document.getElementById('euId').value, 10),
                    name:     document.getElementById('euName').value.trim(),
                    email:    document.getElementById('euEmail').value.trim(),
                    role:     document.getElementById('euRole').value,
                    password: document.getElementById('euPassword').value,
                },
            });
            toast('User updated', 'success');
            close('userEditModal');
            await loadUsers();
        } catch (err) {
            msg.textContent = err.message;
            msg.style.color = '#ef4444';
        }
    }

    function openDelete(id, name) {
        document.getElementById('duText').innerHTML = `
            Are you sure you want to delete <strong>${escapeHtml(name)}</strong>?<br><br>
            <span style="color:#eab308;">If this user owns an ESP32 device, it will be automatically unpaired and become available for someone else to claim.</span><br><br>
            This action <strong style="color:#ef4444;">cannot be undone</strong>.
        `;
        const btn = document.getElementById('duConfirmBtn');
        btn.onclick = () => confirmDelete(id);
        document.getElementById('userDeleteModal').classList.remove('hidden');
    }

    async function confirmDelete(id) {
        const btn = document.getElementById('duConfirmBtn');
        btn.disabled = true;
        btn.textContent = 'Deleting…';

        try {
            const data = await api('api/admin/users.php?id=' + id, { method: 'DELETE' });
            const extra = data.unpaired_devices > 0 ? ` (${data.unpaired_devices} device unpaired)` : '';
            toast('User deleted' + extra, 'success');
            close('userDeleteModal');
            await loadUsers();
        } catch (err) {
            toast(err.message, 'error');
        } finally {
            btn.disabled = false;
            btn.textContent = 'Delete User';
        }
    }

    function close(id) {
        const el = document.getElementById(id);
        if (el) el.classList.add('hidden');
    }

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('.menu-item[data-target="pageAccounts"]').forEach(btn => {
            btn.addEventListener('click', () => setTimeout(loadUsers, 60));
        });
        document.getElementById('userCreateForm')?.addEventListener('submit', submitCreate);
        document.getElementById('userEditForm')?.addEventListener('submit', submitEdit);
        document.getElementById('userSearchInput')?.addEventListener('input', applyFilter);
        document.getElementById('userRoleFilter')?.addEventListener('change', applyFilter);
        document.querySelectorAll('.modal-overlay').forEach(m => {
            m.addEventListener('click', (e) => {
                if (e.target === m) m.classList.add('hidden');
            });
        });
    });

    window.UserCRUD = { openCreate, openEdit, openDelete, close, reload: loadUsers };
})();