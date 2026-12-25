
-- ============================================
-- GRADEXA DATABASE SCHEMA
-- Graduation Announcement Application
-- Compatible with MariaDB 10.4+
-- ============================================

CREATE TABLE IF NOT EXISTS `admin_users` (
    `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(50) NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `nama` VARCHAR(100) NOT NULL,
    `role` ENUM('admin','guru') NOT NULL DEFAULT 'guru',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `last_login` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS `admin_activity_logs` (
    `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `admin_id` BIGINT(20) UNSIGNED NOT NULL,
    `action` VARCHAR(100) NOT NULL,
    `description` TEXT DEFAULT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_admin_id` (`admin_id`),
    KEY `idx_created_at` (`created_at`),
    CONSTRAINT `fk_activity_admin`
        FOREIGN KEY (`admin_id`) REFERENCES `admin_users` (`id`)
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS `graduation_periods` (
    `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `tahun` YEAR(4) NOT NULL,
    `tahun_ajaran` VARCHAR(20) NOT NULL,
    `nama_periode` VARCHAR(100) DEFAULT NULL,
    `announcement_at` DATETIME DEFAULT NULL,
    `is_published` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_tahun` (`tahun`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS `students` (
    `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `nisn` CHAR(10) NOT NULL,
    `nama` VARCHAR(150) NOT NULL,
    `jenis_kelamin` ENUM('L','P') NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `nisn` (`nisn`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS `student_enrollments` (
    `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `student_id` BIGINT(20) UNSIGNED NOT NULL,
    `period_id` BIGINT(20) UNSIGNED NOT NULL,
    `kelas` VARCHAR(30) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_student_period` (`student_id`, `period_id`),
    KEY `fk_enrollment_period` (`period_id`),
    CONSTRAINT `fk_enrollment_period`
        FOREIGN KEY (`period_id`) REFERENCES `graduation_periods` (`id`)
        ON UPDATE CASCADE,
    CONSTRAINT `fk_enrollment_student`
        FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS `graduation_results` (
    `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `student_id` BIGINT(20) UNSIGNED NOT NULL,
    `period_id` BIGINT(20) UNSIGNED NOT NULL,
    `status` ENUM('lulus','tidak_lulus') NOT NULL,
    `keterangan` TEXT DEFAULT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_result_student_period` (`student_id`, `period_id`),
    KEY `fk_result_period` (`period_id`),
    CONSTRAINT `fk_result_period`
        FOREIGN KEY (`period_id`) REFERENCES `graduation_periods` (`id`)
        ON UPDATE CASCADE,
    CONSTRAINT `fk_result_student`
        FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS `settings` (
    `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `setting_key` VARCHAR(100) NOT NULL,
    `setting_value` TEXT DEFAULT NULL,
    `is_encrypted` TINYINT(1) NOT NULL DEFAULT 0,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================
-- END OF SCHEMA
-- ============================================
