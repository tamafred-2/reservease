<?php
declare(strict_types=1);

$fullName   = (string) ($_SESSION['full_name'] ?? $authUser['full_name'] ?? 'User');
$email      = (string) ($_SESSION['email'] ?? '');
$schoolId   = (string) ($_SESSION['school_id'] ?? '');
$role       = (string) ($_SESSION['role'] ?? $authUser['role'] ?? 'requester');

$parts = preg_split('/\s+/', trim($fullName)) ?: [];
$initials = '';
foreach (array_slice($parts, 0, 2) as $part) {
    if ($part !== '') {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
    }
}
if ($initials === '') {
    $initials = 'U';
}
$isAdminView = ($role === 'admin');
?>
<header class="topbar">
    <div class="topbar-inner">
        <a href="<?= $isAdminView ? 'admin.php' : 'dashboard.php' ?>" class="brand brand-link">
            <img src="assets/images/feu-logo.jpg" alt="FEU Roosevelt Marikina" class="brand-logo-img">
            <div class="brand-text">
                <span class="brand-title">
                    Reserv<span class="brand-accent">Ease</span>
                    <?php if ($isAdminView): ?>
                        <span class="brand-role-tag">Admin</span>
                    <?php endif; ?>
                </span>
                <span class="brand-sub">FEU ROOSEVELT MARIKINA</span>
            </div>
        </a>

        <div class="topbar-actions">
        <div class="notification-menu">
            <button type="button" id="notification-trigger" class="notification-trigger" aria-haspopup="true" aria-expanded="false" aria-label="Notifications">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/>
                </svg>
                <span id="notification-count" class="notification-count" hidden>0</span>
            </button>
            <div id="notification-dropdown" class="notification-dropdown" role="menu" aria-label="Recent notifications">
                <div class="notification-heading"><strong>Notifications</strong><button type="button" id="mark-notifications-read" class="text-button">Mark all read</button></div>
                <div id="notification-list" class="notification-list"><p class="facility-meta">Loading notifications…</p></div>
            </div>
        </div>
        <div class="user-menu">
            <button type="button" id="user-menu-trigger" class="user-trigger" aria-haspopup="true" aria-expanded="false">
                <span id="user-avatar-initials" class="avatar-circle" aria-hidden="true" <?= !empty($_SESSION['avatar_available']) ? 'hidden' : '' ?>><?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?></span>
                <?php if (!empty($_SESSION['avatar_available'])): ?>
                    <img id="user-avatar-image" class="avatar-image" src="../api/auth/avatar.php?v=<?= (int) ($_SESSION['avatar_version'] ?? 0) ?>" alt="">
                <?php else: ?>
                    <img id="user-avatar-image" class="avatar-image" alt="" hidden>
                <?php endif; ?>
                <svg class="chevron-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m6 9 6 6 6-6"/>
                </svg>
            </button>

            <div id="user-dropdown" class="user-dropdown" role="menu">
                <div class="dropdown-header">
                    <strong id="dropdown-user-name"><?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?></strong>
                    <span><?= htmlspecialchars($email !== '' ? $email : $schoolId, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <a href="settings.php" class="dropdown-item" role="menuitem">
                    Settings
                </a>
                <?php if ($isAdminView): ?>
                    <a href="management.php" class="dropdown-item" role="menuitem">Admin Tools</a>
                <?php endif; ?>
                <div class="dropdown-divider"></div>
                <button type="button" id="logout-btn" class="dropdown-item dropdown-danger" role="menuitem">
                    Logout
                </button>
            </div>
        </div>
        </div>
    </div>
</header>
