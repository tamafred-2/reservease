-- ReservEase Seed Data — FEU Roosevelt Marikina
-- Default password for all demo accounts: Password123!

USE reservease_db;

-- 1. Synthetic demo users (all share the demo password: Password123!)
INSERT INTO users (school_id, username, first_name, middle_name, last_name, full_name, email, password_hash, role, department) VALUES
('ADMIN-001', 'admin', 'Maria Clara', NULL, 'Santos', 'Maria Clara Santos', 'admin@feuroosevelt.edu.ph', '$2y$10$vaHZM4992v1SbINfgRysMeXWlp3ZGUpDIr1bUgFlFKO0zywIReMfm', 'admin', 'Facilities & Reservation Office'),
('2023-01045', 'juan.delacruz', 'Juan', 'Reyes', 'Dela Cruz', 'Juan Dela Cruz', 'juan.delacruz@feuroosevelt.edu.ph', '$2y$10$vaHZM4992v1SbINfgRysMeXWlp3ZGUpDIr1bUgFlFKO0zywIReMfm', 'requester', 'Senior High School - STEM'),
('FAC-0218', 'elena.reyes', 'Elena', NULL, 'Reyes', 'Prof. Elena Reyes', 'elena.reyes@feuroosevelt.edu.ph', '$2y$10$vaHZM4992v1SbINfgRysMeXWlp3ZGUpDIr1bUgFlFKO0zywIReMfm', 'requester', 'College of Education'),
('2022-07812', 'mark.lim', 'Mark', 'Anthony', 'Lim', 'Mark Anthony Lim', 'mark.lim@feuroosevelt.edu.ph', '$2y$10$vaHZM4992v1SbINfgRysMeXWlp3ZGUpDIr1bUgFlFKO0zywIReMfm', 'requester', 'College of Computer Studies'),
('FAC-0320', 'sofia.garcia', 'Sofia', 'Mae', 'Garcia', 'Sofia Mae Garcia', 'sofia.garcia@feuroosevelt.edu.ph', '$2y$10$vaHZM4992v1SbINfgRysMeXWlp3ZGUpDIr1bUgFlFKO0zywIReMfm', 'requester', 'Student Affairs Office')
ON DUPLICATE KEY UPDATE
    username = VALUES(username),
    first_name = VALUES(first_name),
    middle_name = VALUES(middle_name),
    last_name = VALUES(last_name),
    full_name = VALUES(full_name);

-- 2. Buildings
INSERT INTO buildings (name, code, description) VALUES
('New Building', 'NEW', 'Main academic building housing laboratories, library, and modern classrooms'),
('Old Building', 'OLD', 'Heritage academic wing with lecture classrooms and TLE spaces'),
('Gymnasium', 'GYM', 'Multi-purpose sports and assembly complex')
ON DUPLICATE KEY UPDATE description = VALUES(description);

-- 3. Facilities (Building -> Floor -> Facility Type)
INSERT INTO facilities (building_id, floor_label, facility_type, name, room_code, capacity, description) VALUES
((SELECT id FROM buildings WHERE code = 'NEW'), '1st Floor', 'Library', 'FEU Roosevelt Main Library', 'NEW-101', 80, 'Quiet study zones, group discussion pods, and multimedia stations'),
((SELECT id FROM buildings WHERE code = 'NEW'), '2nd Floor', 'Computer Laboratory', 'Computer Lab A (Programming & IT)', 'NEW-201', 45, '45 desktop workstations with projector and high-speed LAN'),
((SELECT id FROM buildings WHERE code = 'NEW'), '2nd Floor', 'Computer Laboratory', 'Computer Lab B (Multimedia)', 'NEW-202', 40, '40 workstations configured for design and multimedia classes'),
((SELECT id FROM buildings WHERE code = 'NEW'), '3rd Floor', 'Chemistry Laboratory', 'Chemistry Laboratory 1', 'NEW-301', 35, 'Fume hoods, titration benches, and safety eyewash stations'),
((SELECT id FROM buildings WHERE code = 'NEW'), '3rd Floor', 'Physics Laboratory', 'Physics Laboratory 1', 'NEW-302', 35, 'Optics, mechanics, and electronics experiment benches'),
((SELECT id FROM buildings WHERE code = 'NEW'), '4th Floor', 'Classroom', 'Lecture Room 401', 'NEW-401', 50, 'Air-conditioned lecture room with smart TV'),
((SELECT id FROM buildings WHERE code = 'OLD'), '1st Floor', 'TLE Laboratory', 'TLE Culinary & Home Economics Lab', 'OLD-102', 30, 'Commercial kitchen stations and demonstration counter'),
((SELECT id FROM buildings WHERE code = 'OLD'), '2nd Floor', 'Classroom', 'Classroom 204', 'OLD-204', 45, 'Standard classroom with whiteboard and projector'),
((SELECT id FROM buildings WHERE code = 'OLD'), '2nd Floor', 'Classroom', 'Classroom 205', 'OLD-205', 45, 'Standard classroom with whiteboard and projector'),
((SELECT id FROM buildings WHERE code = 'GYM'), 'Ground Floor', 'Gymnasium', 'FEU Roosevelt Covered Gymnasium', 'GYM-001', 500, 'Full-court basketball/volleyball arena, stage, and sound system')
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- 4. Sample Reservations (relative to current date)
INSERT INTO reservations (user_id, facility_id, reservation_date, start_time, end_time, purpose, attendees_count, status, rejection_reason, reference_code, pass_token, reviewed_by, reviewed_at)
SELECT
    u.id,
    f.id,
    DATE_ADD(CURDATE(), INTERVAL 1 DAY),
    '09:00:00',
    '11:00:00',
    'STEM Robotics & Coding Workshop',
    38,
    'approved',
    NULL,
    'FEUR-2026-0001',
    SHA2(CONCAT(UUID(), RAND(), NOW()), 256),
    a.id,
    NOW()
