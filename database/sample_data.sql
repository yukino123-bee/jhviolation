-- JHCSC Violation Alert System
-- Synthetic Reference Data (NO real student records)
-- For demo user accounts with runtime-generated password_hash() values, run: php database/seed.php

USE jhcsc_violation_alert;

INSERT INTO roles (id, name, label, description) VALUES
(1, 'admin_dsa', 'Administrator / DSA', 'Student Discipline Affairs and System Administrator with verification, user, student, report, audit, and backup permissions.'),
(2, 'faculty_staff', 'Faculty', 'Authorized campus faculty members who can submit student violation reports and track their own submissions.'),
(3, 'dean', 'Dean', 'Department Dean who receives verified violation notifications and reviews authorized department records and analytics.'),
(4, 'student', 'Student', 'Restricted student account with access only to own profile and institution-approved violation status.'),
(5, 'security', 'Security', 'Authorized campus security personnel who can submit student violation reports and track their own submissions.');

INSERT INTO departments (id, code, name, is_active) VALUES
(1, 'SCS', 'School of Computing Studies', 1);

INSERT INTO violation_categories (id, name, severity, description, is_active) VALUES
(1, 'Improper Uniform / Dress Code', 'minor', 'Failure to observe prescribed campus uniform or dress code guidelines.', 1),
(2, 'No School ID Displayed', 'minor', 'Entering or staying on campus without a visible valid student ID.', 1),
(3, 'Classroom Disruption', 'minor', 'Disruptive conduct interfering with academic instruction.', 1),
(4, 'Smoking / Vaping on Campus', 'major', 'Use of tobacco or electronic cigarettes within campus premises.', 1),
(5, 'Disrespect Toward Personnel', 'major', 'Rude, abusive, or disrespectful conduct toward faculty, staff, or security.', 1),
(6, 'Vandalism / Property Damage', 'major', 'Intentional damage or defacement of college property.', 1),
(7, 'Academic Dishonesty', 'grave', 'Cheating, plagiarism, or falsification of academic work.', 1),
(8, 'Physical Altercation / Harassment', 'grave', 'Fighting, threats, bullying, or harassment on campus.', 1);

INSERT INTO system_settings (setting_key, setting_value) VALUES
('institution_name', 'Josefina H. Cerilles State College (JHCSC)'),
('in_system_notifications_enabled', '1'),
('email_notifications_enabled', '0'),
('student_portal_default_access', '0'),
('evidence_uploads_enabled', '1'),
('max_login_attempts', '5'),
('lockout_minutes', '15');
