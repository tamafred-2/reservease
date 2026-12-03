# GEMINI.md — ReservEase Agent Instructions

You are assisting in building **ReservEase**, a responsive web-based facility reservation system for **FEU Roosevelt Marikina**. Follow these rules strictly across every file and feature you generate.

## 1. Tech Stack & Environment
- **Frontend:** Semantic HTML5, Vanilla CSS3 (Mobile-First Responsive Grid/Flexbox, no frameworks), Vanilla JavaScript (ES6+ `fetch` API).
- **Backend:** PHP 8.x (Modular REST-style JSON endpoints, PDO with prepared statements).
- **Database:** MySQL / MariaDB (`InnoDB` engine required for row-level locking).
- **Local Environment:** Windows + XAMPP (`htdocs/reservease`).

## 2. Non-Negotiable Architecture Rules
1. **Single Responsive Codebase:** Do not create separate mobile and desktop pages. Every view must adapt cleanly from `360px` mobile screens to `1024px+` desktops.
2. **Three-Layer Conflict Prevention:**
   - **Layer 1 (Submission):** Before inserting a `pending` reservation, check `reservations` for any `approved` booking on the same `facility_id` and `reservation_date` where `(start_time < :end_time AND end_time > :start_time)`. Reject with HTTP `409` if found.
   - **Layer 2 (Pre-Approval Re-Check):** Re-run the overlap query against `approved` bookings right before approving a `pending` request.
   - **Layer 3 (Atomic Transaction):** Wrap the approval flow in `$pdo->beginTransaction()` + `SELECT ... FOR UPDATE` + `$pdo->commit()` so simultaneous admin approvals cannot double-book a room.
3. **Pending Slots Stay Open:** `pending` requests appear on the calendar as visual indicators, but do not block new requests until an admin marks one `approved`.
4. **Mandatory Decline Reason:** Admin rejection endpoints must reject empty `rejection_reason` values with HTTP `422`.
5. **Digital Receipt:** Approving a request generates a unique `reference_code` pass viewable by the requester.
6. **Scheduling:** Enforce configured weekly facility hours and one-off maintenance/closure windows in both requester submission and admin approval. Facilities without configured hours remain unrestricted.
7. **Reservation Lifecycle:** Requesters may edit pending requests and cancel pending or future approved requests. Admins may mark approved requests complete only after their end time. Keep passes available for completed bookings.
8. **Resource and Account Administration:** Admin tools manage buildings, facilities, users, facility hours, and closures. Deactivation is preferred over deleting records referenced by reservations.
9. **Notifications and Preferences:** Persist in-app reservation notifications and per-account display preferences. Account setup and recovery use short-lived, one-use email links.

## 3. Security & Privacy Standards
- **Prepared Statements Only:** Never concatenate user input into SQL queries.
- **Session & RBAC Guards:** Verify `$_SESSION['user_id']` and role (`requester` vs. `admin`) on every endpoint. Requesters can only query their own records.
- **CSRF & XSS:** Validate `X-CSRF-Token` on all `POST` requests. Escape all dynamic output (`htmlspecialchars()` in PHP, `textContent` in JS).
- **Passwords:** Use `password_hash(..., PASSWORD_DEFAULT)` and `password_verify()`.
- **Login Protection:** Throttle repeated sign-in attempts and re-check account status and role on authenticated requests.

## 4. API & Code Conventions
- Return consistent JSON from all `/api/` endpoints:
  `{ "success": true|false, "message": "...", "data": ... }` with proper HTTP status codes (`200`, `201`, `400`, `401`, `403`, `409`, `422`, `429`, `500`).
- Do not add external libraries, Composer packages, or npm build steps unless explicitly asked.
- Refer to `skills.md` and `reservease_dev_guide.md` for full database schemas and module specifications.
