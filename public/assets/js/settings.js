/**
 * Settings Page Logic:
 * Editable Profile, Security Logs, Activities, and Display Preferences.
 */
const SettingsApp = {
    avatarPreviewUrl: null,
    isVercelDeployment: false,
    async init() {
        await (window.reserveEasePreferencesReady || Promise.resolve());
        this.bindTabs();
        this.bindProfileForm();
        this.bindAvatarUpload();
        this.bindPreferences();
        this.bindActivityDetails();
        await this.loadLogs();
    },

    bindTabs() {
        document.querySelectorAll('[data-settings-tab]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const targetId = btn.getAttribute('data-settings-tab');
                document.querySelectorAll('[data-settings-tab]').forEach((b) => {
                    const active = b === btn;
                    b.classList.toggle('active', active);
                    b.setAttribute('aria-selected', active ? 'true' : 'false');
                });
                document.querySelectorAll('.view-panel').forEach((panel) => {
                    panel.classList.toggle('active', panel.id === targetId);
                });
            });
        });
    },

    bindProfileForm() {
        const form = document.getElementById('profile-form');
        if (!form) return;

        const firstEl = document.getElementById('first_name');
        const midEl = document.getElementById('middle_name');
        const lastEl = document.getElementById('last_name');
        const deptEl = document.getElementById('department');

        function validateProfile() {
            const okFirst = setFieldError(
                'first_name',
                firstEl.value.trim() ? '' : 'First name is required.'
            );
            const okLast = setFieldError(
                'last_name',
                lastEl.value.trim() ? '' : 'Last name is required.'
            );
            return okFirst && okLast;
        }

        [firstEl, lastEl].forEach((el) => el.addEventListener('input', validateProfile));

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!validateProfile()) return;

            const btn = document.getElementById('save-profile-btn');
            btn.disabled = true;
            btn.textContent = 'Saving...';

            try {
                const res = await API.post('../api/auth/update_profile.php', {
                    first_name: firstEl.value.trim(),
                    middle_name: midEl.value.trim(),
                    last_name: lastEl.value.trim(),
                    department: deptEl.value.trim(),
                });

                const { full_name } = res.data;
                const initials = full_name
                    .split(/\s+/)
                    .filter(Boolean)
                    .slice(0, 2)
                    .map((p) => p[0].toUpperCase())
                    .join('') || 'U';

                const displayEl = document.getElementById('profile-display-name');
                const lgAvatar = document.getElementById('profile-avatar-lg');
                const topName = document.querySelector('.user-trigger-name');
                const topAvatar = document.querySelector('.user-trigger .avatar-circle');
                const dropName = document.getElementById('dropdown-user-name');

                if (displayEl) displayEl.textContent = full_name;
                if (lgAvatar) lgAvatar.textContent = initials;
                if (topName) topName.textContent = full_name;
                if (topAvatar) topAvatar.textContent = initials;
                if (dropName) dropName.textContent = full_name;

                showToast(res.message, 'success');
                await this.loadLogs();
            } catch (err) {
                showToast(err.message || 'Could not update profile.', 'error');
            } finally {
                btn.disabled = false;
                btn.textContent = 'Save Changes';
            }
        });
    },

    bindAvatarUpload() {
        const form = document.getElementById('avatar-upload-form');
        const input = document.getElementById('profile-picture-input');
        if (!form || !input) return;

        input.addEventListener('change', () => {
            const file = input.files?.[0];
            if (!file) return;
            if (!['image/jpeg', 'image/png'].includes(file.type) || file.size > 5 * 1024 * 1024) {
                input.value = '';
                showToast('Choose a JPG or PNG image no larger than 5 MB.', 'error');
                return;
            }
            const preview = document.getElementById('profile-avatar-image');
            const initials = document.getElementById('profile-avatar-lg');
            if (preview && initials) {
                if (this.avatarPreviewUrl) URL.revokeObjectURL(this.avatarPreviewUrl);
                this.avatarPreviewUrl = URL.createObjectURL(file);
                preview.src = this.avatarPreviewUrl;
                preview.hidden = false;
                initials.hidden = true;
            }
        });

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const file = input.files?.[0];
            if (!file) return showToast('Choose a JPG or PNG image first.', 'error');
            if (!['image/jpeg', 'image/png'].includes(file.type) || file.size > 5 * 1024 * 1024) {
                return showToast('Choose a JPG or PNG image no larger than 5 MB.', 'error');
            }
            const button = document.getElementById('avatar-upload-btn');
            button.disabled = true;
            button.textContent = 'Uploading…';
            try {
                const body = new FormData();
                body.append('profile_picture', file);
                const res = await API.upload('../api/auth/upload_avatar.php', body);
                showToast(res.message, 'success');
                const version = Date.now();
                [document.getElementById('profile-avatar-image'), document.getElementById('user-avatar-image')].forEach((image) => {
                    if (image) { image.src = `../api/auth/avatar.php?v=${version}`; image.hidden = false; }
                });
                document.getElementById('profile-avatar-lg').hidden = true;
                document.getElementById('user-avatar-initials').hidden = true;
                if (this.avatarPreviewUrl) URL.revokeObjectURL(this.avatarPreviewUrl);
                this.avatarPreviewUrl = null;
                input.value = '';
            } catch (err) {
                showToast(err.message || 'Could not upload the profile picture.', 'error');
            } finally {
                button.disabled = false;
                button.textContent = 'Upload Picture';
            }
        });
    },

    async loadLogs() {
        try {
            const res = await API.get('../api/auth/logs.php');
            this.isVercelDeployment = Boolean(res.data.is_vercel_deployment);
            this.renderLogList('security-logs-list', res.data.security_logs || [], 'No security events recorded yet.');
            this.renderLogList('activity-logs-list', res.data.activity_logs || [], 'No recent activities recorded yet.');
        } catch {
            this.renderLogList('security-logs-list', [], 'Unable to load security logs.');
            this.renderLogList('activity-logs-list', [], 'Unable to load activities.');
        }
    },

    renderLogList(containerId, items, emptyText) {
        const container = document.getElementById(containerId);
        if (!container) return;
        container.textContent = '';

        if (items.length === 0) {
            const p = document.createElement('p');
            p.className = 'facility-meta';
            p.textContent = emptyText;
            container.appendChild(p);
            return;
        }

        items.forEach((item) => {
            const row = document.createElement('div');
            row.className = 'log-item';

            const left = document.createElement('div');
            const title = document.createElement('strong');
            title.textContent = item.action;
            left.appendChild(title);

            if (item.details) {
                const det = document.createElement('div');
                det.className = 'facility-meta';
                det.textContent = item.details;
                left.appendChild(det);
            }

            const right = document.createElement('div');
            right.className = 'log-meta';
            const dt = document.createElement('div');
            dt.textContent = item.created_at;
            right.appendChild(dt);
            if (item.ip_address) {
                const ip = document.createElement('div');
                ip.textContent = this.displayIpAddress(item.ip_address);
                right.appendChild(ip);
            }

            if (containerId === 'activity-logs-list') {
                const detailButton = document.createElement('button');
                detailButton.type = 'button';
                detailButton.className = 'text-button activity-detail-button';
                detailButton.textContent = 'View details';
                detailButton.setAttribute('aria-label', `View details for ${item.action}`);
                detailButton.addEventListener('click', () => this.openActivityDetails(item));
                left.appendChild(detailButton);
            }

            row.appendChild(left);
            row.appendChild(right);
            container.appendChild(row);
        });
    },

    displayIpAddress(address) {
        if (this.isLoopbackAddress(address)) {
            return this.isVercelDeployment ? 'Unavailable (server loopback)' : 'Local device (localhost)';
        }
        return address;
    },

    isLoopbackAddress(address) {
        return ['::1', '127.0.0.1', '::ffff:127.0.0.1'].includes(String(address || '').toLowerCase());
    },

    bindActivityDetails() {
        const modal = document.getElementById('activity-detail-modal');
        const close = document.getElementById('close-activity-detail-btn');
        if (!modal || !close) return;
        close.addEventListener('click', () => this.closeActivityDetails());
        modal.addEventListener('click', (event) => {
            if (event.target === modal) this.closeActivityDetails();
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && modal.classList.contains('open')) this.closeActivityDetails();
        });
    },

    openActivityDetails(item) {
        const modal = document.getElementById('activity-detail-modal');
        const content = document.getElementById('activity-detail-content');
        if (!modal || !content) return;
        content.textContent = '';
        const values = [
            ['Activity', item.action || 'Activity'],
            ['Details', item.details || 'No additional details were recorded.'],
            ['When', this.formatActivityTimestamp(item.created_at)],
            ['Connection address', item.ip_address ? this.displayIpAddress(item.ip_address) : 'Not recorded'],
            ...(this.isLoopbackAddress(item.ip_address)
                ? [['Address note', this.isVercelDeployment
                    ? 'This older activity recorded the deployment server loopback instead of the visitor address. New Vercel activity uses the forwarded client address when Vercel provides it.'
                    : 'This is the local loopback address. It means the request came from this computer while using the local development server.']]
                : []),
            ...(item.rejection_reason ? [['Decline reason', item.rejection_reason]] : []),
            ...(item.reviewed_by_name ? [['Reviewed by', item.reviewed_by_name]] : []),
        ];
        values.forEach(([label, value]) => {
            const row = document.createElement('div');
            row.className = 'activity-detail-row';
            const key = document.createElement('strong');
            key.textContent = label;
            const text = document.createElement('p');
            text.textContent = value;
            row.append(key, text);
            content.appendChild(row);
        });
        modal.classList.add('open');
        modal.setAttribute('aria-hidden', 'false');
        document.getElementById('close-activity-detail-btn').focus();
    },

    closeActivityDetails() {
        const modal = document.getElementById('activity-detail-modal');
        if (!modal) return;
        modal.classList.remove('open');
        modal.setAttribute('aria-hidden', 'true');
    },

    formatActivityTimestamp(value) {
        if (!value) return 'Unknown time';
        const parsed = new Date(String(value).replace(' ', 'T'));
        return Number.isNaN(parsed.getTime()) ? String(value) : parsed.toLocaleString();
    },

    bindPreferences() {
        const timeSel = document.getElementById('pref-time-format');
        const densitySel = document.getElementById('pref-density');

        if (timeSel) {
            timeSel.value = localStorage.getItem('reservease_time_format') || '12h';
            timeSel.addEventListener('change', () => {
                this.savePreferences(timeSel.value, densitySel?.value || 'comfortable');
            });
        }

        if (densitySel) {
            densitySel.value = localStorage.getItem('reservease_density') || 'comfortable';
            densitySel.addEventListener('change', () => {
                document.body.classList.toggle('compact-mode', densitySel.value === 'compact');
                this.savePreferences(timeSel?.value || '12h', densitySel.value);
            });
        }
    },

    async savePreferences(timeFormat, density) {
        try {
            const res = await API.post('../api/auth/preferences.php', { time_format: timeFormat, table_density: density });
            localStorage.setItem('reservease_time_format', res.data.time_format);
            localStorage.setItem('reservease_density', res.data.table_density);
            showToast(res.message, 'success');
        } catch (err) {
            showToast(err.message || 'Could not save preferences.', 'error');
        }
    },
};

document.addEventListener('DOMContentLoaded', () => {
    SettingsApp.init();
});
