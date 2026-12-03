<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/csrf.php';
$csrfToken = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="en"><head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <title>Reset Password — ReservEase</title><link rel="stylesheet" href="assets/css/style.css">
</head><body>
    <main class="auth-wrapper"><section class="auth-card">
        <div class="auth-header"><h1>Reset your password</h1><p>We’ll email a one-time reset link if the address belongs to an active account.</p></div>
        <div id="reset-alert" class="alert" role="status"></div>
        <form id="forgot-form" class="form-grid">
            <div class="form-group"><label for="reset-email">Email address</label><input id="reset-email" name="email" type="email" autocomplete="email" required></div>
            <button id="forgot-submit" class="btn btn-primary btn-block" type="submit">Send Reset Link</button>
        </form>
        <p class="auth-links"><a href="index.php">Return to sign in</a></p>
    </section></main>
    <script src="assets/js/api.js"></script><script src="assets/js/auth.js"></script><script src="assets/js/reset-password.js"></script>
</body></html>
