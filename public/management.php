<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/csrf.php';
requireAuth('admin');
$csrfToken = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <title>Admin Tools — ReservEase</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php require __DIR__ . '/../includes/topbar.php'; ?>
    <main class="container">
        <div class="page-heading-row">
            <div><h1>Admin Tools</h1><p class="facility-meta">Manage buildings, facilities, accounts, and operating schedules.</p></div>
            <a class="btn btn-secondary" href="admin.php">Reservation Queue</a>
        </div>

        <nav class="nav-tabs management-tabs" role="tablist" aria-label="Admin tool sections">
            <button type="button" class="tab-btn active" role="tab" aria-selected="true" data-management-tab="manage-facilities">Facilities</button>
            <button type="button" class="tab-btn" role="tab" aria-selected="false" data-management-tab="manage-accounts">User Accounts</button>
            <button type="button" class="tab-btn" role="tab" aria-selected="false" data-management-tab="manage-schedule">Schedule</button>
        </nav>

        <div id="manage-facilities" class="management-panel active" role="tabpanel">
        <section class="card management-section">
            <div class="card-header"><h2 class="card-title">Buildings</h2></div>
            <form id="building-form" class="form-grid form-grid-3 management-form-compact-actions">
                <input type="hidden" name="id">
                <div class="form-group"><label for="building-name">Name</label><input id="building-name" name="name" maxlength="80" required></div>
                <div class="form-group"><label for="building-code">Code</label><input id="building-code" name="code" maxlength="20" required></div>
                <div class="form-group"><label for="building-description">Description</label><input id="building-description" name="description" maxlength="255"></div>
                <div class="form-actions"><button class="btn btn-primary" type="submit">Save Building</button></div>
            </form>
            <div id="building-list" class="management-list"></div>
        </section>

        <section class="card management-section">
            <div class="card-header"><h2 class="card-title">Facilities</h2></div>
            <form id="facility-form" class="form-grid form-grid-3 management-form-compact-actions">
                <input type="hidden" name="id">
                <div class="form-group"><label for="facility-building">Building</label><select id="facility-building" name="building_id" required></select></div>
                <div class="form-group"><label for="facility-floor">Floor</label><input id="facility-floor" name="floor_label" maxlength="40" required></div>
                <div class="form-group"><label for="facility-type">Type</label><select id="facility-type" name="facility_type" required>
                    <option>Classroom</option><option>Computer Laboratory</option><option>Chemistry Laboratory</option><option>Physics Laboratory</option><option>TLE Laboratory</option><option>Library</option><option>Gymnasium</option>
                </select></div>
                <div class="form-group"><label for="facility-name">Name</label><input id="facility-name" name="name" maxlength="100" required></div>
                <div class="form-group"><label for="facility-code">Room code</label><input id="facility-code" name="room_code" maxlength="30" required></div>
                <div class="form-group"><label for="facility-capacity">Capacity</label><input id="facility-capacity" name="capacity" type="number" min="1" required></div>
                <div class="form-group"><label for="facility-description">Description</label><input id="facility-description" name="description" maxlength="255"></div>
                <div class="form-actions">
                    <button class="btn btn-primary" type="submit">Save Facility</button>
                    <button class="btn btn-secondary" type="reset">Clear Form</button>
                </div>
            </form>
            <div class="table-wrap"><table><thead><tr><th>Facility</th><th>Location</th><th>Capacity</th><th>State</th><th>Actions</th></tr></thead><tbody id="facility-list"></tbody></table></div>
        </section>
        </div>

        <div id="manage-accounts" class="management-panel" role="tabpanel">
        <section class="card management-section">
            <div class="card-header"><h2 class="card-title">User Accounts</h2></div>
            <p class="facility-meta">New users receive a one-time email link to set their password.</p>
            <form id="user-form" class="form-grid form-grid-3 management-form-compact-actions">
                <input type="hidden" name="id">
                <div class="form-group"><label for="user-school-id">School ID</label><input id="user-school-id" name="school_id" maxlength="30" required></div>
                <div class="form-group"><label for="user-username">Username</label><input id="user-username" name="username" maxlength="40" autocomplete="off" required></div>
                <div class="form-group"><label for="user-first">First name</label><input id="user-first" name="first_name" maxlength="60" required></div>
                <div class="form-group"><label for="user-last">Last name</label><input id="user-last" name="last_name" maxlength="60" required></div>
                <div class="form-group"><label for="user-email">Email</label><input id="user-email" name="email" type="email" maxlength="120" required></div>
                <div class="form-group"><label for="user-role">Role</label><select id="user-role" name="role"><option value="requester">Requester</option><option value="admin">Admin</option></select></div>
                <div class="form-group"><label for="user-department">Department</label><input id="user-department" name="department" maxlength="80"></div>
                <div class="form-actions"><button class="btn btn-primary" type="submit">Create Account &amp; Send Setup Link</button></div>
            </form>
            <div class="table-wrap"><table><thead><tr><th>Name</th><th>Username</th><th>School ID</th><th>Email</th><th>Role</th><th>State</th><th>Actions</th></tr></thead><tbody id="user-list"></tbody></table></div>
        </section>
        </div>

        <div id="manage-schedule" class="management-panel" role="tabpanel">
        <section class="card management-section">
            <div class="card-header"><h2 class="card-title">Operating Hours &amp; Closures</h2></div>
            <p class="facility-meta">Facilities without configured hours remain open to requests at any time.</p>
            <form id="hours-form" class="form-grid form-grid-3">
                <div class="form-group"><label for="hours-facility">Facility</label><select id="hours-facility" name="facility_id" required></select></div>
                <div class="form-group"><label for="hours-weekday">Weekday</label><select id="hours-weekday" name="weekday"><option value="0">Sunday</option><option value="1">Monday</option><option value="2">Tuesday</option><option value="3">Wednesday</option><option value="4">Thursday</option><option value="5">Friday</option><option value="6">Saturday</option></select></div>
                <div class="form-group"><label for="hours-open">Opens at</label><input id="hours-open" name="opens_at" type="time" value="08:00"></div>
                <div class="form-group"><label for="hours-close">Closes at</label><input id="hours-close" name="closes_at" type="time" value="17:00"></div>
                <label class="check-row"><input name="closed" type="checkbox"> Closed this weekday</label>
                <label class="check-row"><input name="unrestricted" type="checkbox"> Remove hours rule</label>
                <div class="form-actions"><button class="btn btn-primary" type="submit">Save Hours</button></div>
            </form>
            <div id="hours-list" class="management-list"></div>
            <h3>Maintenance or one-time closure</h3>
            <form id="block-form" class="form-grid form-grid-3">
                <div class="form-group"><label for="block-facility">Facility</label><select id="block-facility" name="facility_id" required></select></div>
                <div class="form-group"><label for="block-start">Starts</label><input id="block-start" name="starts_at" type="datetime-local" required></div>
                <div class="form-group"><label for="block-end">Ends</label><input id="block-end" name="ends_at" type="datetime-local" required></div>
                <div class="form-group closure-reason-group"><label for="block-reason">Reason for closure</label><textarea id="block-reason" name="reason" rows="4" maxlength="255" placeholder="Describe the maintenance or reason the facility will be unavailable." required></textarea><span class="facility-meta">Up to 255 characters.</span></div>
                <div class="form-actions"><button class="btn btn-primary" type="submit">Add Closure</button></div>
            </form>
            <div id="block-list" class="management-list"></div>
        </section>
        </div>
    </main>
    <div id="toast-container" class="toast-container" aria-live="polite"></div>
    <script src="assets/js/api.js"></script><script src="assets/js/auth.js"></script><script src="assets/js/management.js"></script>
</body>
</html>
