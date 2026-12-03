<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/csrf.php';

$authUser = requireAuth('admin');
$csrfToken = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <title>ReservEase — Admin</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php require __DIR__ . '/../includes/topbar.php'; ?>

    <main class="container">
        <section class="stats-grid" aria-label="Reservation summary">
            <div class="card stat-card stat-warning">
                <span class="stat-label">Pending</span>
                <span id="stat-pending" class="stat-value">0</span>
            </div>
            <div class="card stat-card stat-success">
                <span class="stat-label">Approved</span>
                <span id="stat-approved" class="stat-value">0</span>
            </div>
            <div class="card stat-card stat-danger">
                <span class="stat-label">Declined</span>
                <span id="stat-declined" class="stat-value">0</span>
            </div>
            <div class="card stat-card stat-success"><span class="stat-label">Completed</span><span id="stat-completed" class="stat-value">0</span></div>
            <div class="card stat-card"><span class="stat-label">Cancelled</span><span id="stat-cancelled" class="stat-value">0</span></div>
        </section>

        <nav class="nav-tabs" role="tablist" aria-label="Queue status tabs">
            <button type="button" class="tab-btn" role="tab" aria-selected="false" data-status="pending">
                Pending Queue <span id="tab-pending-count" class="tab-count">0</span>
            </button>
            <button type="button" class="tab-btn active" role="tab" aria-selected="true" data-status="all">
                All Records
            </button>
            <button type="button" class="tab-btn" role="tab" aria-selected="false" data-status="approved">
                Approved
            </button>
            <button type="button" class="tab-btn" role="tab" aria-selected="false" data-status="declined">
                Declined
            </button>
            <button type="button" class="tab-btn" role="tab" aria-selected="false" data-status="completed">Completed</button>
            <button type="button" class="tab-btn" role="tab" aria-selected="false" data-status="cancelled">Cancelled</button>
        </nav>

        <section class="card">
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Requester</th>
                            <th>Facility</th>
                            <th>Date &amp; Time</th>
                            <th>Purpose</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="admin-queue-body"></tbody>
                </table>
            </div>
        </section>
    </main>

    <!-- Decline Modal -->
    <div id="decline-modal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="decline-title">
        <div class="modal">
            <div class="modal-header">
                <h3 id="decline-title">Decline Request</h3>
                <button type="button" id="close-decline-btn" class="btn btn-secondary btn-sm">Cancel</button>
            </div>
            <form id="decline-form" class="form-grid">
                <input type="hidden" id="decline-reservation-id">
                <div class="form-group">
                    <label for="rejection-reason">Reason</label>
                    <textarea id="rejection-reason" rows="3" maxlength="1000" placeholder="Enter reason for declining..." required></textarea>
                    <div class="field-meta-row">
                        <span id="err-rejection-reason" class="field-error" role="alert"></span>
                        <span id="reason-count" class="char-count">0 / 1000</span>
                    </div>
                </div>
                <button type="submit" id="confirm-decline-btn" class="btn btn-danger btn-block">
                    Decline Reservation
                </button>
            </form>
        </div>
    </div>

    <div id="reschedule-modal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="reschedule-title">
        <div class="modal">
            <div class="modal-header"><h3 id="reschedule-title">Reschedule Reservation</h3><button type="button" id="close-reschedule-btn" class="btn btn-secondary btn-sm">Cancel</button></div>
            <form id="reschedule-form" class="form-grid">
                <input type="hidden" id="reschedule-id">
                <div class="form-group"><label for="reschedule-facility">Facility</label><select id="reschedule-facility" required></select></div>
                <div class="form-grid form-grid-2">
                    <div class="form-group"><label for="reschedule-date">Date</label><input id="reschedule-date" type="date" required></div>
                    <div class="form-group"><label for="reschedule-start">Start</label><input id="reschedule-start" type="time" required></div>
                </div>
                <div class="form-group"><label for="reschedule-end">End</label><input id="reschedule-end" type="time" required></div>
                <button id="save-reschedule-btn" class="btn btn-primary btn-block" type="submit">Save New Schedule</button>
            </form>
        </div>
    </div>

    <div id="toast-container" class="toast-container" aria-live="polite"></div>

    <script src="assets/js/api.js"></script>
    <script src="assets/js/auth.js"></script>
    <script src="assets/js/admin.js"></script>
</body>
</html>
