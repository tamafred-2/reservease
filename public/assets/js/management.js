const ManagementApp = {
    data: { buildings: [], facilities: [], users: [], hours: [], blocks: [] },
    weekdays: ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],

    async init() {
        this.bindForms();
        await this.load();
    },

    async load() {
        try {
            const res = await API.get('../api/admin/management.php');
            this.data = res.data;
            this.render();
        } catch (err) {
            showToast(err.message || 'Could not load admin tools.', 'error');
        }
    },

    bindForms() {
        document.querySelectorAll('[data-management-tab]').forEach((tab) => {
            tab.addEventListener('click', () => {
                const target = tab.getAttribute('data-management-tab');
                document.querySelectorAll('[data-management-tab]').forEach((item) => {
                    const active = item === tab;
                    item.classList.toggle('active', active);
                    item.setAttribute('aria-selected', active ? 'true' : 'false');
                });
                document.querySelectorAll('.management-panel').forEach((panel) => {
                    panel.classList.toggle('active', panel.id === target);
                });
            });
        });
        document.getElementById('building-form').addEventListener('submit', (e) => this.submitForm(e, 'save_building'));
        document.getElementById('facility-form').addEventListener('submit', (e) => this.submitForm(e, 'save_facility'));
        document.getElementById('user-form').addEventListener('submit', (e) => this.submitUser(e));
        document.getElementById('hours-form').addEventListener('submit', (e) => this.submitForm(e, 'save_hours'));
        document.getElementById('block-form').addEventListener('submit', (e) => this.submitBlock(e));
        const hoursForm = document.getElementById('hours-form');
        hoursForm.elements.closed.addEventListener('change', () => { if (hoursForm.elements.closed.checked) hoursForm.elements.unrestricted.checked = false; });
        hoursForm.elements.unrestricted.addEventListener('change', () => { if (hoursForm.elements.unrestricted.checked) hoursForm.elements.closed.checked = false; });
        document.getElementById('hours-facility').addEventListener('change', () => this.populateHoursForm());
        document.getElementById('hours-weekday').addEventListener('change', () => this.populateHoursForm());
        document.getElementById('block-start').min = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16);
        document.getElementById('block-start').addEventListener('change', (event) => {
            document.getElementById('block-end').min = event.target.value;
        });
        document.getElementById('facility-form').addEventListener('reset', () => setTimeout(() => {
            document.querySelector('#facility-form [name="id"]').value = '';
        }, 0));
    },

    formValues(form, action) {
        const values = Object.fromEntries(new FormData(form).entries());
        values.action = action;
        if (form.id === 'hours-form') {
            values.closed = form.elements.closed.checked;
            values.unrestricted = form.elements.unrestricted.checked;
        }
        return values;
    },

    async submitForm(event, action) {
        event.preventDefault();
        const form = event.currentTarget;
        const button = form.querySelector('button[type="submit"]');
        const oldLabel = button.textContent;
        button.disabled = true;
        button.textContent = 'Saving…';
        let saved = false;
        try {
            const res = await API.post('../api/admin/management.php', this.formValues(form, action));
            showToast(res.message, 'success');
            form.reset();
            await this.load();
            saved = true;
        } catch (err) {
            showToast(err.message || 'Could not save changes.', 'error');
        } finally {
            button.disabled = false;
            button.textContent = oldLabel;
        }
        return saved;
    },

    async submitUser(event) {
        const form = event.currentTarget;
        const id = form.elements.id.value;
        const action = id ? 'save_user' : 'create_user';
        const saved = await this.submitForm(event, action);
        if (saved) {
            form.elements.id.value = '';
            form.querySelector('button[type="submit"]').textContent = 'Create Account & Send Setup Link';
        }
    },

    async submitBlock(event) {
        const start = document.getElementById('block-start').value;
        const end = document.getElementById('block-end').value;
        if (!start || !end || new Date(start) <= new Date() || end <= start) {
            event.preventDefault();
            showToast('Choose a future start time and an end time after it.', 'error');
            return;
        }
        await this.submitForm(event, 'create_block');
    },

    button(label, className, onClick) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = className;
        button.textContent = label;
        button.addEventListener('click', onClick);
        return button;
    },

    async action(payload) {
        try {
            const res = await API.post('../api/admin/management.php', payload);
            showToast(res.message, 'success');
            await this.load();
        } catch (err) {
            showToast(err.message || 'Could not complete action.', 'error');
        }
    },

    render() {
        this.renderBuildings();
        this.renderFacilities();
        this.renderUsers();
        this.renderHours();
        this.renderBlocks();
        this.populateFacilitySelects();
        this.populateHoursForm();
        const buildingSelect = document.getElementById('facility-building');
        const current = buildingSelect.value;
        buildingSelect.textContent = '';
        this.data.buildings.forEach((building) => {
            const option = document.createElement('option');
            option.value = String(building.id);
            option.textContent = `${building.name} (${building.code})`;
            buildingSelect.appendChild(option);
        });
        if (current) buildingSelect.value = current;
    },

    renderBuildings() {
        const list = document.getElementById('building-list');
        list.textContent = '';
        this.data.buildings.forEach((b) => {
            const row = document.createElement('div');
            row.className = 'management-row';
            const text = document.createElement('span');
            text.textContent = `${b.name} (${b.code})${b.description ? ` — ${b.description}` : ''}`;
            const edit = this.button('Edit', 'btn btn-secondary btn-sm', () => {
                const form = document.getElementById('building-form');
                form.elements.id.value = b.id;
                form.elements.name.value = b.name;
                form.elements.code.value = b.code;
                form.elements.description.value = b.description || '';
                form.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
            row.append(text, edit);
            list.appendChild(row);
        });
    },

    renderFacilities() {
        const body = document.getElementById('facility-list');
        body.textContent = '';
        this.data.facilities.forEach((f) => {
            const row = document.createElement('tr');
            const name = document.createElement('td'); name.textContent = `${f.name} (${f.room_code})`;
            const location = document.createElement('td'); location.textContent = `${f.building_name} · ${f.floor_label} · ${f.facility_type}`;
            const capacity = document.createElement('td'); capacity.textContent = String(f.capacity);
            const state = document.createElement('td'); state.textContent = Number(f.is_active) ? 'Active' : 'Inactive';
            const actions = document.createElement('td'); actions.className = 'actions-cell';
            actions.appendChild(this.button('Edit', 'btn btn-secondary btn-sm', () => this.editFacility(f)));
            actions.appendChild(this.button(Number(f.is_active) ? 'Deactivate' : 'Activate', 'btn btn-secondary btn-sm', () => this.action({ action: 'set_facility_active', id: Number(f.id), is_active: Number(f.is_active) ? 0 : 1 })));
            row.append(name, location, capacity, state, actions);
            body.appendChild(row);
        });
    },

    editFacility(f) {
        const form = document.getElementById('facility-form');
        Object.entries({ id: f.id, building_id: f.building_id, floor_label: f.floor_label, facility_type: f.facility_type, name: f.name, room_code: f.room_code, capacity: f.capacity, description: f.description || '' }).forEach(([key, value]) => { form.elements[key].value = value; });
        form.scrollIntoView({ behavior: 'smooth', block: 'center' });
    },

    renderUsers() {
        const body = document.getElementById('user-list');
        body.textContent = '';
        this.data.users.forEach((u) => {
            const row = document.createElement('tr');
            [u.full_name, u.username || '', u.school_id, u.email, u.role, Number(u.is_active) ? 'Active' : 'Inactive'].forEach((value) => {
                const cell = document.createElement('td'); cell.textContent = value || ''; row.appendChild(cell);
            });
            const actions = document.createElement('td');
            actions.className = 'actions-cell';
            actions.appendChild(this.button('Edit', 'btn btn-secondary btn-sm', () => this.editUser(u)));
            actions.appendChild(this.button(Number(u.is_active) ? 'Deactivate' : 'Activate', 'btn btn-secondary btn-sm', () => this.action({ action: 'set_user_active', id: Number(u.id), is_active: Number(u.is_active) ? 0 : 1 })));
            row.appendChild(actions);
            body.appendChild(row);
        });
    },

    editUser(user) {
        const form = document.getElementById('user-form');
        form.elements.id.value = user.id;
        form.elements.school_id.value = user.school_id;
        form.elements.username.value = user.username || `user${user.id}`;
        form.elements.first_name.value = user.first_name || user.full_name.split(/\s+/)[0] || '';
        form.elements.last_name.value = user.last_name || user.full_name.split(/\s+/).slice(1).join(' ');
        form.elements.email.value = user.email;
        form.elements.role.value = user.role;
        form.elements.department.value = user.department || '';
        form.querySelector('button[type="submit"]').textContent = 'Save Account Changes';
        form.scrollIntoView({ behavior: 'smooth', block: 'center' });
    },

    populateFacilitySelects() {
        ['hours-facility', 'block-facility'].forEach((id) => {
            const select = document.getElementById(id);
            const current = select.value;
            select.textContent = '';
            this.data.facilities.filter((f) => Number(f.is_active)).forEach((f) => {
                const option = document.createElement('option'); option.value = String(f.id); option.textContent = `${f.name} (${f.room_code})`; select.appendChild(option);
            });
            if (current) select.value = current;
        });
    },

    populateHoursForm() {
        const form = document.getElementById('hours-form');
        if (!form) return;
        const facilityId = Number(form.elements.facility_id.value);
        const weekday = Number(form.elements.weekday.value);
        const rule = this.data.hours.find((h) => Number(h.facility_id) === facilityId && Number(h.weekday) === weekday);
        form.elements.closed.checked = Boolean(rule && Number(rule.is_closed));
        form.elements.unrestricted.checked = !rule;
        if (rule && !Number(rule.is_closed)) {
            form.elements.opens_at.value = rule.opens_at.slice(0, 5);
            form.elements.closes_at.value = rule.closes_at.slice(0, 5);
        }
    },

    renderHours() {
        const list = document.getElementById('hours-list'); list.textContent = '';
        this.data.hours.forEach((h) => {
            const row = document.createElement('div'); row.className = 'management-row';
            const text = document.createElement('span'); text.textContent = `${h.facility_name}: ${this.weekdays[Number(h.weekday)]} ${Number(h.is_closed) ? 'Closed' : `${h.opens_at.slice(0, 5)}–${h.closes_at.slice(0, 5)}`}`;
            row.appendChild(text); list.appendChild(row);
        });
    },

    renderBlocks() {
        const list = document.getElementById('block-list'); list.textContent = '';
        this.data.blocks.forEach((b) => {
            const row = document.createElement('div'); row.className = 'management-row';
            const text = document.createElement('span'); text.textContent = `${b.facility_name}: ${b.starts_at}–${b.ends_at} — ${b.reason}`;
            const remove = this.button('Remove', 'btn btn-danger btn-sm', () => {
                if (window.confirm('Remove this closure?')) this.action({ action: 'delete_block', id: Number(b.id) });
            });
            row.append(text, remove); list.appendChild(row);
        });
    },
};

document.addEventListener('DOMContentLoaded', () => ManagementApp.init());
