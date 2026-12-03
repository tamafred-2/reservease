/**
 * Centralized Fetch Wrapper for ReservEase API calls.
 * Automatically injects CSRF token and handles JSON responses.
 */
const API = {
    getCsrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    },

    async request(endpoint, options = {}) {
        const defaultHeaders = {
            'X-CSRF-Token': this.getCsrfToken(),
            'Accept': 'application/json'
        };
        if (!(options.body instanceof FormData)) defaultHeaders['Content-Type'] = 'application/json';

        const config = {
            ...options,
            headers: {
                ...defaultHeaders,
                ...(options.headers || {})
            }
        };

        const response = await fetch(endpoint, config);
        const text = await response.text();
        let data = {};
        try {
            data = text ? JSON.parse(text) : {};
        } catch {
            throw new Error(`Unexpected server response (HTTP ${response.status}).`);
        }

        if (!response.ok) {
            throw new Error(data.message || `HTTP Error ${response.status}`);
        }

        return data;
    },

    get(endpoint) {
        return this.request(endpoint, { method: 'GET' });
    },

    post(endpoint, body) {
        return this.request(endpoint, {
            method: 'POST',
            body: JSON.stringify(body)
        });
    },

    upload(endpoint, formData) {
        return this.request(endpoint, {
            method: 'POST',
            body: formData
        });
    }
};
