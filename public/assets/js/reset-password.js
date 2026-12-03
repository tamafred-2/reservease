document.addEventListener('DOMContentLoaded', () => {
    const forgotForm = document.getElementById('forgot-form');
    if (forgotForm) {
        forgotForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            const button = document.getElementById('forgot-submit');
            button.disabled = true;
            try {
                const res = await API.post('../api/auth/forgot_password.php', { email: document.getElementById('reset-email').value.trim() });
                showAlert('reset-alert', res.message, 'success');
            } catch (err) { showAlert('reset-alert', err.message || 'Could not send the reset link.'); }
            finally { button.disabled = false; }
        });
    }

    const resetForm = document.getElementById('reset-form');
    if (resetForm) {
        resetForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            const password = document.getElementById('reset-password').value;
            const confirm = document.getElementById('reset-confirm').value;
            if (password.length < 8 || password !== confirm) {
                showAlert('reset-alert', 'Passwords must match and contain at least 8 characters.');
                return;
            }
            const button = document.getElementById('reset-submit');
            button.disabled = true;
            try {
                const res = await API.post('../api/auth/reset_password.php', { token: resetForm.dataset.token, password, confirm_password: confirm });
                showAlert('reset-alert', res.message, 'success');
                resetForm.reset();
            } catch (err) { showAlert('reset-alert', err.message || 'Could not reset the password.'); }
            finally { button.disabled = false; }
        });
    }
});
