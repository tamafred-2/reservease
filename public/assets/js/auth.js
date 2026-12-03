/**
 * Shared UI helpers, toast notifications, modal shortcuts, and auth handlers.
 */
function showToast(message, type = 'success') {
    const container = document.getElementById('toast-container');
    if (!container) {
        showAlert('login-alert', message, type);
        return;
    }

    const toast = document.createElement('div');
    toast.className = `toast ${type === 'error' ? 'toast-error' : 'toast-success'}`;

    const text = document.createElement('span');
    text.textContent = message;
    toast.appendChild(text);

    container.appendChild(toast);

    setTimeout(() => {
        toast.remove();
    }, 3600);
}

function showAlert(elementId, message, type = 'error') {
    const el = document.getElementById(elementId);
    if (!el) return;
    el.textContent = message;
    el.className = `alert show ${type === 'success' ? 'alert-success' : 'alert-error'}`;
}

function clearAlert(elementId) {
    const el = document.getElementById(elementId);
    if (!el) return;
    el.textContent = '';
    el.className = 'alert';
}

function setFieldError(inputId, message) {
    const input = document.getElementById(inputId);
    const err = document.getElementById(`err-${inputId}`);
    if (input) input.classList.toggle('is-invalid', Boolean(message));
    if (err) {
        err.textContent = message || '';
        err.classList.toggle('show', Boolean(message));
    }
    return !message;
}

function formatTime12h(timeStr) {
    if (!timeStr) return '';
    const [hStr, mStr] = timeStr.split(':');
    const pref = localStorage.getItem('reservease_time_format') || '12h';
    if (pref === '24h') {
        return `${hStr.padStart(2, '0')}:${mStr}`;
    }
    let h = parseInt(hStr, 10);
    const suffix = h >= 12 ? 'PM' : 'AM';
    h = h % 12 || 12;
    return `${h}:${mStr} ${suffix}`;
}

window.reserveEasePreferencesReady = (async () => {
    if (!document.getElementById('user-menu-trigger')) return null;
    try {
        const res = await API.get('../api/auth/preferences.php');
        localStorage.setItem('reservease_time_format', res.data.time_format);
        localStorage.setItem('reservease_density', res.data.table_density);
        document.body.classList.toggle('compact-mode', res.data.table_density === 'compact');
        return res.data;
    } catch {
        return null;
    }
})();

