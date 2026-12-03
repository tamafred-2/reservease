<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/logger.php';

$authUser  = requireAuth();
$csrfToken = generateCsrfToken();

$pdo = getDBConnection();
ensureUserSettingsSchema($pdo);
$stmt = $pdo->prepare(
    'SELECT school_id, first_name, middle_name, last_name, full_name, email, role, department
     FROM users WHERE id = :id LIMIT 1'
);
$stmt->execute([':id' => $authUser['user_id']]);
$userRow = $stmt->fetch() ?: [];

$firstName  = (string) ($userRow['first_name'] ?? '');
$middleName = (string) ($userRow['middle_name'] ?? '');
$lastName   = (string) ($userRow['last_name'] ?? '');
$fullName   = (string) ($userRow['full_name'] ?? $authUser['full_name'] ?? 'User');
$email      = (string) ($userRow['email'] ?? '');
$schoolId   = (string) ($userRow['school_id'] ?? '');
$department = (string) ($userRow['department'] ?? '');
$role       = (string) ($userRow['role'] ?? $authUser['role'] ?? 'requester');
$backUrl    = $role === 'admin' ? 'admin.php' : 'dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <title>Settings — ReservEase</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php require __DIR__ . '/../includes/topbar.php'; ?>

    <main class="container">
        <div class="settings-nav-row">
            <nav class="nav-tabs" role="tablist" aria-label="Settings sections">
                <button type="button" class="tab-btn active" role="tab" aria-selected="true" data-settings-tab="sec-profile">
                    Profile
                </button>
                <button type="button" class="tab-btn" role="tab" aria-selected="false" data-settings-tab="sec-security">
                    Password &amp; Security
                </button>
                <button type="button" class="tab-btn" role="tab" aria-selected="false" data-settings-tab="sec-activity">
                    Activities
                </button>
                <button type="button" class="tab-btn" role="tab" aria-selected="false" data-settings-tab="sec-preferences">
                    Preferences
                </button>
            </nav>
            <div class="page-top-row">
                <a href="<?= htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8') ?>" class="back-link">
                    Back <?= $role === 'admin' ? '' : '' ?>
                </a>
            </div>
        </div>

        <!-- 1. Profile -->
        <section id="sec-profile" class="view-panel active" role="tabpanel">
            <div class="account-layout">
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">Edit Profile</h2>
                    </div>

                    <form id="profile-form" class="form-grid" novalidate>
                        <div class="form-grid form-grid-2">
                            <div class="form-group">
                                <label for="first_name">First Name</label>
                                <input type="text" id="first_name" maxlength="60" value="<?= htmlspecialchars($firstName, ENT_QUOTES, 'UTF-8') ?>" required>
                                <span id="err-first_name" class="field-error" role="alert"></span>
                            </div>
                            <div class="form-group">
                                <label for="middle_name">Middle Name</label>
                                <input type="text" id="middle_name" maxlength="60" value="<?= htmlspecialchars($middleName, ENT_QUOTES, 'UTF-8') ?>" placeholder="Optional">
                                <span id="err-middle_name" class="field-error" role="alert"></span>
                            </div>
                        </div>

                        <div class="form-grid form-grid-2">
                            <div class="form-group">
                                <label for="last_name">Last Name</label>
                                <input type="text" id="last_name" maxlength="60" value="<?= htmlspecialchars($lastName, ENT_QUOTES, 'UTF-8') ?>" required>
                                <span id="err-last_name" class="field-error" role="alert"></span>
                            </div>
                            <div class="form-group">
                                <label for="department">Department</label>
                                <input type="text" id="department" maxlength="80" value="<?= htmlspecialchars($department, ENT_QUOTES, 'UTF-8') ?>">
                                <span id="err-department" class="field-error" role="alert"></span>
                            </div>
                        </div>

                        <button type="submit" id="save-profile-btn" class="btn btn-primary">
                            Save Changes
                        </button>
                    </form>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">Account Identity</h2>
                    </div>
                    <div class="profile-summary">
                        <div class="avatar-stack">
                            <div id="profile-avatar-lg" class="avatar-circle avatar-lg" aria-hidden="true" <?= !empty($_SESSION['avatar_available']) ? 'hidden' : '' ?>><?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?></div>
                            <?php if (!empty($_SESSION['avatar_available'])): ?>
                                <img id="profile-avatar-image" class="avatar-image avatar-lg" src="../api/auth/avatar.php?v=<?= (int) ($_SESSION['avatar_version'] ?? 0) ?>" alt="Profile picture">
                            <?php else: ?>
                                <img id="profile-avatar-image" class="avatar-image avatar-lg" alt="Profile picture" hidden>
                            <?php endif; ?>
                        </div>
                        <div>
                            <strong id="profile-display-name"><?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?></strong>
                            <div class="facility-meta"><?= htmlspecialchars(ucfirst($role), ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    </div>
                    <form id="avatar-upload-form" class="avatar-upload-form">
                        <label for="profile-picture-input">Profile picture</label>
                        <div class="avatar-upload-controls">
                            <input id="profile-picture-input" name="profile_picture" type="file" accept="image/jpeg,image/png" required>
                            <button id="avatar-upload-btn" class="btn btn-secondary btn-sm" type="submit">Upload Picture</button>
                        </div>
                        <span id="avatar-upload-help" class="facility-meta">JPG or PNG, 5 MB maximum.</span>
                    </form>
                    <dl class="profile-details">
                        <div><dt>School ID</dt><dd><?= htmlspecialchars($schoolId ?: '—', ENT_QUOTES, 'UTF-8') ?></dd></div>
                        <div><dt>Email</dt><dd><?= htmlspecialchars($email ?: '—', ENT_QUOTES, 'UTF-8') ?></dd></div>
                        <div><dt>Role</dt><dd><?= htmlspecialchars(ucfirst($role), ENT_QUOTES, 'UTF-8') ?></dd></div>
                    </dl>
                </div>
            </div>
        </section>

        <!-- 2. Password & Security Logs -->
        <section id="sec-security" class="view-panel" role="tabpanel">
            <div class="account-layout">
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">Change Password</h2>
                    </div>
                    <form id="password-form" class="form-grid" novalidate>
                        <div class="form-group">
                            <label for="current_password">Current Password</label>
                            <input type="password" id="current_password" autocomplete="current-password" required>
                            <span id="err-current_password" class="field-error" role="alert"></span>
                        </div>
                        <div class="form-group">
                            <label for="new_password">New Password</label>
                            <input type="password" id="new_password" autocomplete="new-password" minlength="8" required>
                            <span id="err-new_password" class="field-error" role="alert"></span>
                        </div>
                        <div class="form-group">
                            <label for="confirm_password">Confirm New Password</label>
                            <input type="password" id="confirm_password" autocomplete="new-password" minlength="8" required>
                            <span id="err-confirm_password" class="field-error" role="alert"></span>
                        </div>
                        <button type="submit" id="save-password-btn" class="btn btn-primary btn-block">
                            Update Password
                        </button>
                    </form>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">Security Logs</h2>
                    </div>
                    <div id="security-logs-list" class="log-list" aria-live="polite"></div>
                </div>
            </div>
        </section>

        <!-- 3. Activities -->
        <section id="sec-activity" class="view-panel" role="tabpanel">
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">Recent Activities</h2>
                </div>
                <div id="activity-logs-list" class="log-list" aria-live="polite"></div>
            </div>
        </section>

        <!-- 4. Preferences -->
        <section id="sec-preferences" class="view-panel" role="tabpanel">
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">Display Preferences</h2>
                </div>
                <div class="pref-list">
                    <div class="pref-row">
                        <div>
                            <strong>Time Format</strong>
                            <div class="facility-meta">Choose 12-hour (1:00 PM) or 24-hour (13:00) display</div>
                        </div>
                        <select id="pref-time-format" style="width: auto; min-width: 150px;" aria-label="Time format">
                            <option value="12h">12-hour (AM/PM)</option>
                            <option value="24h">24-hour (Military)</option>
                        </select>
                    </div>

                    <div class="pref-row">
                        <div>
                            <strong>Table Density</strong>
                            <div class="facility-meta">Adjust row spacing in reservation tables</div>
                        </div>
                        <select id="pref-density" style="width: auto; min-width: 150px;" aria-label="Table density">
                            <option value="comfortable">Comfortable</option>
                            <option value="compact">Compact</option>
                        </select>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <div id="activity-detail-modal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="activity-detail-title" aria-hidden="true">
        <div class="modal">
            <div class="modal-header">
                <h3 id="activity-detail-title">Activity Details</h3>
                <button type="button" id="close-activity-detail-btn" class="btn btn-secondary btn-sm">Close</button>
            </div>
            <div id="activity-detail-content" class="activity-detail-list"></div>
        </div>
    </div>

    <div id="toast-container" class="toast-container" aria-live="polite"></div>

    <script src="assets/js/api.js"></script>
    <script src="assets/js/auth.js"></script>
    <script src="assets/js/settings.js"></script>
</body>
</html>
