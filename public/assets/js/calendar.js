/**
 * Interactive Availability Calendar & Quick Time-Slot Presets.
 */
function getLocalDateStr(date = new Date()) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function getLocalTimeStr(date = new Date()) {
    const h = String(date.getHours()).padStart(2, '0');
    const m = String(date.getMinutes()).padStart(2, '0');
    return `${h}:${m}`;
}

const CalendarView = {
    currentYear: new Date().getFullYear(),
    currentMonth: new Date().getMonth(),
    todayStr: getLocalDateStr(),
    selectedDate: getLocalDateStr(),
    facilityId: null,
    slots: [],
    hours: [],
    blocks: [],
    nextAvailabilityRequest: 0,

    init() {
        document.getElementById('cal-prev').addEventListener('click', () => {
            this.currentMonth -= 1;
            if (this.currentMonth < 0) {
                this.currentMonth = 11;
                this.currentYear -= 1;
            }
            this.loadMonth();
        });

        document.getElementById('cal-next').addEventListener('click', () => {
            this.currentMonth += 1;
            if (this.currentMonth > 11) {
                this.currentMonth = 0;
                this.currentYear += 1;
            }
            this.loadMonth();
        });

        const dateInput = document.getElementById('reservation_date');
        dateInput.value = this.selectedDate;
        dateInput.min = this.todayStr;
        dateInput.addEventListener('change', (e) => {
            if (e.target.value) {
                this.selectedDate = e.target.value;
                const [yStr, mStr] = e.target.value.split('-');
                const targetYear = parseInt(yStr, 10);
                const targetMonth = parseInt(mStr, 10) - 1;
                if (targetYear !== this.currentYear || targetMonth !== this.currentMonth) {
                    this.currentYear = targetYear;
                    this.currentMonth = targetMonth;
                    this.loadMonth();
                    return;
                }
                this.renderCalendar();
                this.renderDaySlots();
            }
        });

        // Quick time-slot preset buttons
        document.querySelectorAll('#preset-row .preset-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                if (btn.disabled) return;
                document.querySelectorAll('#preset-row .preset-btn').forEach((b) => b.classList.remove('active'));
                btn.classList.add('active');
                document.getElementById('start_time').value = btn.getAttribute('data-start');
                document.getElementById('end_time').value = btn.getAttribute('data-end');
                document.getElementById('start_time').dispatchEvent(new Event('input'));
                document.getElementById('end_time').dispatchEvent(new Event('input'));
            });
        });

        // Clear active preset highlight if user edits time inputs manually
        ['start_time', 'end_time'].forEach((id) => {
            document.getElementById(id).addEventListener('input', () => {
                const sVal = document.getElementById('start_time').value;
                const eVal = document.getElementById('end_time').value;
                document.querySelectorAll('#preset-row .preset-btn').forEach((btn) => {
                    const matches =
                        btn.getAttribute('data-start') === sVal &&
                        btn.getAttribute('data-end') === eVal;
                    btn.classList.toggle('active', matches && !btn.disabled);
                });
            });
        });

        this.renderCalendar();
        this.renderDaySlots();
    },

    setFacility(facilityId) {
        this.facilityId = facilityId;
        this.loadMonth();
    },

    getMonthString() {
        const m = String(this.currentMonth + 1).padStart(2, '0');
        return `${this.currentYear}-${m}`;
    },

    async loadMonth() {
        if (!this.facilityId) {
            this.slots = [];
            this.renderCalendar();
            this.renderDaySlots();
            return;
        }

        try {
            const monthStr = this.getMonthString();
            const res = await API.get(
                `../api/facilities/availability.php?facility_id=${encodeURIComponent(this.facilityId)}&month=${encodeURIComponent(monthStr)}`
            );
            this.slots = res.data.slots || [];
            this.hours = res.data.hours || [];
            this.blocks = res.data.blocks || [];
        } catch (err) {
            this.slots = [];
            this.hours = [];
            this.blocks = [];
            showToast(err.message || 'Could not load availability.', 'error');
        }

        this.renderCalendar();
        this.renderDaySlots();
    },

    renderCalendar() {
        const grid = document.getElementById('calendar-grid');
        const monthLabel = document.getElementById('cal-month-label');
        const firstDay = new Date(this.currentYear, this.currentMonth, 1);
        const daysInMonth = new Date(this.currentYear, this.currentMonth + 1, 0).getDate();

        monthLabel.textContent = firstDay.toLocaleDateString('en-US', {
            month: 'long',
            year: 'numeric',
        });

        grid.textContent = '';

        ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].forEach((dayName) => {
            const wd = document.createElement('div');
            wd.className = 'calendar-weekday';
            wd.textContent = dayName;
            grid.appendChild(wd);
        });

        for (let i = 0; i < firstDay.getDay(); i++) {
            const empty = document.createElement('div');
            empty.className = 'calendar-day empty';
            grid.appendChild(empty);
        }

        const monthPrefix = this.getMonthString();

        for (let day = 1; day <= daysInMonth; day++) {
            const dateStr = `${monthPrefix}-${String(day).padStart(2, '0')}`;
            const daySlots = this.slots.filter((s) => s.reservation_date === dateStr);
            const hasApproved = daySlots.some((s) => s.status === 'approved');
            const hasPending = daySlots.some((s) => s.status === 'pending');
            const weekday = new Date(`${dateStr}T12:00:00`).getDay();
            const isWeeklyClosure = this.hours.some((h) => Number(h.weekday) === weekday && Number(h.is_closed) === 1);
            const hasBlock = isWeeklyClosure || this.blocks.some((b) => b.starts_at.slice(0, 10) <= dateStr && b.ends_at.slice(0, 10) >= dateStr);

            const cell = document.createElement('button');
            cell.type = 'button';
            cell.className = 'calendar-day';
            if (dateStr === this.todayStr) cell.classList.add('today');
            if (dateStr === this.selectedDate) cell.classList.add('active');
            if (dateStr < this.todayStr) cell.disabled = true;

            const num = document.createElement('span');
            num.textContent = String(day);
            cell.appendChild(num);

            if (hasApproved || hasPending || hasBlock) {
                const dotRow = document.createElement('span');
                dotRow.className = 'dot-row';
                if (hasApproved) {
                    const d = document.createElement('span');
                    d.className = 'dot dot-approved';
                    dotRow.appendChild(d);
                }
                if (hasPending) {
                    const d = document.createElement('span');
                    d.className = 'dot dot-pending';
                    dotRow.appendChild(d);
                }
                if (hasBlock) {
                    const d = document.createElement('span');
                    d.className = 'dot dot-blocked';
                    dotRow.appendChild(d);
                }
                cell.appendChild(dotRow);
            }

            cell.addEventListener('click', () => {
                this.selectedDate = dateStr;
                const dateEl = document.getElementById('reservation_date');
                dateEl.value = dateStr;
                this.renderCalendar();
                this.renderDaySlots();
                dateEl.dispatchEvent(new Event('change'));
            });

            grid.appendChild(cell);
        }
    },

    renderDaySlots() {
        const container = document.getElementById('day-slots');
        container.textContent = '';

        this.todayStr = getLocalDateStr();
        const nowTime = getLocalTimeStr();
        const isToday = this.selectedDate === this.todayStr;

        const startInput = document.getElementById('start_time');
        if (startInput) {
            startInput.min = isToday ? nowTime : '';
        }

        const daySlots = this.slots.filter((s) => s.reservation_date === this.selectedDate);
        const approvedDaySlots = daySlots.filter((s) => s.status === 'approved');
        const dateWeekday = new Date(`${this.selectedDate}T12:00:00`).getDay();
        const dayHours = this.hours.find((h) => Number(h.weekday) === dateWeekday);

        // Disable presets that overlap approved slots OR are already in the past today
        document.querySelectorAll('#preset-row .preset-btn').forEach((btn) => {
            const pStartShort = btn.getAttribute('data-start');
            const pEndShort = btn.getAttribute('data-end');
            const pStart = pStartShort + ':00';
            const pEnd = pEndShort + ':00';
            const blocked = approvedDaySlots.some(
                (s) => s.start_time < pEnd && s.end_time > pStart
            );
            const outsideHours = dayHours && (Number(dayHours.is_closed) === 1 || pStart < dayHours.opens_at || pEnd > dayHours.closes_at);
            const blockedByClosure = this.blocks.some((b) => {
                const requestedStart = `${this.selectedDate} ${pStart}`;
                const requestedEnd = `${this.selectedDate} ${pEnd}`;
                return b.starts_at < requestedEnd && b.ends_at > requestedStart;
            });
            const inPastToday = isToday && pStartShort <= nowTime;
            btn.disabled = !this.facilityId || blocked || outsideHours || blockedByClosure || inPastToday;
            if (btn.disabled) btn.classList.remove('active');
        });

        if (!this.facilityId || daySlots.length === 0) {
            if (!this.facilityId) return;
        }

        const dayBlocks = this.blocks.filter((b) => b.starts_at.slice(0, 10) <= this.selectedDate && b.ends_at.slice(0, 10) >= this.selectedDate);
        dayBlocks.forEach((block) => {
            const row = document.createElement('div'); row.className = 'slot-item';
            const label = document.createElement('span'); label.textContent = `${block.reason} (${block.starts_at}–${block.ends_at})`;
            const badge = document.createElement('span'); badge.className = 'badge badge-declined'; badge.textContent = 'Unavailable';
            row.append(label, badge); container.appendChild(row);
        });

        if (dayHours && Number(dayHours.is_closed) === 1) {
            const row = document.createElement('div'); row.className = 'slot-item';
            const label = document.createElement('span'); label.textContent = 'Facility closed';
            const badge = document.createElement('span'); badge.className = 'badge badge-declined'; badge.textContent = 'Closed';
            row.append(label, badge); container.appendChild(row);
        }

        if (dayBlocks.length || (dayHours && Number(dayHours.is_closed) === 1)) {
            const afterCandidates = dayBlocks.map((block) => block.ends_at.replace(' ', 'T'));
            if (dayHours && Number(dayHours.is_closed) === 1) afterCandidates.push(`${this.selectedDate}T23:59:00`);
            afterCandidates.sort();
            const after = afterCandidates[afterCandidates.length - 1];
            this.showNextAvailable(after);
        } else {
            this.nextAvailabilityRequest += 1;
        }

        daySlots.forEach((slot) => {
            const row = document.createElement('div');
            row.className = 'slot-item';

            const timeSpan = document.createElement('span');
            timeSpan.textContent = `${formatTime12h(slot.start_time)} – ${formatTime12h(slot.end_time)}`;

            const badge = document.createElement('span');
            badge.className = `badge badge-${slot.status}`;
            badge.textContent = slot.status;

            row.appendChild(timeSpan);
            row.appendChild(badge);
            container.appendChild(row);
        });
    },

    async showNextAvailable(after) {
        if (!this.facilityId || !after) return;
        const requestId = ++this.nextAvailabilityRequest;
        const container = document.getElementById('day-slots');
        try {
            const query = new URLSearchParams({ facility_id: String(this.facilityId), after, minutes: '60' });
            const res = await API.get(`../api/facilities/next_available.php?${query.toString()}`);
            if (requestId !== this.nextAvailabilityRequest || !container) return;
            const row = document.createElement('div'); row.className = 'availability-next';
            if (!res.data.date) {
                row.textContent = 'No free 60-minute window found in the next 90 days.';
            } else {
                const dateLabel = new Date(`${res.data.date}T12:00:00`).toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric' });
                row.textContent = `Available again: ${dateLabel}, ${formatTime12h(res.data.start_time)}–${formatTime12h(res.data.end_time)} (60 min).`;
            }
            container.appendChild(row);
        } catch {
            // Availability still displays the block; the booking API remains the final check.
        }
    },
};
