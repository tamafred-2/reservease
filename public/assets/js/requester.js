/**
 * Requester Dashboard Logic:
 * Tabbed views (Browse Facilities | My Reservations) + Schedule & Book Modal.
 */
const RequesterApp = {
    facilities: [],
    selectedFacility: null,
    editingReservationId: null,
    availabilityHintTimer: null,
    availabilityHintRequest: 0,
    activeReceiptId: null,

    async init() {
        await (window.reserveEasePreferencesReady || Promise.resolve());
        CalendarView.init();
        this.bindEvents();
        await Promise.all([this.loadFacilities(), this.loadMyReservations()]);
    },

    bindEvents() {
        // Tab switching
        document.querySelectorAll('.nav-tabs .tab-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const targetId = btn.getAttribute('data-tab');
                document.querySelectorAll('.nav-tabs .tab-btn').forEach((b) => {
                    const active = b === btn;
                    b.classList.toggle('active', active);
                    b.setAttribute('aria-selected', active ? 'true' : 'false');
                });
                document.querySelectorAll('.view-panel').forEach((panel) => {
                    panel.classList.toggle('active', panel.id === targetId);
                });
            });
        });

        document.getElementById('facility-search').addEventListener('input', () => {
            this.renderFacilityGrid();
        });

        ['filter-building', 'filter-floor', 'filter-type'].forEach((id) => {
            document.getElementById(id).addEventListener('change', () => this.renderFacilityGrid());
        });

        document.getElementById('my-status-filter').addEventListener('change', () => {
            this.loadMyReservations();
        });

        document.getElementById('reservation-form').addEventListener('submit', (e) => {
            this.handleBookingSubmit(e);
        });

        document.getElementById('close-booking-btn').addEventListener('click', () => {
            this.closeBookingModal();
        });

        document.getElementById('close-receipt-btn').addEventListener('click', () => {
            document.getElementById('receipt-modal').classList.remove('open');
        });

        document.getElementById('download-pass-btn').addEventListener('click', () => {
            if (!this.activeReceiptId) return;
            window.location.href = `../api/reservations/download_pass.php?id=${encodeURIComponent(this.activeReceiptId)}`;
        });

        // Real-time input validation listeners
        document.getElementById('reservation_date').addEventListener('change', () => {
            this.validateDate();
            if (document.getElementById('start_time').value || document.getElementById('end_time').value) {
                this.validateTimes();
            }
        });

        ['start_time', 'end_time'].forEach((id) => {
            document.getElementById(id).addEventListener('input', () => this.validateTimes());
            document.getElementById(id).addEventListener('change', () => this.validateTimes());
        });

        document.getElementById('attendees_count').addEventListener('input', () => this.validateAttendees());

        document.getElementById('purpose').addEventListener('input', (e) => {
            const countEl = document.getElementById('purpose-count');
            if (countEl) countEl.textContent = `${e.target.value.length} / 255`;
            this.validatePurpose(false);
        });
    },

    validateDate() {
        const val = document.getElementById('reservation_date').value;
        const todayStr = getLocalDateStr();
        if (!val) return setFieldError('reservation_date', 'Please choose a date.');
        if (val < todayStr) return setFieldError('reservation_date', 'Date cannot be in the past.');
        return setFieldError('reservation_date', '');
    },

    validateTimes(requireFilled = false) {
        const reservationDate = document.getElementById('reservation_date').value;
        const startTime = document.getElementById('start_time').value;
        const endTime = document.getElementById('end_time').value;
        const todayStr = getLocalDateStr();
        const nowTime = getLocalTimeStr();

        let startMsg = '';
        let endMsg = '';
        let suggestAlternative = false;

        if (!startTime) {
            if (requireFilled) startMsg = 'Start time is required.';
        } else if (reservationDate === todayStr && startTime <= nowTime) {
            startMsg = 'That time has already passed. Choose a future time.';
        }

        if (!endTime) {
            if (requireFilled) endMsg = 'End time is required.';
        } else if (startTime && endTime <= startTime) {
            endMsg = 'End time must be after start time.';
        }

        if (!startMsg && !endMsg && startTime && endTime && reservationDate) {
            const startSec = startTime + ':00';
            const endSec = endTime + ':00';
            const hasConflict = CalendarView.slots.some(
                (s) =>
                    s.reservation_date === reservationDate &&
                    s.status === 'approved' &&
                    s.start_time < endSec &&
                    s.end_time > startSec
            );
            if (hasConflict) {
                endMsg = 'Overlaps an approved reservation.';
                suggestAlternative = true;
            }
            const weekday = new Date(`${reservationDate}T12:00:00`).getDay();
            const hours = CalendarView.hours.find((h) => Number(h.weekday) === weekday);
            if (!endMsg && hours && (Number(hours.is_closed) === 1 || startSec < hours.opens_at || endSec > hours.closes_at)) {
                endMsg = Number(hours.is_closed) === 1 ? 'Facility is closed on this weekday.' : 'Choose a time within operating hours.';
                suggestAlternative = true;
            }
            if (!endMsg && CalendarView.blocks.some((b) => `${reservationDate} ${startSec}` < b.ends_at && `${reservationDate} ${endSec}` > b.starts_at)) {
                endMsg = 'Overlaps a facility closure or maintenance window.';
                suggestAlternative = true;
            }
        }

        const okStart = setFieldError('start_time', startMsg);
        const okEnd = setFieldError('end_time', endMsg);
        if (suggestAlternative) this.queueAvailabilityHint(reservationDate, startTime, endTime);
        else this.clearAvailabilityHint();
        return okStart && okEnd;
    },

    clearAvailabilityHint() {
        window.clearTimeout(this.availabilityHintTimer);
        const hint = document.getElementById('availability-hint');
        if (hint) hint.textContent = '';
    },

    queueAvailabilityHint(date, startTime, endTime) {
        const hint = document.getElementById('availability-hint');
        if (!hint || !this.selectedFacility || !date || !endTime || (startTime && endTime <= startTime)) return;
        window.clearTimeout(this.availabilityHintTimer);
        const requestId = ++this.availabilityHintRequest;
        const duration = startTime ? Math.max(15, Math.min(1439, (Number(endTime.slice(0, 2)) * 60 + Number(endTime.slice(3, 5)) - Number(startTime.slice(0, 2)) * 60 - Number(startTime.slice(3, 5))) || 60)) : 60;
        hint.textContent = 'Finding the next available time…';
        this.availabilityHintTimer = window.setTimeout(async () => {
            try {
                const after = `${date}T${endTime}:00`;
                const query = new URLSearchParams({ facility_id: String(this.selectedFacility.id), after, minutes: String(duration) });
                const res = await API.get(`../api/facilities/next_available.php?${query.toString()}`);
                if (requestId !== this.availabilityHintRequest) return;
                if (!res.data.date) {
                    hint.textContent = 'No available time was found in the next 90 days.';
                    return;
                }
                const displayDate = new Date(`${res.data.date}T12:00:00`).toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric' });
                hint.textContent = `Next available ${duration}-minute slot: ${displayDate}, ${formatTime12h(res.data.start_time)}–${formatTime12h(res.data.end_time)}.`;
            } catch {
                if (requestId === this.availabilityHintRequest) hint.textContent = '';
            }
        }, 350);
    },

    validateAttendees() {
        const raw = document.getElementById('attendees_count').value;
        const count = parseInt(raw, 10);
        if (!raw || Number.isNaN(count) || count < 1) {
            return setFieldError('attendees_count', 'Attendees must be at least 1.');
        }
        if (this.selectedFacility && count > this.selectedFacility.capacity) {
            return setFieldError(
                'attendees_count',
                `Exceeds capacity (max ${this.selectedFacility.capacity}).`
            );
        }
        return setFieldError('attendees_count', '');
    },

    validatePurpose(requireFilled = true) {
        const val = document.getElementById('purpose').value.trim();
        if (!val && !requireFilled) return setFieldError('purpose', '');
        if (val.length < 3) return setFieldError('purpose', 'Enter at least 3 characters.');
        return setFieldError('purpose', '');
    },

    async loadFacilities() {
        try {
            const res = await API.get('../api/facilities/list.php');
            this.facilities = res.data.facilities || [];
            this.populateFilters(res.data.buildings || [], this.facilities);
            this.renderFacilityGrid();
        } catch (err) {
            showToast(err.message || 'Failed to load facilities.', 'error');
        }
    },

    populateFilters(buildings, facilities) {
        const bSel = document.getElementById('filter-building');
        buildings.forEach((b) => {
            const opt = document.createElement('option');
            opt.value = String(b.id);
            opt.textContent = b.name;
            bSel.appendChild(opt);
        });

        const floors = [...new Set(facilities.map((f) => f.floor_label))];
        const fSel = document.getElementById('filter-floor');
        floors.forEach((fl) => {
            const opt = document.createElement('option');
            opt.value = fl;
            opt.textContent = fl;
            fSel.appendChild(opt);
        });

        const types = [...new Set(facilities.map((f) => f.facility_type))];
        const tSel = document.getElementById('filter-type');
        types.forEach((tp) => {
            const opt = document.createElement('option');
            opt.value = tp;
            opt.textContent = tp;
            tSel.appendChild(opt);
        });
    },

    renderFacilityGrid() {
        const query = document.getElementById('facility-search').value.trim().toLowerCase();
        const bVal = document.getElementById('filter-building').value;
        const fVal = document.getElementById('filter-floor').value;
        const tVal = document.getElementById('filter-type').value;

        const filtered = this.facilities.filter((f) => {
            if (bVal && String(f.building_id) !== bVal) return false;
            if (fVal && f.floor_label !== fVal) return false;
            if (tVal && f.facility_type !== tVal) return false;
            if (query) {
                const hay = `${f.name} ${f.room_code} ${f.building_name} ${f.facility_type}`.toLowerCase();
                if (!hay.includes(query)) return false;
            }
            return true;
        });

        const container = document.getElementById('facility-grid');
        container.textContent = '';

        if (filtered.length === 0) {
            const p = document.createElement('p');
            p.className = 'facility-meta';
            p.textContent = 'No matching facilities.';
            container.appendChild(p);
            return;
        }

        filtered.forEach((fac) => {
            const card = document.createElement('article');
            card.className = 'facility-card';

            const body = document.createElement('div');

            const top = document.createElement('div');
            top.className = 'facility-top';

            const title = document.createElement('h3');
            title.className = 'facility-title';
            title.textContent = fac.name;

            const tag = document.createElement('span');
            tag.className = 'room-tag';
            tag.textContent = fac.room_code;

            top.appendChild(title);
            top.appendChild(tag);

            const meta = document.createElement('div');
            meta.className = 'facility-meta';
            meta.textContent = `${fac.building_name} • ${fac.floor_label} • ${fac.facility_type}`;

            body.appendChild(top);
            body.appendChild(meta);

            if (fac.description) {
                const desc = document.createElement('p');
                desc.className = 'facility-desc';
                desc.textContent = fac.description;
                body.appendChild(desc);
            }

            const footer = document.createElement('div');
            footer.className = 'facility-footer';

            const cap = document.createElement('span');
            cap.className = 'facility-meta';
            cap.style.marginTop = '0';
            cap.textContent = `Capacity: ${fac.capacity}`;

            const bookBtn = document.createElement('button');
            bookBtn.type = 'button';
            bookBtn.className = 'btn btn-primary btn-sm';
            bookBtn.textContent = 'View Availability';

            footer.appendChild(cap);
            footer.appendChild(bookBtn);

            card.appendChild(body);
            card.appendChild(footer);

            card.addEventListener('click', () => {
                this.openBookingModal(fac);
            });

            container.appendChild(card);
        });
    },

    openBookingModal(fac) {
        this.editingReservationId = null;
        this.clearAvailabilityHint();
        document.getElementById('reservation-form').reset();
        this.selectedFacility = fac;
        document.getElementById('facility_id').value = String(fac.id);
        document.getElementById('booking-modal-title').textContent = `${fac.name} (${fac.room_code})`;
        document.getElementById('booking-modal-sub').textContent =
            `${fac.building_name} • ${fac.floor_label} • ${fac.facility_type} • Max ${fac.capacity} pax`;

        document.getElementById('attendees_count').max = String(fac.capacity);
        document.getElementById('reservation_date').value = CalendarView.selectedDate;
        document.getElementById('purpose-count').textContent = '0 / 255';
        document.querySelectorAll('#preset-row .preset-btn').forEach((button) => button.classList.remove('active'));
        document.getElementById('submit-booking-btn').textContent = 'Request Reservation';
        document.getElementById('submit-booking-btn').disabled = false;

        // Reset previous field errors
        ['reservation_date', 'start_time', 'end_time', 'attendees_count', 'purpose'].forEach((id) => {
            setFieldError(id, '');
        });

        CalendarView.setFacility(fac.id);
        document.getElementById('booking-modal').classList.add('open');
    },

    openEditReservation(reservation) {
        const facility = this.facilities.find((f) => Number(f.id) === Number(reservation.facility_id));
        if (!facility) return showToast('This facility is no longer available.', 'error');
        this.openBookingModal(facility);
        this.editingReservationId = Number(reservation.id);
        const date = reservation.reservation_date;
        CalendarView.selectedDate = date;
        const [year, month] = date.split('-').map(Number);
        CalendarView.currentYear = year;
        CalendarView.currentMonth = month - 1;
        document.getElementById('reservation_date').value = date;
        document.getElementById('start_time').value = reservation.start_time.slice(0, 5);
        document.getElementById('end_time').value = reservation.end_time.slice(0, 5);
        document.getElementById('attendees_count').value = String(reservation.attendees_count);
        document.getElementById('purpose').value = reservation.purpose;
        document.getElementById('purpose-count').textContent = `${reservation.purpose.length} / 255`;
        document.getElementById('submit-booking-btn').textContent = 'Save Changes';
        CalendarView.loadMonth();
    },

    closeBookingModal() {
        document.getElementById('booking-modal').classList.remove('open');
        this.editingReservationId = null;
        document.getElementById('submit-booking-btn').textContent = 'Request Reservation';
    },

    async handleBookingSubmit(e) {
        e.preventDefault();

        const btn = document.getElementById('submit-booking-btn');
        const facilityId = parseInt(document.getElementById('facility_id').value, 10);
        const reservationDate = document.getElementById('reservation_date').value;
        const startTime = document.getElementById('start_time').value;
        const endTime = document.getElementById('end_time').value;
        const attendeesCount = parseInt(document.getElementById('attendees_count').value, 10);
        const purpose = document.getElementById('purpose').value.trim();

        if (!facilityId || !this.selectedFacility) {
            showToast('Please select a facility first.', 'error');
            return;
        }

        const valid =
            this.validateDate() &
            this.validateTimes(true) &
            this.validateAttendees() &
            this.validatePurpose(true);

        if (!valid) {
            showToast('Please fix the highlighted fields.', 'error');
            return;
        }

        const payload = {
            facility_id: facilityId,
            reservation_date: reservationDate,
            start_time: startTime,
            end_time: endTime,
            attendees_count: attendeesCount,
            purpose,
        };

        btn.disabled = true;
        btn.textContent = 'Submitting...';

        try {
            const res = this.editingReservationId
                ? await API.post('../api/reservations/update.php', { ...payload, reservation_id: this.editingReservationId })
                : await API.post('../api/reservations/create.php', payload);
            showToast(res.message, 'success');
            document.getElementById('purpose').value = '';
            const countEl = document.getElementById('purpose-count');
            if (countEl) countEl.textContent = '0 / 255';
            setFieldError('purpose', '');
            document.querySelectorAll('#preset-row .preset-btn').forEach((b) => b.classList.remove('active'));
            this.closeBookingModal();
            await this.loadMyReservations();
            if (this.selectedFacility) CalendarView.loadMonth();
        } catch (err) {
            showToast(err.message || 'Failed to submit reservation.', 'error');
            if (/closed|operating hours|unavailable|overlap|conflict/i.test(err.message || '')) {
                this.queueAvailabilityHint(reservationDate, startTime, endTime);
            }
        } finally {
            btn.disabled = false;
            btn.textContent = this.editingReservationId ? 'Save Changes' : 'Request Reservation';
        }
    },

    async loadMyReservations() {
        const status = document.getElementById('my-status-filter').value;
        const tbody = document.getElementById('my-reservations-body');
        const countBadge = document.getElementById('my-res-count');

        try {
            const query = status ? `?status=${encodeURIComponent(status)}` : '';
            const res = await API.get(`../api/reservations/my_list.php${query}`);
            const rows = res.data.reservations || [];

            if (!status && countBadge) {
                countBadge.textContent = String(rows.length);
            }

            tbody.textContent = '';
            if (rows.length === 0) {
                const tr = document.createElement('tr');
                const td = document.createElement('td');
                td.colSpan = 5;
                td.textContent = 'No reservations yet.';
                tr.appendChild(td);
                tbody.appendChild(tr);
                return;
            }

            rows.forEach((r) => {
                const tr = document.createElement('tr');

                const tdFac = document.createElement('td');
                const facStrong = document.createElement('strong');
                facStrong.textContent = r.facility_name;
                const facSub = document.createElement('div');
                facSub.className = 'facility-meta';
                facSub.textContent = `${r.building_name} • ${r.room_code}`;
                tdFac.appendChild(facStrong);
                tdFac.appendChild(facSub);

                const tdDate = document.createElement('td');
                tdDate.textContent = `${r.reservation_date} • ${formatTime12h(r.start_time)} – ${formatTime12h(r.end_time)}`;

                const tdPurpose = document.createElement('td');
                tdPurpose.textContent = r.purpose;

                const tdStatus = document.createElement('td');
                const badge = document.createElement('span');
                badge.className = `badge badge-${r.status}`;
                badge.textContent = r.status;
                tdStatus.appendChild(badge);

                const tdAction = document.createElement('td');
                const actionGroup = document.createElement('div');
                actionGroup.className = 'reservation-actions';
                if (['approved', 'completed'].includes(r.status) && r.reference_code) {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'btn btn-primary btn-sm';
                    btn.textContent = 'View Pass';
                    btn.addEventListener('click', () => this.openReceipt(r.id));
                    actionGroup.appendChild(btn);
                } else if (r.status === 'declined' && r.rejection_reason) {
                    const reason = document.createElement('div');
                    reason.className = 'reason-text';
                    reason.textContent = r.rejection_reason;
                    actionGroup.appendChild(reason);
                } else {
                    const wait = document.createElement('span');
                    wait.className = 'facility-meta';
                    wait.textContent = '—';
                    actionGroup.appendChild(wait);
                }
                if (r.status === 'pending' || r.status === 'approved') {
                    if (r.status === 'pending') {
                        const edit = document.createElement('button');
                        edit.type = 'button'; edit.className = 'btn btn-secondary btn-sm'; edit.textContent = 'Edit';
                        edit.addEventListener('click', () => this.openEditReservation(r));
                        actionGroup.appendChild(edit);
                    }
                    const cancel = document.createElement('button');
                    cancel.type = 'button'; cancel.className = 'btn btn-danger btn-sm'; cancel.textContent = 'Cancel';
                    cancel.addEventListener('click', () => this.cancelReservation(r.id));
                    actionGroup.appendChild(cancel);
                }
                tdAction.appendChild(actionGroup);

                tr.appendChild(tdFac);
                tr.appendChild(tdDate);
                tr.appendChild(tdPurpose);
                tr.appendChild(tdStatus);
                tr.appendChild(tdAction);
                tbody.appendChild(tr);
            });
        } catch (err) {
            showToast(err.message || 'Could not load reservations.', 'error');
        }
    },

    async openReceipt(reservationId) {
        try {
            const res = await API.get(`../api/reservations/receipt.php?id=${encodeURIComponent(reservationId)}`);
            const r = res.data.receipt;
            this.activeReceiptId = Number(reservationId);
            const box = document.getElementById('receipt-content');
            box.textContent = '';

            const brand = document.createElement('div');
            brand.className = 'receipt-brand';
            const logo = document.createElement('img');
            logo.src = 'assets/images/feu-logo.jpg';
            logo.alt = 'FEU Roosevelt logo';
            const brandName = document.createElement('strong');
            brandName.textContent = 'FEU Roosevelt Marikina · Reservation Pass';
            brand.append(logo, brandName);
            box.appendChild(brand);

            const lines = [
                ['Reference', r.reference_code, true],
                ['Requester', `${r.requester_name} (${r.school_id})`, false],
                ['Facility', `${r.facility_name} (${r.room_code})`, false],
                ['Location', `${r.building_name} — ${r.floor_label}`, false],
                ['Date', r.reservation_date, false],
                ['Time', `${formatTime12h(r.start_time)} – ${formatTime12h(r.end_time)}`, false],
                ['Purpose', r.purpose, false],
                ['Approved By', r.approved_by_name || 'Reservation Office', false],
                ['Verification Code', r.pass_token, true],
            ];

            lines.forEach(([label, value, isCode]) => {
                const p = document.createElement('p');
                p.style.margin = '0.35rem 0';
                const strong = document.createElement('strong');
                strong.textContent = `${label}: `;
                p.appendChild(strong);

                const valSpan = document.createElement('span');
                if (isCode) valSpan.className = 'receipt-code';
                valSpan.textContent = value;
                p.appendChild(valSpan);
                box.appendChild(p);
            });

            document.getElementById('receipt-modal').classList.add('open');
        } catch (err) {
            showToast(err.message || 'Could not load pass.', 'error');
        }
    },

    async cancelReservation(reservationId) {
        if (!window.confirm('Cancel this reservation?')) return;
        try {
            const res = await API.post('../api/reservations/cancel.php', { reservation_id: Number(reservationId) });
            showToast(res.message, 'success');
            await this.loadMyReservations();
            if (this.selectedFacility) CalendarView.loadMonth();
        } catch (err) {
            showToast(err.message || 'Could not cancel reservation.', 'error');
        }
    },
};

document.addEventListener('DOMContentLoaded', () => {
    RequesterApp.init();
});
