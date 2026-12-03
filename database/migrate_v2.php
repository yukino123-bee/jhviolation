<?php
declare(strict_types=1);

/**
 * Idempotent v2 migration:
 * 1. Adds category_group to violation_categories and seeds all 25 grouped JHCSC categories.
 * 2. Adds employee_id, valid_id_path, valid_id_original_name to users for verified registration.
 * 3. Creates messages table for secure internal DSA/Dean/Faculty communication.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once dirname(__DIR__) . '/config/app.php';

// Connect as root for DDL migrations
$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=%s',
    env_val('DB_HOST', '127.0.0.1'),
    env_val('DB_PORT', '3306'),
    env_val('DB_NAME', 'jhcsc_violation_alert'),
    env_val('DB_CHARSET', 'utf8mb4')
);
$pdo = new PDO($dsn, 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// 1. violation_categories.category_group
$colsCat = $pdo->query('SHOW COLUMNS FROM violation_categories')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('category_group', $colsCat, true)) {
    $pdo->exec("ALTER TABLE violation_categories ADD COLUMN category_group VARCHAR(80) NOT NULL DEFAULT 'General Violations' AFTER name");
}

// 2. users registration columns
$colsUser = $pdo->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('employee_id', $colsUser, true)) {
    $pdo->exec('ALTER TABLE users ADD COLUMN employee_id VARCHAR(50) NULL UNIQUE AFTER username');
}
if (!in_array('valid_id_path', $colsUser, true)) {
    $pdo->exec('ALTER TABLE users ADD COLUMN valid_id_path VARCHAR(255) NULL AFTER employee_id');
}
if (!in_array('valid_id_original_name', $colsUser, true)) {
    $pdo->exec('ALTER TABLE users ADD COLUMN valid_id_original_name VARCHAR(255) NULL AFTER valid_id_path');
}

// 3. messages table
$pdo->exec("
CREATE TABLE IF NOT EXISTS messages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    report_id INT UNSIGNED NULL,
    sender_id INT UNSIGNED NOT NULL,
    receiver_id INT UNSIGNED NOT NULL,
    subject VARCHAR(150) NOT NULL,
    body TEXT NOT NULL,
    read_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_msg_receiver_read (receiver_id, read_at),
    INDEX idx_msg_sender (sender_id),
    INDEX idx_msg_report (report_id),
    CONSTRAINT fk_msg_report FOREIGN KEY (report_id) REFERENCES violation_reports(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_msg_sender FOREIGN KEY (sender_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_msg_receiver FOREIGN KEY (receiver_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// 4. Seed all 25 grouped JHCSC violation categories
$groupedCategories = [
    // Academic Violations
    ['Cheating during exams', 'Academic Violations', 'grave'],
    ['Plagiarism (copying assignments/projects)', 'Academic Violations', 'grave'],
    ['Submitting fake documents', 'Academic Violations', 'grave'],
    ['Impersonation (attending exam/class for someone else)', 'Academic Violations', 'grave'],
    ['Tampering with grades or academic records', 'Academic Violations', 'grave'],

    // Attendance Violations
    ['Excessive absence', 'Attendance Violations', 'minor'],
    ['Coming late repeatedly', 'Attendance Violations', 'minor'],
    ['Leaving campus without permission during class hours', 'Attendance Violations', 'major'],

    // Behavioral / Disciplinary Violations
    ['Fighting or physical assault', 'Behavioral / Disciplinary Violations', 'grave'],
    ['Bullying or harassment', 'Behavioral / Disciplinary Violations', 'grave'],
    ['Sexual harassment', 'Behavioral / Disciplinary Violations', 'grave'],
    ['Disrespectful behavior toward staff', 'Behavioral / Disciplinary Violations', 'major'],
    ['Use of abusive or offensive language', 'Behavioral / Disciplinary Violations', 'major'],
    ['Threatening other students or staff', 'Behavioral / Disciplinary Violations', 'grave'],
    ['Disrupting classes', 'Behavioral / Disciplinary Violations', 'minor'],

    // Dress Code Violations
    ['Not wearing required uniform', 'Dress Code Violations', 'minor'],
    ['Wearing inappropriate clothing', 'Dress Code Violations', 'minor'],
    ['Not wearing ID card', 'Dress Code Violations', 'minor'],

    // Vehicle & Parking Violations
    ['Entering campus without a valid vehicle pass', 'Vehicle & Parking Violations', 'minor'],
    ['Parking in restricted areas', 'Vehicle & Parking Violations', 'minor'],
    ['Parking in staff-only zones', 'Vehicle & Parking Violations', 'minor'],
    ['Overspeeding inside campus', 'Vehicle & Parking Violations', 'major'],
    ['Riding without helmet (if two-wheeler)', 'Vehicle & Parking Violations', 'major'],
    ['Allowing others to use your vehicle pass', 'Vehicle & Parking Violations', 'major'],
    ['Creating noise pollution (loud horn, modified exhaust)', 'Vehicle & Parking Violations', 'minor'],
];

$insCat = $pdo->prepare(
    'INSERT INTO violation_categories (name, category_group, severity, description, is_active)
     VALUES (:name, :grp, :sev, :desc, 1)
     ON DUPLICATE KEY UPDATE category_group = VALUES(category_group), severity = VALUES(severity), is_active = 1'
);
foreach ($groupedCategories as [$name, $group, $sev]) {
    $insCat->execute([
        ':name' => $name,
        ':grp'  => $group,
        ':sev'  => $sev,
        ':desc' => $group . ': ' . $name,
    ]);
}

// Assign groups to the original 8 seeded categories too so everything is grouped cleanly
$origMap = [
    'Improper Uniform / Dress Code' => 'Dress Code Violations',
    'No School ID Displayed' => 'Dress Code Violations',
    'Classroom Disruption' => 'Behavioral / Disciplinary Violations',
    'Smoking / Vaping on Campus' => 'Behavioral / Disciplinary Violations',
    'Disrespect Toward Personnel' => 'Behavioral / Disciplinary Violations',
    'Vandalism / Property Damage' => 'Behavioral / Disciplinary Violations',
    'Academic Dishonesty' => 'Academic Violations',
    'Physical Altercation / Harassment' => 'Behavioral / Disciplinary Violations',
];
$updGrp = $pdo->prepare('UPDATE violation_categories SET category_group = :g WHERE name = :n');
foreach ($origMap as $n => $g) {
    $updGrp->execute([':g' => $g, ':n' => $n]);
}

// Ensure storage/uploads/valid_ids directory exists
$validIdsDir = UPLOADS_PATH . DIRECTORY_SEPARATOR . 'valid_ids';
if (!is_dir($validIdsDir)) {
    mkdir($validIdsDir, 0750, true);
}

echo "Migration v2 completed successfully.\n";
