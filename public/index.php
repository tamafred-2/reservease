<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/csrf.php';

startSecureSession();

if (!empty($_SESSION['user_id'])) {
    $target = ($_SESSION['role'] ?? '') === 'admin' ? 'admin.php' : 'dashboard.php';
    header("Location: {$target}");
    exit;
}

$csrfToken = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <title>ReservEase — FEU Roosevelt Marikina</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <main class="auth-wrapper">
        <div class="auth-shell">
            <section class="auth-card" aria-labelledby="login-heading">
                <div class="auth-header">
                    <img src="assets/images/feu-logo.jpg" alt="FEU Roosevelt Marikina" class="auth-logo-img">
                    <h2 id="login-heading" class="login-brand-wordmark">Reserv<span>Ease</span></h2>
                    <p>Use your school account to continue.</p>
                </div>

            <div id="login-alert" class="alert alert-error" role="alert"></div>

            <form id="login-form" class="form-grid" novalidate>
                <div class="form-group">
                    <label for="identifier">Username</label>
                    <input
                        type="text"
                        id="identifier"
                        name="identifier"
                        placeholder="Username"
                        autocomplete="username"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="••••••••"
                        autocomplete="current-password"
                        required
                    >
                </div>

                <button type="submit" id="login-btn" class="btn btn-primary btn-block">
                    Sign In
                </button>
            </form>

            <p class="auth-links"><a href="forgot-password.php">Forgot your password?</a></p>

            </section>
        </div>
    </main>

    <script src="assets/js/api.js"></script>
    <script src="assets/js/auth.js"></script>
</body>
</html>