document.addEventListener('DOMContentLoaded', () => {
    [['user-avatar-image', 'user-avatar-initials'], ['profile-avatar-image', 'profile-avatar-lg']].forEach(([imageId, fallbackId]) => {
        const image = document.getElementById(imageId);
        const fallback = document.getElementById(fallbackId);
        if (!image || !fallback) return;
        image.addEventListener('error', () => { image.hidden = true; fallback.hidden = false; });
        image.addEventListener('load', () => { image.hidden = false; fallback.hidden = true; });
        if (image.complete && image.src) {
            const loaded = image.naturalWidth > 0;
            image.hidden = !loaded;
            fallback.hidden = loaded;
        }
    });

    if ((localStorage.getItem('reservease_density') || 'comfortable') === 'compact') {
        document.body.classList.add('compact-mode');
    }
    const loginForm = document.getElementById('login-form');
    if (loginForm) {
        loginForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            clearAlert('login-alert');

            const btn = document.getElementById('login-btn');
            const identifier = document.getElementById('identifier').value.trim();
            const password = document.getElementById('password').value;

            if (!identifier || !password) {
                showAlert('login-alert', 'Enter your username and password.');
                return;
            }

            btn.disabled = true;
            btn.textContent = 'Signing in...';

            try {
                const res = await API.post('../api/auth/login.php', { identifier, password });
                window.location.href = res.data.redirect;
            } catch (err) {
                showAlert('login-alert', err.message || 'Login failed.');
                btn.disabled = false;
                btn.textContent = 'Sign In';
            }
        });
    }

    const logoutBtn = document.getElementById('logout-btn');
    if (logoutBtn) {
        logoutBtn.addEventListener('click', async () => {
            logoutBtn.disabled = true;
            try {
                const res = await API.post('../api/auth/logout.php', {});
                window.location.href = res.data.redirect || 'index.php';
            } catch {
                window.location.href = 'index.php';
            }
        });
    }

    // Close modals on backdrop click or Escape key
    document.querySelectorAll('.modal-backdrop').forEach((backdrop) => {
        backdrop.addEventListener('click', (e) => {
            if (e.target === backdrop) {
                backdrop.classList.remove('open');
            }
        });
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            document.querySelectorAll('.modal-backdrop.open').forEach((m) => m.classList.remove('open'));
            closeUserDropdown();
        }
    });

    // User profile dropdown
    const menuTrigger = document.getElementById('user-menu-trigger');
    const dropdown = document.getElementById('user-dropdown');
    const notificationTrigger = document.getElementById('notification-trigger');
    const notificationDropdown = document.getElementById('notification-dropdown');

    async function loadNotifications() {
        const list = document.getElementById('notification-list');
        if (!list) return;
        try {
            const res = await API.get('../api/auth/notifications.php');
            const { items = [], unread_count = 0 } = res.data;
            const count = document.getElementById('notification-count');
            if (count) {
                count.textContent = unread_count > 99 ? '99+' : String(unread_count);
                count.hidden = unread_count === 0;
            }
            list.textContent = '';
            if (!items.length) {
                const empty = document.createElement('p');
                empty.className = 'facility-meta';
                empty.textContent = 'You have no notifications.';
                list.appendChild(empty);
                return;
            }
            items.forEach((item) => {
                const link = document.createElement('a');
                link.className = `notification-item${item.read_at ? '' : ' unread'}`;
                link.href = item.link || '#';
                const title = document.createElement('strong');
                title.textContent = item.title;
                const message = document.createElement('span');
                message.textContent = item.message;
                const time = document.createElement('time');
                time.textContent = item.created_at;
                link.append(title, message, time);
                link.addEventListener('click', async (event) => {
                    event.preventDefault();
                    if (!item.read_at) {
                        await API.post('../api/auth/notifications.php', { id: Number(item.id) });
                    }
                    if (item.link) window.location.href = item.link;
                    else await loadNotifications();
                });
                list.appendChild(link);
            });
        } catch {
            list.textContent = '';
            const error = document.createElement('p');
            error.className = 'facility-meta';
            error.textContent = 'Unable to load notifications.';
            list.appendChild(error);
        }
    }

    function closeUserDropdown() {
        if (dropdown) dropdown.classList.remove('open');
        if (menuTrigger) menuTrigger.setAttribute('aria-expanded', 'false');
        if (notificationDropdown) notificationDropdown.classList.remove('open');
        if (notificationTrigger) notificationTrigger.setAttribute('aria-expanded', 'false');
    }

    if (menuTrigger && dropdown) {
        menuTrigger.addEventListener('click', (e) => {
            e.stopPropagation();
            const isOpen = dropdown.classList.toggle('open');
            menuTrigger.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });

        document.addEventListener('click', (e) => {
            if (!dropdown.contains(e.target) && !menuTrigger.contains(e.target)) {
                closeUserDropdown();
            }
        });
    }

    if (notificationTrigger && notificationDropdown) {
        notificationTrigger.addEventListener('click', (e) => {
            e.stopPropagation();
            const open = notificationDropdown.classList.toggle('open');
            notificationTrigger.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) loadNotifications();
        });
        notificationDropdown.addEventListener('click', (e) => e.stopPropagation());
        document.addEventListener('click', () => {
            notificationDropdown.classList.remove('open');
            notificationTrigger.setAttribute('aria-expanded', 'false');
        });
        document.getElementById('mark-notifications-read')?.addEventListener('click', async () => {
            await API.post('../api/auth/notifications.php', {});
            await loadNotifications();
        });
        loadNotifications();
    }

    // Real-time password validation & submit on account.php
    const passwordForm = document.getElementById('password-form');
    if (passwordForm) {
        const curEl = document.getElementById('current_password');
        const newEl = document.getElementById('new_password');
        const confEl = document.getElementById('confirm_password');

        function validatePasswordFields(requireAll = false) {
            const cur = curEl.value;
            const nw = newEl.value;
            const conf = confEl.value;

            let curMsg = '';
            let newMsg = '';
            let confMsg = '';

            if (!cur && requireAll) {
                curMsg = 'Current password is required.';
            }

            if (!nw) {
                if (requireAll) newMsg = 'New password is required.';
            } else if (nw.length < 8) {
                newMsg = 'Must be at least 8 characters.';
            } else if (cur && nw === cur) {
                newMsg = 'New password must differ from current password.';
            }

            if (!conf) {
                if (requireAll) confMsg = 'Please confirm your new password.';
            } else if (nw && conf !== nw) {
                confMsg = 'Passwords do not match.';
            }

            const ok1 = setFieldError('current_password', curMsg);
            const ok2 = setFieldError('new_password', newMsg);
            const ok3 = setFieldError('confirm_password', confMsg);
            return ok1 && ok2 && ok3;
        }

        [curEl, newEl, confEl].forEach((el) => {
            el.addEventListener('input', () => validatePasswordFields(false));
        });

        passwordForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!validatePasswordFields(true)) return;

            const saveBtn = document.getElementById('save-password-btn');
            saveBtn.disabled = true;
            saveBtn.textContent = 'Updating...';

            try {
                const res = await API.post('../api/auth/change_password.php', {
                    current_password: curEl.value,
                    new_password: newEl.value,
                    confirm_password: confEl.value,
                });
                showToast(res.message, 'success');
                passwordForm.reset();
                ['current_password', 'new_password', 'confirm_password'].forEach((id) => setFieldError(id, ''));
                if (typeof SettingsApp !== 'undefined' && SettingsApp.loadLogs) {
                    SettingsApp.loadLogs();
                }
            } catch (err) {
                showToast(err.message || 'Could not update password.', 'error');
            } finally {
                saveBtn.disabled = false;
                saveBtn.textContent = 'Update Password';
            }
        });
    }
});
