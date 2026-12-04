# ReservEase Development Guide

## Local setup

1. Import `database/schema.sql` for a new MySQL/MariaDB installation.
2. Copy `.env.example` to `.env` and set database credentials, `APP_URL`, and `APP_MAIL_FROM`.
3. Import `database/seed.sql` for demo users, buildings, facilities, and sample reservations.
4. For an existing installation, apply the additive migration from the repository root:

   ```powershell
   php database/apply_migration.php
   ```

5. Install the PHP dependencies from the repository root with `composer install`.
6. Start PHP from the repository root with `php -S localhost:8000` and visit `http://localhost:8000/public/`.

PHP's `mail()` must be configured by the host for account invitations and password recovery. Account creation rolls back when the setup email cannot be sent. Password recovery always returns a generic response so it does not reveal whether an account exists.

Demo sign-in usernames include `admin`, `juan.delacruz`, `elena.reyes`, `mark.lim`, and `sofia.garcia`. All seeded accounts use `Password123!`; these synthetic accounts and the shared password are for local demos only. Sign in with a username, email, or school ID.

## Implemented workflows

- Requesters search facilities and filter by building, floor, and type; inspect calendars; submit requests; edit pending requests; cancel pending and future approved requests; and view/print passes for approved or completed bookings.
- Admins review, approve, decline with a mandatory reason, complete finished reservations, and inspect status queues and counts.
- Admin Tools support building/facility create and edit, facility activation/deactivation, account invitation/edit/activation, weekly hours, and one-off closures or maintenance. Overlapping one-off closure windows are rejected.
- Weekly hours and closures are enforced on submission and approval. Facilities without configured weekly hours are unrestricted. Changes that invalidate existing approved reservations are rejected. Request forms report the next available opening when a selected time is blocked.
- Profile pictures can be uploaded as JPG or PNG files up to 5 MB. Images are validated on the server and stored with the user record.
- Users receive in-app notifications for reservation requests, changes, decisions, cancellations, and completion.
- The account Activity page lets users open each recent activity to see its recorded details, timestamp, and a masked connection address. Vercel requests use Vercel's forwarded client IP when available; old server-loopback entries are labeled unavailable. Declined reservations include the full reason and reviewer in the requester's activity details.
- Approved and completed passes can be downloaded as branded PDFs with the FEU Roosevelt logo. Each pass has a QR code that opens online verification using its random, database-backed token; the verification page checks the current reservation status.
- Account setup and password recovery use one-use, one-hour email links.
- Time format and table density are stored per account and cached in browser storage.
- Sign-in attempts are throttled by identifier and source IP. Authenticated requests check current account status and role and expire after 12 hours.

## Database

For new installs, use `database/schema.sql`. Existing installs use `database/migrations/2026_12_feature_completion.sql` through the CLI migration runner. The migration adds usernames, avatar storage, lifecycle states, cancellation timestamps, hours, closures, notifications, reset tokens, preferences, and login-attempt storage while preserving existing reservation data.

Continue using prepared statements for user input, `textContent` for dynamic browser content, and `htmlspecialchars()` for PHP output.
