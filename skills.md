# Gemini AI Development Context & Rules — ReservEase

## 1. Project Overview
- **Project Name:** ReservEase
- **Purpose:** Single responsive web-based school facility reservation system accessible on both desktop and mobile devices for **FEU Roosevelt Marikina**.
- **Target Facilities:** Laboratories (Computer, Chemistry, Physics, TLE), Libraries, Gymnasium, and Classrooms—organized hierarchically by **Building** (New Building, Old Building, Gymnasium) -> **Floor** -> **Facility Type**.
- **User Roles:**
  1. `requester` (Students, Teachers, Staff): Browse facilities, inspect availability calendars, submit/edit pending requests, cancel pending or future approved requests, track status, and view approved/completed passes or decline reasons.
  2. `admin` (Reservation-office personnel): Review requests, approve/decline with a required reason, complete finished bookings, and manage buildings, facilities, users, operating hours, and closures.

## 2. Tech Stack & Environment
- **Frontend:** Semantic HTML5, Vanilla CSS3 (Mobile-First Responsive Design, Flexbox/Grid, no heavy CSS frameworks unless explicitly requested), Vanilla JavaScript (ES6+ `fetch` API).
- **Backend:** PHP 8.x (Procedural/Modular REST-style JSON endpoints, PDO with prepared statements).
- **Database:** MySQL / MariaDB (`InnoDB` engine required for row-level locking and transactions).
- **Local Dev Environment:** Windows + XAMPP (`htdocs/reservease`).

## 3. Core Architectural Rules (Strict Enforcement)
1. **Single Responsive Codebase:** Never build separate mobile and desktop views or routes. Every page must adapt cleanly between mobile viewports (`>= 360px`) and desktop viewports (`>= 1024px`).
2. **Three-Layer Double-Booking Prevention:**
   - **Layer 1 (Submission Check):** Before inserting a `Pending` request, query `reservations` for any `Approved` booking on the same `facility_id` and `reservation_date` where `(requested_start < existing_end AND requested_end > existing_start)`. Block submission if an overlap exists.
   - **Layer 2 (Approval Re-Check):** When an admin approves a `Pending` request, re-run the overlap query against `Approved` bookings inside the transaction in case another slot was approved in the meantime.
   - **Layer 3 (Atomic Database Transaction):** Wrap the approval flow in `BEGIN TRANSACTION` ... `SELECT ... FOR UPDATE` ... `COMMIT` / `ROLLBACK` so concurrent approvals cannot create race-condition double bookings.
3. **Pending Requests Do Not Block Slots:** Display `Pending` requests on the availability calendar as visual indicators, but allow other users to submit requests for that slot until an admin sets a booking to `Approved`.
4. **Mandatory Decline Reason:** Admin rejection endpoints must reject empty `rejection_reason` payloads (`HTTP 422`).
5. **Digital Receipt Generation:** Approval generates a unique `reference_code`; requesters retain pass access after reservations are completed.
6. **Operating Hours and Closures:** Apply weekly facility hours and one-off closure windows to both submissions and approvals. Do not change hours or add closures that invalidate approved reservations.
7. **Reservation Lifecycle:** Use `pending`, `approved`, `declined`, `completed`, and `cancelled` states. Do not permit edits after review or cancellation after an approved reservation starts.

## 4. Security & Data Privacy Rules (RA 10173 Compliance)
- **Prepared Statements Only:** Never concatenate user input into SQL queries; always use PDO prepared statements with bound parameters.
- **Session & Role Guards:** Every API endpoint must verify `$_SESSION['user_id']` and enforce role checks (`requester` vs. `admin`). Requesters must only be able to query their own reservations (`WHERE user_id = :current_user_id`).
- **CSRF Protection:** Validate CSRF tokens on all state-changing `POST`/`PUT`/`DELETE` requests.
- **XSS Prevention:** Escape all dynamic output rendered into the DOM (use `textContent` over `innerHTML` in JS, and `htmlspecialchars()` in PHP).
- **Password Security:** Hash all passwords with `password_hash(..., PASSWORD_DEFAULT)` and verify with `password_verify()`.
- **Password Recovery:** Store only reset token hashes; links expire after one hour and can be used once. Return generic responses for unknown emails.
- **User Preferences:** Persist time format and table density per user; local storage may cache but is not the source of truth.

## 5. Folder Structure Convention
```text
reservease/
├── config/          # Database PDO connection, app constants, CSRF helpers
├── database/        # schema.sql and seed.sql (dummy schedules & test accounts)
├── includes/        # auth_guard.php, validation helpers, response formatters
├── api/
│   ├── auth/        # login.php, logout.php, session.php
│   ├── facilities/  # list.php, availability.php
│   ├── reservations/# create.php, my_list.php, receipt.php
│   └── admin/       # pending_list.php, approve.php, decline.php
├── public/          # HTML views (login.html, requester.html, admin.html)
│   └── assets/
│       ├── css/     # style.css (mobile-first responsive variables & layout)
│       └── js/      # api.js, auth.js, requester.js, admin.js, calendar.js
├── GEMINI.md        # Auto-loaded agent rules
└── skills.md        # Detailed domain & workflow reference
