<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/csrf.php';

$authUser = requireAuth();
if ($authUser['role'] === 'admin') {
    header('Location: admin.php');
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
    <title>ReservEase — Facility Booking</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php require __DIR__ . '/../includes/topbar.php'; ?>

    <main class="container">
        <nav class="nav-tabs" role="tablist" aria-label="Dashboard views">
            <button type="button" class="tab-btn active" role="tab" aria-selected="true" data-tab="view-facilities">
                Browse Facilities
            </button>
            <button type="button" class="tab-btn" role="tab" aria-selected="false" data-tab="view-reservations">
                My Reservations <span id="my-res-count" class="tab-count">0</span>
            </button>
        </nav>

        <!-- View 1: Browse Facilities -->
        <section id="view-facilities" class="view-panel active" role="tabpanel">
            <div class="card">
                <div class="filter-row">
                    <div class="form-group">
                        <input type="search" id="facility-search" placeholder="Search room name or code..." aria-label="Search facilities">
                    </div>
                    <div class="form-group">
                        <select id="filter-building" aria-label="Filter by building">
                            <option value="">All Buildings</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <select id="filter-floor" aria-label="Filter by floor">
                            <option value="">All Floors</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <select id="filter-type" aria-label="Filter by facility type">
                            <option value="">All Types</option>
                        </select>
                    </div>
                </div>

                <div id="facility-grid" class="facility-grid" aria-live="polite"></div>
            </div>
        </section>

        <!-- View 2: My Reservations -->
        <section id="view-reservations" class="view-panel" role="tabpanel">
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">My Reservations</h2>
                    <select id="my-status-filter" style="width: auto; min-width: 145px;" aria-label="Filter my reservations">
                        <option value="">All Statuses</option>
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="declined">Declined</option>
                        <option value="completed">Completed</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Facility</th>
                                <th>Date &amp; Time</th>
                                <th>Purpose</th>
                                <th>Status</th>
                                <th>Details</th>
                            </tr>
                        </thead>
                        <tbody id="my-reservations-body"></tbody>
                    </table>
                </div>
            </div>
        </section>
    </main>

    <!-- Schedule & Book Modal -->
    <div id="booking-modal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="booking-modal-title">
        <div class="modal modal-lg">
            <div class="modal-header">
                <div>
                    <h3 id="booking-modal-title">Facility</h3>
                    <div id="booking-modal-sub" class="modal-sub"></div>
                </div>
                <button type="button" id="close-booking-btn" class="btn btn-secondary btn-sm">Close</button>
            </div>

            <div class="modal-split">
                <div>
                    <div class="calendar-header">
                        <button type="button" id="cal-prev" class="btn btn-secondary btn-sm">&larr; Prev</button>
                        <strong id="cal-month-label">Month</strong>
                        <button type="button" id="cal-next" class="btn btn-secondary btn-sm">Next &rarr;</button>
                    </div>

                    <div id="calendar-grid" class="calendar-grid" aria-label="Facility availability calendar"></div>

                    <div class="legend-row">
                        <span class="legend-item"><span class="dot dot-approved"></span> Approved</span>
                        <span class="legend-item"><span class="dot dot-pending"></span> Pending</span>
                    </div>

                    <div id="day-slots" class="slot-list" aria-live="polite"></div>
                </div>

                <form id="reservation-form" class="form-grid">
                    <input type="hidden" id="facility_id" name="facility_id">
                    <input type="hidden" id="reservation_id" name="reservation_id">

                    <div class="form-group">
                        <label>Quick Time Slots</label>
                        <div id="preset-row" class="preset-row">
                            <button type="button" class="preset-btn" data-start="08:00" data-end="10:00">8:00–10:00 AM</button>
                            <button type="button" class="preset-btn" data-start="10:00" data-end="12:00">10:00–12:00 PM</button>
                            <button type="button" class="preset-btn" data-start="13:00" data-end="15:00">1:00–3:00 PM</button>
                            <button type="button" class="preset-btn" data-start="15:00" data-end="17:00">3:00–5:00 PM</button>
                        </div>
                    </div>

                    <div class="form-grid form-grid-2">
                        <div class="form-group">
                            <label for="reservation_date">Date</label>
                            <input type="date" id="reservation_date" name="reservation_date" required>
                            <span id="err-reservation_date" class="field-error" role="alert"></span>
                        </div>
                        <div class="form-group">
                            <label for="attendees_count">Attendees</label>
                            <input type="number" id="attendees_count" name="attendees_count" min="1" value="1" required>
                            <span id="err-attendees_count" class="field-error" role="alert"></span>
                        </div>
                    </div>

                    <div class="form-grid form-grid-2">
                        <div class="form-group">
                            <label for="start_time">Start Time</label>
                            <input type="time" id="start_time" name="start_time" required>
                            <span id="err-start_time" class="field-error" role="alert"></span>
                        </div>
                        <div class="form-group">
                            <label for="end_time">End Time</label>
                            <input type="time" id="end_time" name="end_time" required>
                            <span id="err-end_time" class="field-error" role="alert"></span>
                        </div>
                    </div>
                    <p id="availability-hint" class="availability-hint" role="status" aria-live="polite"></p>

                    <div class="form-group">
                        <label for="purpose">Purpose</label>
                        <textarea id="purpose" name="purpose" rows="2" maxlength="255" placeholder="Activity or class title" required></textarea>
                        <div class="field-meta-row">
                            <span id="err-purpose" class="field-error" role="alert"></span>
                            <span id="purpose-count" class="char-count">0 / 255</span>
                        </div>
                    </div>

                    <button type="submit" id="submit-booking-btn" class="btn btn-primary btn-block" disabled>
                        Request Reservation
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Digital Receipt Modal -->
    <div id="receipt-modal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="receipt-title">
        <div class="modal">
            <div class="modal-header">
                <h3 id="receipt-title">Reservation Pass</h3>
                <button type="button" id="close-receipt-btn" class="btn btn-secondary btn-sm">Close</button>
            </div>
            <div id="receipt-content" class="receipt-box"></div>
            <div class="modal-footer">
                <button type="button" id="download-pass-btn" class="btn btn-primary btn-sm">Download PDF</button>
            </div>
        </div>
    </div>

    <div id="toast-container" class="toast-container" aria-live="polite"></div>

    <script src="assets/js/api.js"></script>
    <script src="assets/js/auth.js"></script>
    <script src="assets/js/calendar.js"></script>
    <script src="assets/js/requester.js"></script>
</body>
</html>
