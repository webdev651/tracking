<?php
/**
 * Idempotent Database Migration Script
 * 
 * Creates missing tables/columns for the full attendance system.
 * NEVER drops tables or deletes data. Safe to run multiple times.
 * 
 * Optional: creates first admin user if none exists.
 * 
 * Usage: php migrate.php [--create-admin]
 */

$createAdmin = in_array('--create-admin', $argv, true);

require_once __DIR__ . '/../config/database.php';

echo "=== QR Code Teacher Attendance System — Database Migration ===\n\n";

try {
    $pdo = getDbConnection();
    $pdo->exec("SET NAMES utf8mb4");
    echo "Connected to database: teacher_attendance\n\n";

    // 1) admins table
    echo "Creating table: admins ...\n";
    $pdo->exec("CREATE TABLE IF NOT EXISTS `admins` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `username` varchar(50) NOT NULL,
      `email` varchar(150) NOT NULL,
      `password` varchar(255) NOT NULL,
      `role` enum('super_admin','admin','operator') NOT NULL DEFAULT 'admin',
      `is_active` tinyint(1) NOT NULL DEFAULT '1',
      `last_login` timestamp NULL DEFAULT NULL,
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uq_admins_username` (`username`),
      UNIQUE KEY `uq_admins_email` (`email`),
      KEY `idx_admins_active` (`is_active`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 2) Ensure teachers table has profile columns (additive only)
    echo "Ensuring teachers table has profile columns ...\n";
    $cols = $pdo->query("SHOW COLUMNS FROM `teachers`")->fetchAll(PDO::FETCH_ASSOC);
    $colNames = array_column($cols, 'Field');
    
    $addCols = [
        ['employee_id', "varchar(30) DEFAULT NULL"],
        ['first_name', "varchar(100) DEFAULT NULL"],
        ['middle_name', "varchar(100) DEFAULT NULL"],
        ['last_name', "varchar(100) DEFAULT NULL"],
        ['phone', "varchar(30) DEFAULT NULL"],
        ['profile_image', "varchar(255) DEFAULT NULL"],
        ['approved_by', "int(11) DEFAULT NULL"],
        ['approved_at', "timestamp NULL DEFAULT NULL"],
        ['deactivated_at', "timestamp NULL DEFAULT NULL"],
        ['deactivated_by', "int(11) DEFAULT NULL"],
    ];
    
    foreach ($addCols as [$col, $def]) {
        if (!in_array($col, $colNames, true)) {
            $pdo->exec("ALTER TABLE `teachers` ADD COLUMN `$col` $def");
            echo "  + Added column: $col\n";
        }
    }
    
    // Add foreign keys for approved_by/deactivated_by if missing
    echo "Adding foreign keys for teachers.approved_by/deactivated_by if missing ...\n";
    $fks = $pdo->query("SHOW CREATE TABLE `teachers`")->fetch(PDO::FETCH_ASSOC)['Create Table'];
    if (strpos($fks, 'fk_teachers_approved_by') === false) {
        try {
            $pdo->exec("ALTER TABLE `teachers` ADD CONSTRAINT `fk_teachers_approved_by` FOREIGN KEY (`approved_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL");
        } catch (PDOException $e) { /* ignore if already exists */ }
    }
    if (strpos($fks, 'fk_teachers_deactivated_by') === false) {
        try {
            $pdo->exec("ALTER TABLE `teachers` ADD CONSTRAINT `fk_teachers_deactivated_by` FOREIGN KEY (`deactivated_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL");
        } catch (PDOException $e) { /* ignore */ }
    }

    // 3) subjects table
    echo "Creating table: subjects ...\n";
    $pdo->exec("CREATE TABLE IF NOT EXISTS `subjects` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `code` varchar(20) NOT NULL,
      `name` varchar(150) NOT NULL,
      `units` int(11) DEFAULT NULL,
      `department_id` int(11) DEFAULT NULL,
      `is_active` tinyint(1) NOT NULL DEFAULT '1',
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uq_subjects_code` (`code`),
      KEY `fk_subjects_department` (`department_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // ensure department_id + FK on older installs
    $cols = $pdo->query("SHOW COLUMNS FROM `subjects`")->fetchAll(PDO::FETCH_ASSOC);
    $colNames = array_column($cols, 'Field');
    if (!in_array('department_id', $colNames, true)) {
        $pdo->exec("ALTER TABLE `subjects` ADD COLUMN `department_id` int(11) DEFAULT NULL");
        echo "  + Added column: subjects.department_id\n";
    }
    $fkRow = $pdo->query(
        "SELECT CONSTRAINT_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_subjects_department'"
    )->fetch();
    if (!$fkRow) {
        try {
            $pdo->exec("ALTER TABLE `subjects` ADD CONSTRAINT `fk_subjects_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL");
            echo "  + Added FK fk_subjects_department\n";
        } catch (PDOException $e) { /* ignore */ }
    }

    // 3b) ensure teacher_assignments effective-date columns on older installs
    $cols = $pdo->query("SHOW COLUMNS FROM `teacher_assignments`")->fetchAll(PDO::FETCH_ASSOC);
    $colNames = array_column($cols, 'Field');
    foreach ([
        ['effective_from', "date DEFAULT NULL"],
        ['effective_to', "date DEFAULT NULL"],
    ] as [$col, $def]) {
        if (!in_array($col, $colNames, true)) {
            $pdo->exec("ALTER TABLE `teacher_assignments` ADD COLUMN `$col` $def");
            echo "  + Added column: teacher_assignments.$col\n";
        }
    }

    // 4) sections table
    echo "Creating table: sections ...\n";
    $pdo->exec("CREATE TABLE IF NOT EXISTS `sections` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `name` varchar(50) NOT NULL,
      `grade_level` varchar(20) DEFAULT NULL,
      `is_active` tinyint(1) NOT NULL DEFAULT '1',
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uq_sections_name` (`name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 5) rooms table
    echo "Creating table: rooms ...\n";
    $pdo->exec("CREATE TABLE IF NOT EXISTS `rooms` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `name` varchar(50) NOT NULL,
      `building` varchar(50) DEFAULT NULL,
      `capacity` int(11) DEFAULT NULL,
      `is_active` tinyint(1) NOT NULL DEFAULT '1',
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uq_rooms_name` (`name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 6) teacher_subjects (many-to-many)
    echo "Creating table: teacher_subjects ...\n";
    $pdo->exec("CREATE TABLE IF NOT EXISTS `teacher_subjects` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `teacher_id` int(11) NOT NULL,
      `subject_id` int(11) NOT NULL,
      `assigned_by` int(11) DEFAULT NULL,
      `assigned_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uq_teacher_subject` (`teacher_id`,`subject_id`),
      KEY `fk_ts_subject` (`subject_id`),
      KEY `fk_ts_assigned` (`assigned_by`),
      CONSTRAINT `fk_ts_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE,
      CONSTRAINT `fk_ts_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE,
      CONSTRAINT `fk_ts_assigned` FOREIGN KEY (`assigned_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 7) teacher_assignments (subject+section+room per teacher)
    echo "Creating table: teacher_assignments ...\n";
    $pdo->exec("CREATE TABLE IF NOT EXISTS `teacher_assignments` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `teacher_id` int(11) NOT NULL,
      `subject_id` int(11) NOT NULL,
      `section_id` int(11) NOT NULL,
      `room_id` int(11) DEFAULT NULL,
      `semester` varchar(20) DEFAULT NULL,
      `school_year` varchar(20) DEFAULT NULL,
      `effective_from` date DEFAULT NULL,
      `effective_to` date DEFAULT NULL,
      `is_active` tinyint(1) NOT NULL DEFAULT '1',
      `assigned_by` int(11) DEFAULT NULL,
      `assigned_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `fk_ta_teacher` (`teacher_id`),
      KEY `fk_ta_subject` (`subject_id`),
      KEY `fk_ta_section` (`section_id`),
      KEY `fk_ta_room` (`room_id`),
      KEY `fk_ta_assigned` (`assigned_by`),
      CONSTRAINT `fk_ta_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE,
      CONSTRAINT `fk_ta_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE,
      CONSTRAINT `fk_ta_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE CASCADE,
      CONSTRAINT `fk_ta_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE SET NULL,
      CONSTRAINT `fk_ta_assigned` FOREIGN KEY (`assigned_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 8) teaching_schedules
    echo "Creating table: teaching_schedules ...\n";
    $pdo->exec("CREATE TABLE IF NOT EXISTS `teaching_schedules` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `assignment_id` int(11) NOT NULL,
      `day_of_week` enum('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday') NOT NULL,
      `start_time` time NOT NULL,
      `end_time` time NOT NULL,
      `is_active` tinyint(1) NOT NULL DEFAULT '1',
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `fk_sched_assignment` (`assignment_id`),
      CONSTRAINT `fk_sched_assignment` FOREIGN KEY (`assignment_id`) REFERENCES `teacher_assignments` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 9) substitute_assignments
    echo "Creating table: substitute_assignments ...\n";
    $pdo->exec("CREATE TABLE IF NOT EXISTS `substitute_assignments` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `original_teacher_id` int(11) NOT NULL,
      `substitute_teacher_id` int(11) NOT NULL,
      `subject_id` int(11) NOT NULL,
      `section_id` int(11) NOT NULL,
      `room_id` int(11) DEFAULT NULL,
      `schedule_id` int(11) DEFAULT NULL,
      `substitute_date` date NOT NULL,
      `reason` text DEFAULT NULL,
      `created_by` int(11) DEFAULT NULL,
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `fk_sub_orig` (`original_teacher_id`),
      KEY `fk_sub_sub` (`substitute_teacher_id`),
      KEY `fk_sub_subject` (`subject_id`),
      KEY `fk_sub_section` (`section_id`),
      KEY `fk_sub_room` (`room_id`),
      KEY `fk_sub_sched` (`schedule_id`),
      KEY `fk_sub_created` (`created_by`),
      CONSTRAINT `fk_sub_orig` FOREIGN KEY (`original_teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE,
      CONSTRAINT `fk_sub_sub` FOREIGN KEY (`substitute_teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE,
      CONSTRAINT `fk_sub_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE,
      CONSTRAINT `fk_sub_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE CASCADE,
      CONSTRAINT `fk_sub_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE SET NULL,
      CONSTRAINT `fk_sub_sched` FOREIGN KEY (`schedule_id`) REFERENCES `teaching_schedules` (`id`) ON DELETE SET NULL,
      CONSTRAINT `fk_sub_created` FOREIGN KEY (`created_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 10) qr_codes (secure token hashes)
    echo "Creating table: qr_codes ...\n";
    $pdo->exec("CREATE TABLE IF NOT EXISTS `qr_codes` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `token_hash` varchar(64) NOT NULL,
      `name` varchar(150) DEFAULT NULL,
      `status` enum('active','inactive','expired','revoked') NOT NULL DEFAULT 'inactive',
      `expires_at` datetime DEFAULT NULL,
      `max_uses` int(11) DEFAULT NULL,
      `use_count` int(11) NOT NULL DEFAULT '0',
      `created_by` int(11) DEFAULT NULL,
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `last_used_at` timestamp NULL DEFAULT NULL,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uq_qr_token` (`token_hash`),
      KEY `idx_qr_status` (`status`),
      KEY `idx_qr_expires` (`expires_at`),
      KEY `fk_qr_created` (`created_by`),
      CONSTRAINT `fk_qr_created` FOREIGN KEY (`created_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 11) attendance_logs (detailed scan trail)
    echo "Creating table: attendance_logs ...\n";
    $pdo->exec("CREATE TABLE IF NOT EXISTS `attendance_logs` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `teacher_id` int(11) NOT NULL,
      `qr_code_id` int(11) DEFAULT NULL,
      `scan_timestamp` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `latitude` decimal(10,8) NOT NULL,
      `longitude` decimal(11,8) NOT NULL,
      `gps_accuracy` decimal(8,2) DEFAULT NULL,
      `distance_meters` decimal(8,2) NOT NULL,
      `validation_result` enum('success','invalid_qr','expired_qr','inactive_qr','outside_geofence','duplicate','schedule_mismatch','error') NOT NULL,
      `error_message` text DEFAULT NULL,
      `ip_address` varchar(45) DEFAULT NULL,
      `user_agent` text DEFAULT NULL,
      PRIMARY KEY (`id`),
      KEY `fk_log_teacher` (`teacher_id`),
      KEY `fk_log_qr` (`qr_code_id`),
      KEY `idx_log_scan` (`scan_timestamp`),
      CONSTRAINT `fk_log_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE,
      CONSTRAINT `fk_log_qr` FOREIGN KEY (`qr_code_id`) REFERENCES `qr_codes` (`id`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 12) attendance_corrections
    echo "Creating table: attendance_corrections ...\n";
    $pdo->exec("CREATE TABLE IF NOT EXISTS `attendance_corrections` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `attendance_id` int(11) NOT NULL,
      `original_status` varchar(50) NOT NULL,
      `corrected_status` varchar(50) NOT NULL,
      `original_time_in` timestamp NULL DEFAULT NULL,
      `original_time_out` timestamp NULL DEFAULT NULL,
      `requested_time_in` timestamp NULL DEFAULT NULL,
      `requested_time_out` varchar(20) DEFAULT NULL,
      `reason` text NOT NULL,
      `requested_by` int(11) DEFAULT NULL,
      `approved_by` int(11) DEFAULT NULL,
      `approved_at` timestamp NULL DEFAULT NULL,
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `fk_corr_att` (`attendance_id`),
      KEY `fk_corr_req` (`requested_by`),
      KEY `fk_corr_app` (`approved_by`),
      CONSTRAINT `fk_corr_att` FOREIGN KEY (`attendance_id`) REFERENCES `attendance_records` (`id`) ON DELETE CASCADE,
      CONSTRAINT `fk_corr_req` FOREIGN KEY (`requested_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL,
      CONSTRAINT `fk_corr_app` FOREIGN KEY (`approved_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 13) attendance_approvals (for corrections/approvals workflow)
    echo "Creating table: attendance_approvals ...\n";
    $pdo->exec("CREATE TABLE IF NOT EXISTS `attendance_approvals` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `attendance_id` int(11) NOT NULL,
      `approved_by` int(11) NOT NULL,
      `approved_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `notes` text DEFAULT NULL,
      PRIMARY KEY (`id`),
      KEY `fk_appr_att` (`attendance_id`),
      KEY `fk_appr_admin` (`approved_by`),
      CONSTRAINT `fk_appr_att` FOREIGN KEY (`attendance_id`) REFERENCES `attendance_records` (`id`) ON DELETE CASCADE,
      CONSTRAINT `fk_appr_admin` FOREIGN KEY (`approved_by`) REFERENCES `admins` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 13b) schedule_exceptions (cancelled / reassigned classes)
    echo "Creating table: schedule_exceptions ...\n";
    $pdo->exec("CREATE TABLE IF NOT EXISTS `schedule_exceptions` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `schedule_id` int(11) NOT NULL,
      `exception_date` date NOT NULL,
      `type` enum('cancelled','rescheduled') NOT NULL DEFAULT 'cancelled',
      `note` varchar(255) DEFAULT NULL,
      `created_by` int(11) DEFAULT NULL,
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uq_schedule_exception` (`schedule_id`,`exception_date`),
      KEY `fk_exc_sched` (`schedule_id`),
      KEY `fk_exc_created` (`created_by`),
      CONSTRAINT `fk_exc_sched` FOREIGN KEY (`schedule_id`) REFERENCES `teaching_schedules` (`id`) ON DELETE CASCADE,
      CONSTRAINT `fk_exc_created` FOREIGN KEY (`created_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 14) audit_logs
    echo "Creating table: audit_logs ...\n";
    $pdo->exec("CREATE TABLE IF NOT EXISTS `audit_logs` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `actor_type` enum('admin','teacher','system') NOT NULL DEFAULT 'system',
      `actor_id` int(11) DEFAULT NULL,
      `action` varchar(100) NOT NULL,
      `target_type` varchar(50) DEFAULT NULL,
      `target_id` int(11) DEFAULT NULL,
      `details` text DEFAULT NULL,
      `ip_address` varchar(45) DEFAULT NULL,
      `user_agent` text DEFAULT NULL,
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_audit_actor` (`actor_type`,`actor_id`),
      KEY `idx_audit_target` (`target_type`,`target_id`),
      KEY `idx_audit_created` (`created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 15) system_settings
    echo "Creating table: system_settings ...\n";
    $pdo->exec("CREATE TABLE IF NOT EXISTS `system_settings` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `setting_key` varchar(100) NOT NULL,
      `setting_value` text DEFAULT NULL,
      `description` text DEFAULT NULL,
      `updated_by` int(11) DEFAULT NULL,
      `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uq_setting_key` (`setting_key`),
      KEY `fk_settings_updated` (`updated_by`),
      CONSTRAINT `fk_settings_updated` FOREIGN KEY (`updated_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Seed default settings (idempotent: inserts only missing keys)
    echo "Ensuring default system_settings ...\n";
    $stmt = $pdo->prepare("INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`, `description`) VALUES (?, ?, ?)");
    $defaults = [
        ['attendance_arrival_time', '08:00', 'Expected arrival time (HH:MM)'],
        ['attendance_grace_period_minutes', '15', 'Grace period in minutes after schedule start before marking Late'],
        ['absence_cutoff_minutes', '30', 'Minutes after schedule start before marking Absent'],
        ['attendance_scan_early_minutes', '30', 'Minutes before schedule start when scanning opens'],
        ['attendance_scan_until_minutes', '30', 'Minutes after schedule end when scanning closes'],
        ['auto_timeout_enabled', '1', 'Enable automatic time-out via scheduled task'],
        ['auto_timeout_after_minutes', '0', 'Minutes after schedule end for automatic time-out (0 = exactly at end time)'],
        ['max_gps_accuracy_meters', '100', 'Maximum accepted GPS accuracy in meters'],
        ['login_max_attempts', '5', 'Max failed login attempts before lockout'],
        ['login_lockout_minutes', '15', 'Login lockout duration in minutes'],
        ['school_name', 'Talisay City College', 'Official school name'],
        ['school_address', 'Talisay City, Cebu', 'Official school address'],
        ['qr_default_expiry_days', '30', 'Default QR code validity in days when no expiry is set'],
        ['registration_enabled', '1', 'Allow public teacher registration'],
    ];
    foreach ($defaults as $row) { $stmt->execute($row); }
    echo "  + system_settings ready\n";

    // Seed sample subjects/sections/rooms if empty
    foreach (['subjects','sections','rooms'] as $t) {
        $cnt = $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
        if ($cnt == 0 && $t === 'subjects') {
            $pdo->exec("INSERT INTO `subjects` (`code`,`name`,`units`) VALUES ('MATH101','Mathematics 101',3),('SCI101','Science 101',3),('ENG101','English 101',3),('HIST101','History 101',3),('CS101','Computer Science 101',3)");
            echo "  + Seeded subjects\n";
        }
        if ($cnt == 0 && $t === 'sections') {
            $pdo->exec("INSERT INTO `sections` (`name`,`grade_level`) VALUES ('Grade 7 - St. Peter','Grade 7'),('Grade 8 - St. Paul','Grade 8'),('Grade 9 - St. John','Grade 9'),('Grade 10 - St. Mary','Grade 10')");
            echo "  + Seeded sections\n";
        }
        if ($cnt == 0 && $t === 'rooms') {
            $pdo->exec("INSERT INTO `rooms` (`name`,`building`,`capacity`) VALUES ('Room 101','Main Building',40),('Room 102','Main Building',40),('Room 201','Main Building',35),('Lab 1','Science Building',30)");
            echo "  + Seeded rooms\n";
        }
    }

    // Optional: create first admin if none exists
    if ($createAdmin) {
        $cnt = $pdo->query("SELECT COUNT(*) FROM `admins` WHERE `is_active`=1")->fetchColumn();
        if ($cnt == 0) {
            $user = 'admin';
            $email = 'admin@tcc.edu';
            $pass = strtoupper(substr(bin2hex(random_bytes(8)), 0, 8)) . '!aB1';
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO `admins` (`username`,`email`,`password`,`role`,`is_active`) VALUES (?,?,?,?,1)");
            $stmt->execute([$user, $email, $hash, 'super_admin']);
            echo "\n*** First admin created ***\n";
            echo "    username : $user\n";
            echo "    email    : $email\n";
            echo "    password : $pass\n";
            echo "    (generated once — it is NOT stored in plaintext; change it after login)\n";
        } else {
            echo "\nAdmins already exist; skipping --create-admin.\n";
        }
    }

    // 16) attendance_records schema upgrade (add columns if missing)
    echo "Upgrading attendance_records schema (additive only) ...\n";
    $cols = $pdo->query("SHOW COLUMNS FROM `attendance_records`")->fetchAll(PDO::FETCH_ASSOC);
    $colNames = array_column($cols, 'Field');
    
    $addCols = [
        ['record_type', "enum('scan_log','attendance') NOT NULL DEFAULT 'scan_log'"],
        ['attendance_date', "date GENERATED ALWAYS AS (DATE(scan_timestamp)) STORED"],
        ['time_in', "timestamp NULL DEFAULT NULL"],
        ['time_out', "timestamp NULL DEFAULT NULL"],
        ['time_out_source', "enum('scan','auto','admin') NULL DEFAULT NULL"],
        ['classification', "enum('Present','Late','Substitute Present','Substitute Late','Absent') DEFAULT NULL"],
        ['schedule_id', "int(11) DEFAULT NULL"],
        ['assignment_id', "int(11) DEFAULT NULL"],
        ['subject_id', "int(11) DEFAULT NULL"],
        ['section_id', "int(11) DEFAULT NULL"],
        ['room_id', "int(11) DEFAULT NULL"],
        ['is_substitute', "tinyint(1) NOT NULL DEFAULT '0'"],
        ['substitute_id', "int(11) DEFAULT NULL"],
        ['gps_accuracy', "decimal(8,2) DEFAULT NULL"],
        ['qr_code_id', "int(11) DEFAULT NULL"],
        ['verified_by', "int(11) DEFAULT NULL"],
        ['verified_at', "timestamp NULL DEFAULT NULL"],
        ['auto_timeout', "tinyint(1) DEFAULT '0'"],
        ['updated_at', "timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP"],
    ];
    
    foreach ($addCols as [$col, $def]) {
        if (!in_array($col, $colNames, true)) {
            $pdo->exec("ALTER TABLE `attendance_records` ADD COLUMN `$col` $def");
            echo "  + Added column: $col\n";
        }
    }

    // Extend the status enum to include all classification values (idempotent MODIFY)
    $statusCol = null;
    foreach ($cols as $c) { if ($c['Field'] === 'status') { $statusCol = $c; break; } }
    if ($statusCol && strpos($statusCol['Type'], 'Substitute') === false) {
        $pdo->exec("ALTER TABLE `attendance_records` MODIFY `status` enum('Present','Late','Absent','Substitute Present','Substitute Late','Outside Geofence','Duplicate','Failed') NOT NULL DEFAULT 'Present'");
        echo "  + Extended status enum (legacy values preserved)\n";
    }

    // Duplicate-prevention unique key (teacher + date + schedule); NULL schedule rows (legacy scan logs) stay allowed
    $idx = $pdo->query("SHOW INDEX FROM `attendance_records` WHERE Key_name = 'uq_attendance_dedup'")->fetch();
    if (!$idx) {
        try {
            $pdo->exec("ALTER TABLE `attendance_records` ADD UNIQUE KEY `uq_attendance_dedup` (`teacher_id`,`attendance_date`,`schedule_id`)");
            echo "  + Added unique key uq_attendance_dedup\n";
        } catch (PDOException $e) {
            echo "  ! Could not add uq_attendance_dedup (likely duplicate rows exist): " . $e->getMessage() . "\n";
        }
    }

    // 17) Ensure geofence_locations has max_accuracy_meters
    echo "Ensuring geofence_locations has max_accuracy_meters ...\n";
    $cols = $pdo->query("SHOW COLUMNS FROM `geofence_locations`")->fetchAll(PDO::FETCH_ASSOC);
    $colNames = array_column($cols, 'Field');
    if (!in_array('max_accuracy_meters', $colNames, true)) {
        $pdo->exec("ALTER TABLE `geofence_locations` ADD COLUMN `max_accuracy_meters` int(11) DEFAULT 100");
        echo "  + Added column: max_accuracy_meters\n";
    }

    // 18) Ensure attendance_corrections has requested-time columns (older installs)
    echo "Ensuring attendance_corrections columns ...\n";
    $cols = $pdo->query("SHOW COLUMNS FROM `attendance_corrections`")->fetchAll(PDO::FETCH_ASSOC);
    $colNames = array_column($cols, 'Field');
    foreach ([
        ['original_time_in', "timestamp NULL DEFAULT NULL"],
        ['original_time_out', "timestamp NULL DEFAULT NULL"],
        ['requested_time_in', "timestamp NULL DEFAULT NULL"],
        ['requested_time_out', "varchar(20) DEFAULT NULL"],
    ] as [$col, $def]) {
        if (!in_array($col, $colNames, true)) {
            $pdo->exec("ALTER TABLE `attendance_corrections` ADD COLUMN `$col` $def");
            echo "  + Added column: attendance_corrections.$col\n";
        }
    }

    // 18b) Repair the corrections FK: requested_by must reference admins (corrections are admin-initiated)
    $fkRow = $pdo->query(
        "SELECT REFERENCED_TABLE_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_corr_req'"
    )->fetch();
    if ($fkRow && $fkRow['REFERENCED_TABLE_NAME'] !== 'admins') {
        $pdo->exec("ALTER TABLE `attendance_corrections` DROP FOREIGN KEY `fk_corr_req`");
        $pdo->exec("ALTER TABLE `attendance_corrections` ADD CONSTRAINT `fk_corr_req` FOREIGN KEY (`requested_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL");
        echo "  + Repaired fk_corr_req to reference admins\n";
    }

    // 19) Ensure authentication_logs supports both user types + actions + lockout queries
    echo "Ensuring authentication_logs columns ...\n";
    $cols = $pdo->query("SHOW COLUMNS FROM `authentication_logs`")->fetchAll(PDO::FETCH_ASSOC);
    $colNames = array_column($cols, 'Field');
    foreach ([
        ['user_type', "enum('teacher','admin') NOT NULL DEFAULT 'teacher'"],
        ['action', "varchar(50) DEFAULT NULL"],
        ['email_attempted', "varchar(150) DEFAULT NULL"],
    ] as [$col, $def]) {
        if (!in_array($col, $colNames, true)) {
            $pdo->exec("ALTER TABLE `authentication_logs` ADD COLUMN `$col` $def");
            echo "  + Added column: authentication_logs.$col\n";
        }
    }
    $idx = $pdo->query("SHOW INDEX FROM `authentication_logs` WHERE Key_name = 'idx_auth_lockout'")->fetch();
    if (!$idx) {
        try {
            $pdo->exec("ALTER TABLE `authentication_logs` ADD KEY `idx_auth_lockout` (`email_attempted`,`ip_address`,`created_at`)");
            echo "  + Added key idx_auth_lockout\n";
        } catch (PDOException $e) { /* non-fatal */ }
    }

    echo "\n=== Migration completed successfully. ===\n";
    echo "Next steps:\n";
    echo "1) If you need an admin account, run: php migrate.php --create-admin\n";
    echo "2) Open admin portal at: http://localhost/tracking/admin/\n";
    echo "3) Configure geofence at: admin/geofence.php\n";
    echo "4) Generate QR codes at: admin/qr-codes.php\n";

} catch (PDOException $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
