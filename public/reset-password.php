<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/csrf.php';
$csrfToken = generateCsrfToken();
$token = (string) ($_GET['token'] ?? '');
?>
<!DOCTYPE html>
<html lang="en"><head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <title>Set Password — ReservEase</title><link rel="stylesheet" href="assets/css/style.css">
</head><body>
    <main class="auth-wrapper"><section class="auth-card">
        <div class="auth-header"><h1>Set a new password</h1><p>Choose a password with at least 8 characters.</p></div>
        <div id="reset-alert" class="alert" role="alert"></div>
        <form id="reset-form" class="form-grid" data-token="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
            <div class="form-group"><label for="reset-password">New password</label><input id="reset-password" type="password" autocomplete="new-password" minlength="8" required></div>
            <div class="form-group"><label for="reset-confirm">Confirm password</label><input id="reset-confirm" type="password" autocomplete="new-password" minlength="8" required></div>
            <button id="reset-submit" class="btn btn-primary btn-block" type="submit">Save Password</button>
        </form>
        <p class="auth-links"><a href="index.php">Return to sign in</a></p>
    </section></main>
    <script src="assets/js/api.js"></script><script src="assets/js/auth.js"></script><script src="assets/js/reset-password.js"></script>
</body></html>
