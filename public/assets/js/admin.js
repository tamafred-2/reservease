/**
 * Admin Dashboard Logic:
 * Tabbed queue views, real-time decline validation, and atomic approval.
 */
function getAdminLocalDateStr(date = new Date()) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function getAdminLocalTimeSec(date = new Date()) {
    const h = String(date.getHours()).padStart(2, '0');
    const m = String(date.getMinutes()).padStart(2, '0');
    const s = String(date.getSeconds()).padStart(2, '0');
    return `${h}:${m}:${s}`;
}

const AdminApp = {
    currentStatus: 'all',

    async init() {
        await (window.reserveEasePreferencesReady || Promise.resolve());
        this.bindRescheduleForm();
        await this.loadFacilities();
        document.querySelectorAll('.nav-tabs .tab-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                this.currentStatus = btn.getAttribute('data-status') || 'pending';
                document.querySelectorAll('.nav-tabs .tab-btn').forEach((b) => {
                    const active = b === btn;
                    b.classList.toggle('active', active);
                    b.setAttribute('aria-selected', active ? 'true' : 'false');
                });
                this.loadQueue();
            });
        });

        document.getElementById('close-decline-btn').addEventListener('click', () => {
            this.closeDeclineModal();
        });

        document.getElementById('rejection-reason').addEventListener('input', (e) => {
            const countEl = document.getElementById('reason-count');
            if (countEl) countEl.textContent = `${e.target.value.length} / 1000`;
            this.validateDeclineReason(true);
        });

        document.getElementById('decline-form').addEventListener('submit', (e) => {
            this.submitDecline(e);
        });

        await this.loadQueue();
    },

    bindRescheduleForm() {
        document.getElementById('close-reschedule-btn').addEventListener('click', () => {
            document.getElementById('reschedule-modal').classList.remove('open');
        });
        document.getElementById('reschedule-form').addEventListener('submit', async (event) => {
            event.preventDefault();
            const button = document.getElementById('save-reschedule-btn');
            button.disabled = true;
            try {
                const res = await API.post('../api/admin/reschedule.php', {
                    reservation_id: Number(document.getElementById('reschedule-id').value),
                    facility_id: Number(document.getElementById('reschedule-facility').value),
                    reservation_date: document.getElementById('reschedule-date').value,
                    start_time: document.getElementById('reschedule-start').value,
                    end_time: document.getElementById('reschedule-end').value,
                });
                document.getElementById('reschedule-modal').classList.remove('open');
                showToast(res.message, 'success');
                await this.loadQueue();
            } catch (err) {
                showToast(err.message || 'Could not reschedule reservation.', 'error');
            } finally { button.disabled = false; }
        });
    },

    async loadFacilities() {
        try {
            const res = await API.get('../api/facilities/list.php');
            const select = document.getElementById('reschedule-facility');
            (res.data.facilities || []).forEach((facility) => {
                const option = document.createElement('option');
                option.value = String(facility.id);
                option.textContent = `${facility.name} (${facility.room_code})`;
                select.appendChild(option);
            });
        } catch (err) { showToast(err.message || 'Could not load facilities.', 'error'); }
    },

    openRescheduleModal(reservation) {
        document.getElementById('reschedule-id').value = String(reservation.id);
        document.getElementById('reschedule-facility').value = String(reservation.facility_id);
        document.getElementById('reschedule-date').value = reservation.reservation_date;
        document.getElementById('reschedule-date').min = getAdminLocalDateStr();
        document.getElementById('reschedule-start').value = reservation.start_time.slice(0, 5);
        document.getElementById('reschedule-end').value = reservation.end_time.slice(0, 5);
        document.getElementById('reschedule-modal').classList.add('open');
    },

    validateDeclineReason(live = false) {
        const val = document.getElementById('rejection-reason').value.trim();
        const confirmBtn = document.getElementById('confirm-decline-btn');
        if (!val) {
            if (confirmBtn) confirmBtn.disabled = true;
            return setFieldError('rejection-reason', live ? 'Rejection reason is required.' : '');
        }
        if (val.length < 3) {
            if (confirmBtn) confirmBtn.disabled = true;
            return setFieldError('rejection-reason', 'Enter at least 3 characters.');
        }
        if (confirmBtn) confirmBtn.disabled = false;
        return setFieldError('rejection-reason', '');
    },

    async loadQueue() {
        const tbody = document.getElementById('admin-queue-body');

        try {
            const res = await API.get(`../api/admin/pending_list.php?status=${encodeURIComponent(this.currentStatus)}`);
            const { reservations, counts } = res.data;

            const pendingCount = counts.pending ?? 0;
            document.getElementById('stat-pending').textContent = String(pendingCount);
            document.getElementById('stat-approved').textContent = String(counts.approved ?? 0);
            document.getElementById('stat-declined').textContent = String(counts.declined ?? 0);
            document.getElementById('stat-completed').textContent = String(counts.completed ?? 0);
            document.getElementById('stat-cancelled').textContent = String(counts.cancelled ?? 0);
            const tabCount = document.getElementById('tab-pending-count');
            if (tabCount) tabCount.textContent = String(pendingCount);

            tbody.textContent = '';
            if (!reservations || reservations.length === 0) {
                const tr = document.createElement('tr');
                const td = document.createElement('td');
                td.colSpan = 6;
                td.textContent = 'No records found.';
                tr.appendChild(td);
                tbody.appendChild(tr);
                return;
            }

            reservations.forEach((r) => {
                const tr = document.createElement('tr');

                const tdUser = document.createElement('td');
                const uStrong = document.createElement('strong');
                uStrong.textContent = r.requester_name;
                const uSub = document.createElement('div');
                uSub.className = 'facility-meta';
                uSub.textContent = `${r.school_id} • ${r.department || ''}`;
                tdUser.appendChild(uStrong);
                tdUser.appendChild(uSub);

                const tdFac = document.createElement('td');
                const fStrong = document.createElement('strong');
                fStrong.textContent = r.facility_name;
                const fSub = document.createElement('div');
                fSub.className = 'facility-meta';
                fSub.textContent = `${r.building_name} • ${r.room_code}`;
                tdFac.appendChild(fStrong);
                tdFac.appendChild(fSub);

                const tdDate = document.createElement('td');
                tdDate.textContent = `${r.reservation_date} • ${formatTime12h(r.start_time)} – ${formatTime12h(r.end_time)}`;

                const tdPurpose = document.createElement('td');
                tdPurpose.textContent = `${r.purpose} (${r.attendees_count} pax)`;

                const tdStatus = document.createElement('td');
                const badge = document.createElement('span');
                badge.className = `badge badge-${r.status}`;
                badge.textContent = r.status;
                tdStatus.appendChild(badge);

                if (r.reference_code) {
                    const codeDiv = document.createElement('div');
                    codeDiv.className = 'facility-meta';
                    codeDiv.textContent = r.reference_code;
                    tdStatus.appendChild(codeDiv);
                }
                if (r.rejection_reason) {
                    const reasonDiv = document.createElement('div');
                    reasonDiv.className = 'reason-text';
                    reasonDiv.textContent = r.rejection_reason;
                    tdStatus.appendChild(reasonDiv);
                }

                const tdActions = document.createElement('td');
                tdActions.className = 'actions-cell';

                if (r.status === 'pending') {
                    const today = getAdminLocalDateStr();
                    const nowSec = getAdminLocalTimeSec();
                    const isExpired =
                        r.reservation_date < today ||
                        (r.reservation_date === today && r.start_time <= nowSec);

                    const approveBtn = document.createElement('button');
                    approveBtn.type = 'button';
                    approveBtn.className = 'btn btn-primary btn-sm';
                    approveBtn.textContent = isExpired ? 'Expired' : 'Approve';
                    approveBtn.disabled = isExpired;
                    if (isExpired) {
                        approveBtn.title = 'Scheduled time has already passed';
                    } else {
                        approveBtn.addEventListener('click', () => this.approveReservation(r.id, approveBtn));
                    }

                    const declineBtn = document.createElement('button');
                    declineBtn.type = 'button';
                    declineBtn.className = 'btn btn-danger btn-sm';
                    declineBtn.textContent = 'Decline';
                    declineBtn.addEventListener('click', () => this.openDeclineModal(r.id));

                    tdActions.appendChild(approveBtn);
                    tdActions.appendChild(declineBtn);
                } else if (r.status === 'approved') {
                    const today = getAdminLocalDateStr();
                    const nowSec = getAdminLocalTimeSec();
                    const canReschedule = r.reservation_date > today || (r.reservation_date === today && r.start_time > nowSec);
                    const isFinished = r.reservation_date < today || (r.reservation_date === today && r.end_time <= nowSec);
                    const done = document.createElement('button');
                    done.type = 'button';
                    done.className = 'btn btn-secondary btn-sm';
                    done.textContent = isFinished ? 'Mark Complete' : 'Scheduled';
                    done.disabled = !isFinished;
                    if (isFinished) done.addEventListener('click', () => this.completeReservation(r.id, done));
                    tdActions.appendChild(done);
                    if (canReschedule) {
                        const editSchedule = document.createElement('button');
                        editSchedule.type = 'button'; editSchedule.className = 'btn btn-secondary btn-sm'; editSchedule.textContent = 'Reschedule';
                        editSchedule.addEventListener('click', () => this.openRescheduleModal(r));
                        tdActions.appendChild(editSchedule);
                    }
                } else {
                    const done = document.createElement('span');
                    done.className = 'facility-meta';
                    done.textContent = '—';
                    tdActions.appendChild(done);
                }

                tr.appendChild(tdUser);
                tr.appendChild(tdFac);
                tr.appendChild(tdDate);
                tr.appendChild(tdPurpose);
                tr.appendChild(tdStatus);
                tr.appendChild(tdActions);
                tbody.appendChild(tr);
            });
        } catch (err) {
            showToast(err.message || 'Failed to load queue.', 'error');
        }
    },

    async approveReservation(reservationId, btn) {
        btn.disabled = true;
        btn.textContent = 'Approving...';

        try {
            const res = await API.post('../api/admin/approve.php', { reservation_id: reservationId });
            showToast(`Approved • ${res.data.reference_code}`, 'success');
            await this.loadQueue();
        } catch (err) {
            showToast(err.message || 'Approval failed.', 'error');
            btn.disabled = false;
            btn.textContent = 'Approve';
        }
    },

    async completeReservation(reservationId, btn) {
        btn.disabled = true;
        btn.textContent = 'Saving…';
        try {
            const res = await API.post('../api/admin/complete.php', { reservation_id: reservationId });
            showToast(res.message, 'success');
            await this.loadQueue();
        } catch (err) {
            showToast(err.message || 'Could not complete reservation.', 'error');
            btn.disabled = false;
            btn.textContent = 'Mark Complete';
        }
    },

    openDeclineModal(reservationId) {
        document.getElementById('decline-reservation-id').value = String(reservationId);
        document.getElementById('rejection-reason').value = '';
        const countEl = document.getElementById('reason-count');
        if (countEl) countEl.textContent = '0 / 1000';
        setFieldError('rejection-reason', '');
        document.getElementById('confirm-decline-btn').disabled = true;
        document.getElementById('decline-modal').classList.add('open');
        document.getElementById('rejection-reason').focus();
    },

    closeDeclineModal() {
        document.getElementById('decline-modal').classList.remove('open');
    },

    async submitDecline(e) {
        e.preventDefault();

        const reservationId = parseInt(document.getElementById('decline-reservation-id').value, 10);
        const rejectionReason = document.getElementById('rejection-reason').value.trim();
        const btn = document.getElementById('confirm-decline-btn');

        if (!this.validateDeclineReason(true)) {
            return;
        }

        btn.disabled = true;
        btn.textContent = 'Declining...';

        try {
            const res = await API.post('../api/admin/decline.php', {
                reservation_id: reservationId,
                rejection_reason: rejectionReason,
            });
            this.closeDeclineModal();
            showToast(res.message, 'success');
            await this.loadQueue();
        } catch (err) {
            showToast(err.message || 'Failed to decline reservation.', 'error');
        } finally {
            btn.disabled = false;
            btn.textContent = 'Decline Reservation';
        }
    },
};

document.addEventListener('DOMContentLoaded', () => {
    AdminApp.init();
});