FROM users u, facilities f, users a
WHERE u.email = 'juan.delacruz@feuroosevelt.edu.ph'
  AND f.room_code = 'NEW-201'
  AND a.email = 'admin@feuroosevelt.edu.ph'
  AND NOT EXISTS (SELECT 1 FROM reservations WHERE reference_code = 'FEUR-2026-0001');

INSERT INTO reservations (user_id, facility_id, reservation_date, start_time, end_time, purpose, attendees_count, status, rejection_reason, reference_code, reviewed_by, reviewed_at)
SELECT
    u.id,
    f.id,
    DATE_ADD(CURDATE(), INTERVAL 1 DAY),
    '13:00:00',
    '15:00:00',
    'IT Club Hackathon Prep (Pending Review)',
    25,
    'pending',
    NULL,
    NULL,
    NULL,
    NULL
FROM users u, facilities f
WHERE u.email = 'elena.reyes@feuroosevelt.edu.ph'
  AND f.room_code = 'NEW-201'
  AND NOT EXISTS (
      SELECT 1 FROM reservations
      WHERE facility_id = f.id
        AND reservation_date = DATE_ADD(CURDATE(), INTERVAL 1 DAY)
        AND start_time = '13:00:00'
  );

-- Completed reservation: lets the admin and requester exercise the completed history and pass view.
INSERT INTO reservations (user_id, facility_id, reservation_date, start_time, end_time, purpose, attendees_count, status, rejection_reason, reference_code, pass_token, reviewed_by, reviewed_at)
SELECT u.id, f.id, DATE_SUB(CURDATE(), INTERVAL 1 DAY), '10:00:00', '12:00:00',
       'Computer Science Project Consultation', 12, 'completed', NULL, 'FEUR-DEMO-DONE', SHA2(CONCAT(UUID(), RAND(), NOW()), 256), a.id, NOW()
FROM users u, facilities f, users a
WHERE u.username = 'mark.lim' AND f.room_code = 'NEW-202' AND a.username = 'admin'
  AND NOT EXISTS (SELECT 1 FROM reservations WHERE reference_code = 'FEUR-DEMO-DONE');

-- Cancelled reservation: demonstrates cancellation history in the requester and admin views.
INSERT INTO reservations (user_id, facility_id, reservation_date, start_time, end_time, purpose, attendees_count, status, cancelled_at)
SELECT u.id, f.id, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '14:00:00', '16:00:00',
       'Student Services Planning Meeting', 18, 'cancelled', NOW()
FROM users u, facilities f
WHERE u.username = 'sofia.garcia' AND f.room_code = 'OLD-204'
  AND NOT EXISTS (
      SELECT 1 FROM reservations r
      WHERE r.user_id = u.id AND r.facility_id = f.id
        AND r.reservation_date = DATE_ADD(CURDATE(), INTERVAL 3 DAY)
        AND r.start_time = '14:00:00' AND r.status = 'cancelled'
  );

INSERT INTO reservations (user_id, facility_id, reservation_date, start_time, end_time, purpose, attendees_count, status, rejection_reason, reference_code, reviewed_by, reviewed_at)
SELECT
    u.id,
    f.id,
    DATE_ADD(CURDATE(), INTERVAL 2 DAY),
    '08:00:00',
    '10:00:00',
    'Intramurals Opening Rehearsal',
    120,
    'declined',
    'Gymnasium floor maintenance is scheduled during this morning window. Please rebook for the afternoon.',
    NULL,
    a.id,
    NOW()
FROM users u, facilities f, users a
WHERE u.email = 'juan.delacruz@feuroosevelt.edu.ph'
  AND f.room_code = 'GYM-001'
  AND a.email = 'admin@feuroosevelt.edu.ph'
  AND NOT EXISTS (
      SELECT 1 FROM reservations
      WHERE facility_id = f.id
        AND reservation_date = DATE_ADD(CURDATE(), INTERVAL 2 DAY)
        AND start_time = '08:00:00'
  );
