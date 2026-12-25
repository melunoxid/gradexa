
-- ============================================
-- GRADEXA DEFAULT SEED DATA
-- Neutral installation configuration
-- ============================================

INSERT INTO `settings`
    (`setting_key`, `setting_value`, `is_encrypted`)
VALUES
    ('school_name', 'Nama Sekolah Anda', 0),

    ('web_sch', 'https://example.com', 0),

    ('bg_file', 'assets/photo/bg.png', 0),

    ('sch_picture', '', 0),

    ('recaptcha_site_key', '', 0),

    ('recaptcha_secret_key', '', 0),

    ('maintenance_mode', '0', 0),

    ('announcement_title', 'Pengumuman Kelulusan', 0),

    ('announcement_message', '', 0),

    ('active_period', '', 0),

    ('open_status', 'tutup', 0);

-- ============================================
-- END OF SEED DATA
-- ============================================
