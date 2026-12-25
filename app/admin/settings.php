<?php
declare(strict_types=1);

session_start();

if (!isset($_SESSION['admin_id']) && !isset($_SESSION['admin'])) {
    header('Location: login.php');
    exit;
}

$projectRoot = dirname(__DIR__);
require_once $projectRoot . '/connection.php';

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function getSetting(PDO $pdo, string $key, string $default = ''): string
{
    $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = :key LIMIT 1');
    $stmt->execute([':key' => $key]);
    $value = $stmt->fetchColumn();

    return $value === false || $value === null ? $default : (string) $value;
}

function saveSetting(PDO $pdo, string $key, string $value, int $isEncrypted = 0): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO settings (setting_key, setting_value, is_encrypted, updated_at)
         VALUES (:key, :value, :encrypted, NOW())
         ON DUPLICATE KEY UPDATE
            setting_value = VALUES(setting_value),
            is_encrypted = VALUES(is_encrypted),
            updated_at = NOW()'
    );

    $stmt->execute([
        ':key' => $key,
        ':value' => $value,
        ':encrypted' => $isEncrypted
    ]);
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$notice = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $error = 'Permintaan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        try {
            if ($action === 'save_all') {
                $schoolName = trim((string) ($_POST['school_name'] ?? ''));
                $webSch = trim((string) ($_POST['web_sch'] ?? ''));
                $bgFile = trim((string) ($_POST['bg_file'] ?? ''));
                $schoolPicture = trim((string) ($_POST['sch_picture'] ?? ''));

                $siteKey = trim((string) ($_POST['recaptcha_site_key'] ?? ''));
                $secretKey = trim((string) ($_POST['recaptcha_secret_key'] ?? ''));

                $announcementTitle = trim((string) ($_POST['announcement_title'] ?? ''));
                $announcementMessage = trim((string) ($_POST['announcement_message'] ?? ''));

                $maintenanceMode = isset($_POST['maintenance_mode']) ? '1' : '0';

                if ($schoolName === '') {
                    throw new RuntimeException('Nama sekolah wajib diisi.');
                }

                $periodId = (int) ($_POST['period_id'] ?? 0);
                $year = (int) ($_POST['tahun'] ?? 0);
                $schoolYear = trim((string) ($_POST['tahun_ajaran'] ?? ''));
                $periodName = trim((string) ($_POST['nama_periode'] ?? ''));
                $announcementAtInput = trim((string) ($_POST['announcement_at'] ?? ''));
                $isPublished = isset($_POST['is_published']) ? 1 : 0;

                if ($year < 1901 || $year > 2155) {
                    throw new RuntimeException('Tahun periode harus berada pada rentang 1901–2155.');
                }

                if ($schoolYear === '') {
                    throw new RuntimeException('Tahun ajaran wajib diisi.');
                }

                $announcementAt = null;

                if ($announcementAtInput !== '') {
                    $date = DateTime::createFromFormat('Y-m-d\TH:i', $announcementAtInput);

                    if (!$date) {
                        throw new RuntimeException('Format tanggal pengumuman tidak valid.');
                    }

                    $announcementAt = $date->format('Y-m-d H:i:s');
                }

                $pdo->beginTransaction();

                saveSetting($pdo, 'school_name', $schoolName);
                saveSetting($pdo, 'web_sch', $webSch);
                saveSetting($pdo, 'bg_file', $bgFile);
                saveSetting($pdo, 'sch_picture', $schoolPicture);

                saveSetting($pdo, 'recaptcha_site_key', $siteKey);

                // Secret key kosong berarti mempertahankan nilai sebelumnya.
                if ($secretKey !== '') {
                    saveSetting($pdo, 'recaptcha_secret_key', $secretKey, 0);
                }

                saveSetting($pdo, 'maintenance_mode', $maintenanceMode);
                saveSetting($pdo, 'announcement_title', $announcementTitle);
                saveSetting($pdo, 'announcement_message', $announcementMessage);

                if ($periodId > 0) {
                    $checkPeriod = $pdo->prepare(
                        'SELECT id FROM graduation_periods WHERE id = :id LIMIT 1'
                    );

                    $checkPeriod->execute([':id' => $periodId]);

                    if (!$checkPeriod->fetchColumn()) {
                        throw new RuntimeException('Periode yang dipilih tidak ditemukan.');
                    }

                    $periodStmt = $pdo->prepare(
                        'UPDATE graduation_periods
                         SET tahun = :tahun,
                             tahun_ajaran = :tahun_ajaran,
                             nama_periode = :nama_periode,
                             announcement_at = :announcement_at,
                             is_published = :is_published
                         WHERE id = :id'
                    );

                    $periodStmt->execute([
                        ':tahun' => $year,
                        ':tahun_ajaran' => $schoolYear,
                        ':nama_periode' => $periodName !== '' ? $periodName : null,
                        ':announcement_at' => $announcementAt,
                        ':is_published' => $isPublished,
                        ':id' => $periodId
                    ]);
                } else {
                    $periodStmt = $pdo->prepare(
                        'INSERT INTO graduation_periods
                         (tahun, tahun_ajaran, nama_periode, announcement_at, is_published)
                         VALUES (:tahun, :tahun_ajaran, :nama_periode, :announcement_at, :is_published)'
                    );

                    $periodStmt->execute([
                        ':tahun' => $year,
                        ':tahun_ajaran' => $schoolYear,
                        ':nama_periode' => $periodName !== '' ? $periodName : null,
                        ':announcement_at' => $announcementAt,
                        ':is_published' => $isPublished
                    ]);

                    $periodId = (int) $pdo->lastInsertId();
                }

                // Jadikan periode yang diedit/dibuat sebagai periode aktif.
                saveSetting($pdo, 'active_period', (string) $periodId);

                $pdo->commit();

                $notice = 'Pengaturan dan periode kelulusan berhasil disimpan.';

            } elseif ($action === 'set_open_status') {
                $openStatus = (string) ($_POST['open_status'] ?? '');

                if (!in_array($openStatus, ['buka', 'tutup'], true)) {
                    throw new RuntimeException('Status website tidak valid.');
                }

                saveSetting($pdo, 'open_status', $openStatus);

                $notice = $openStatus === 'buka'
                    ? 'Website pengumuman kelulusan berhasil dibuka.'
                    : 'Website pengumuman kelulusan berhasil ditutup.';

            } elseif ($action === 'send_bug') {
                $message = trim((string) ($_POST['pesan'] ?? ''));

                if ($message === '') {
                    $error = 'Pesan bug tidak boleh kosong.';
                } else {
                    $bugDirectory = $projectRoot . '/database/bug';

                    if (
                        !is_dir($bugDirectory) &&
                        !mkdir($bugDirectory, 0750, true) &&
                        !is_dir($bugDirectory)
                    ) {
                        throw new RuntimeException('Folder laporan bug tidak dapat dibuat.');
                    }

                    $adminName = (string) (
                        $_SESSION['admin_name'] ?? $_SESSION['admin'] ?? 'Admin'
                    );

                    $log = "=== BUG REPORT ===\n";
                    $log .= 'Waktu: ' . date('Y-m-d H:i:s') . "\n";
                    $log .= 'Pengirim: ' . str_replace(["\r", "\n"], ' ', $adminName) . "\n";
                    $log .= "Pesan: " . $message . "\n\n";

                    $written = file_put_contents(
                        $bugDirectory . '/report.txt',
                        $log,
                        FILE_APPEND | LOCK_EX
                    );

                    if ($written === false) {
                        throw new RuntimeException('Laporan bug gagal disimpan.');
                    }

                    $notice = 'Laporan bug berhasil dikirim.';
                }
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = 'Gagal menyimpan pengaturan: ' . $exception->getMessage();
        }
    }
}

// Ambil pengaturan dari database.
$settings = [];

$settingKeys = [
    'school_name',
    'web_sch',
    'bg_file',
    'sch_picture',
    'recaptcha_site_key',
    'recaptcha_secret_key',
    'maintenance_mode',
    'announcement_title',
    'announcement_message',
    'active_period',
    'open_status'
];

foreach ($settingKeys as $key) {
    $settings[$key] = getSetting($pdo, $key);
}

// Ambil seluruh periode kelulusan.
$periodStmt = $pdo->query(
    'SELECT id, tahun, tahun_ajaran, nama_periode, announcement_at, is_published
     FROM graduation_periods
     ORDER BY tahun DESC, id DESC'
);

$periods = $periodStmt->fetchAll(PDO::FETCH_ASSOC);

$activePeriodId = (int) (
    $settings['active_period'] !== ''
        ? $settings['active_period']
        : '0'
);

$currentPeriod = null;

foreach ($periods as $periodItem) {
    if ((int) $periodItem['id'] === $activePeriodId) {
        $currentPeriod = $periodItem;
        break;
    }
}

if ($currentPeriod === null && count($periods) > 0) {
    $currentPeriod = $periods[0];
    $activePeriodId = (int) $currentPeriod['id'];
}

$maintenanceMode = $settings['maintenance_mode'] === '1';

$openStatus = in_array(
    $settings['open_status'],
    ['buka', 'tutup'],
    true
) ? $settings['open_status'] : 'tutup';

$secretKeyExists = $settings['recaptcha_secret_key'] !== '';

$namaSekolah = $settings['school_name'] !== ''
    ? $settings['school_name']
    : 'Sekolah';

$selectedPeriod = $currentPeriod ?: [
    'id' => 0,
    'tahun' => (int) date('Y'),
    'tahun_ajaran' => '',
    'nama_periode' => '',
    'announcement_at' => '',
    'is_published' => 0
];

$announcementAtValue = '';

if (!empty($selectedPeriod['announcement_at'])) {
    $announcementAtValue = date(
        'Y-m-d\TH:i',
        strtotime((string) $selectedPeriod['announcement_at'])
    );
}
?>
<!--
GRADEXA - OPEN SOURCE

Gradexa bebas dimodifikasi, dikembangkan,
dan digunakan sesuai kebutuhan.

Credit asli Gradexa boleh dipertahankan,
diubah, maupun dihapus sesuai ketentuan lisensi.

Developed by: Melunox (@melunoxid)
-->
<!DOCTYPE html>
<html lang="id">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Settings - <?= e($namaSekolah) ?></title>
<link rel="icon" type="image/x-icon" href="../assets/photo/favicon.ico">
<link rel="stylesheet" href="css/dashboard.css">
<link rel="stylesheet" href="css/sidebar.css">
<link rel="stylesheet" href="css/settings.css">

<style>
.settings-sheet {
    max-width: 1050px;
    background: #fff;
    border: 1px solid #dce3ec;
    border-radius: 8px;
    padding: 26px 30px;
    box-shadow: 0 2px 8px rgba(25, 45, 75, .04);
}

.settings-intro {
    margin: 0 0 22px;
    color: #64748b;
    font-size: 13px;
    line-height: 1.6;
}

.settings-section {
    padding: 20px 0;
    border-top: 1px solid #e7ebf0;
}

.settings-section:first-of-type {
    border-top: 0;
    padding-top: 0;
}

.settings-section h3 {
    margin: 0 0 5px;
    color: #24344d;
    font-size: 16px;
}

.section-description {
    margin: 0 0 16px;
    color: #718096;
    font-size: 12px;
    line-height: 1.55;
}

.field-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px 20px;
}

.field {
    min-width: 0;
}

.field.full {
    grid-column: 1 / -1;
}

.field label {
    display: block;
    margin: 0 0 6px;
    color: #34445d;
    font-size: 12px;
    font-weight: 700;
}

.field input,
.field select,
.field textarea {
    box-sizing: border-box;
    width: 100%;
    min-height: 40px;
    padding: 9px 11px;
    border: 1px solid #cfd8e3;
    border-radius: 5px;
    background: #fff;
    color: #24344d;
    font: inherit;
    font-size: 13px;
    outline: none;
}

.field textarea {
    min-height: 90px;
    resize: vertical;
}

.field input:focus,
.field select:focus,
.field textarea:focus {
    border-color: #4778b8;
    box-shadow: 0 0 0 2px rgba(71,120,184,.12);
}

.field small {
    display: block;
    margin-top: 5px;
    color: #8793a3;
    font-size: 11px;
    line-height: 1.5;
}

.field small a {
    color: #2c609b;
    font-weight: 600;
    text-decoration: none;
}

.field small a:hover {
    text-decoration: underline;
}

.check-row {
    display: flex;
    align-items: center;
    gap: 9px;
    margin-top: 12px;
    color: #34445d;
    font-size: 13px;
}

.check-row input {
    width: 16px;
    height: 16px;
}

.settings-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    padding-top: 20px;
    border-top: 1px solid #e7ebf0;
}

.btn {
    display: inline-block;
    padding: 10px 17px;
    border: 1px solid #24558d;
    border-radius: 5px;
    background: #2c609b;
    color: #fff;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
}

.btn:hover {
    background: #234f80;
}

.btn:disabled {
    opacity: .55;
    cursor: not-allowed;
}

.btn-secondary {
    border-color: #cbd5e1;
    background: #f8fafc;
    color: #34445d;
}

.btn-secondary:hover {
    background: #edf2f7;
}

.notice,
.error {
    max-width: 1050px;
    padding: 11px 14px;
    margin: 0 0 15px;
    border-radius: 5px;
    font-size: 13px;
}

.notice {
    background: #edf7f0;
    color: #276749;
    border: 1px solid #cce8d5;
}

.error {
    background: #fff1f1;
    color: #a8323e;
    border: 1px solid #f0c9cd;
}

.status-text {
    color: #53657d;
    font-size: 12px;
    line-height: 1.6;
}

.bug-report {
    max-width: 1050px;
    margin-top: 22px;
    padding-top: 17px;
    border-top: 1px solid #dce3ec;
}

.bug-report h3 {
    margin: 0 0 10px;
    color: #34445d;
    font-size: 14px;
}

.bug-report textarea {
    box-sizing: border-box;
    width: 100%;
    min-height: 75px;
    padding: 10px;
    border: 1px solid #cfd8e3;
    border-radius: 5px;
    font: inherit;
}

@media (max-width: 700px) {
    .settings-sheet {
        padding: 19px 16px;
    }

    .field-grid {
        grid-template-columns: 1fr;
    }

    .field.full {
        grid-column: auto;
    }

    .settings-actions {
        flex-wrap: wrap;
    }
}
</style>
</head>

<body>

<div class="container">

    <aside class="sidebar">

        <div class="logo">
            <img src="../assets/photo/logo.png" class="logo-gradexa" alt="Logo Gradexa">
            <img src="../assets/photo/sekolah.png" class="logo-smp" alt="Logo sekolah">

            <div class="logo-text">
                <b><?= e($namaSekolah) ?></b>
            </div>
        </div>

        <nav class="menu">
            <a href="dashboard.php">Dashboard</a>
            <a href="siswa.php">Data Siswa</a>
            <a href="settings.php" class="active">Settings</a>
            <hr>
            <a href="import/index.php">Import</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php" class="logout">Logout</a>
        </nav>

    </aside>

    <main class="content">

        <h2>Pengaturan Gradexa</h2>

        <p class="settings-intro">
            Kelola identitas sekolah, konfigurasi website, keamanan,
            pengumuman, dan periode kelulusan melalui satu formulir.
        </p>

        <?php if ($notice !== ''): ?>
            <div class="notice"><?= e($notice) ?></div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" class="settings-sheet" id="settingsMainForm">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>"
            >

            <input
                type="hidden"
                name="action"
                id="settingsAction"
                value="save_all"
            >

            <input
                type="hidden"
                name="open_status"
                id="settingsOpenStatus"
                value=""
            >

            <!-- IDENTITAS SEKOLAH -->

            <section class="settings-section">

                <h3>Identitas Sekolah dan Website</h3>

                <p class="section-description">
                    Informasi dasar yang digunakan pada halaman Gradexa
                    dan informasi sekolah.
                </p>

                <div class="field-grid">

                    <div class="field">
                        <label for="school_name">Nama sekolah</label>

                        <input
                            id="school_name"
                            name="school_name"
                            value="<?= e($settings['school_name']) ?>"
                            required
                        >
                    </div>

                    <div class="field">
                        <label for="web_sch">Website resmi sekolah</label>

                        <input
                            id="web_sch"
                            name="web_sch"
                            type="url"
                            value="<?= e($settings['web_sch']) ?>"
                            placeholder="https://sekolah.sch.id"
                        >
                    </div>

                    <div class="field">
                        <label for="bg_file">Path gambar background</label>

                        <input
                            id="bg_file"
                            name="bg_file"
                            value="<?= e($settings['bg_file']) ?>"
                            placeholder="assets/photo/bg.png"
                        >
                    </div>

                    <div class="field">
                        <label for="sch_picture">URL / path gambar sekolah</label>

                        <input
                            id="sch_picture"
                            name="sch_picture"
                            value="<?= e($settings['sch_picture']) ?>"
                            placeholder="https://... atau assets/photo/sekolah.png"
                        >
                    </div>

                </div>

            </section>

            <!-- PERIODE KELULUSAN -->

            <section class="settings-section">

                <h3>Periode Kelulusan</h3>

                <p class="section-description">
                    Pilih periode yang sudah ada untuk mengubahnya,
                    atau pilih "Buat periode baru".
                    Periode yang disimpan di bagian ini akan menjadi
                    periode pilihan Gradexa.
                </p>

                <div class="field-grid">

                    <div class="field full">

                        <label for="period_id">Periode yang dikelola</label>

                        <select id="period_id" name="period_id">

                            <option
                                value="0"
                                <?= (int) $selectedPeriod['id'] === 0 ? 'selected' : '' ?>
                            >
                                Buat periode baru
                            </option>

                            <?php foreach ($periods as $periodItem): ?>

                                <option
                                    value="<?= (int) $periodItem['id'] ?>"
                                    data-year="<?= (int) $periodItem['tahun'] ?>"
                                    data-school-year="<?= e($periodItem['tahun_ajaran']) ?>"
                                    data-period-name="<?= e($periodItem['nama_periode'] ?? '') ?>"
                                    data-announcement="<?= e($periodItem['announcement_at'] ?? '') ?>"
                                    data-published="<?= (int) $periodItem['is_published'] ?>"
                                    <?= (int) $selectedPeriod['id'] === (int) $periodItem['id'] ? 'selected' : '' ?>
                                >
                                    <?= e($periodItem['tahun_ajaran']) ?>
                                    <?= !empty($periodItem['nama_periode']) ? ' — ' . e($periodItem['nama_periode']) : '' ?>
                                    (ID <?= (int) $periodItem['id'] ?>)
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="field">
                        <label for="tahun">Tahun</label>

                        <input
                            id="tahun"
                            name="tahun"
                            type="number"
                            min="1901"
                            max="2155"
                            value="<?= (int) $selectedPeriod['tahun'] ?>"
                            required
                        >
                    </div>

                    <div class="field">
                        <label for="tahun_ajaran">Tahun ajaran</label>

                        <input
                            id="tahun_ajaran"
                            name="tahun_ajaran"
                            value="<?= e($selectedPeriod['tahun_ajaran']) ?>"
                            placeholder="2026/2027"
                            required
                        >
                    </div>

                    <div class="field">
                        <label for="nama_periode">Nama periode</label>

                        <input
                            id="nama_periode"
                            name="nama_periode"
                            value="<?= e($selectedPeriod['nama_periode'] ?? '') ?>"
                            placeholder="Kelulusan Tahun 2027"
                        >
                    </div>

                    <div class="field">
                        <label for="announcement_at">
                            Tanggal dan waktu pengumuman
                        </label>

                        <input
                            id="announcement_at"
                            name="announcement_at"
                            type="datetime-local"
                            value="<?= e($announcementAtValue) ?>"
                        >
                    </div>

                </div>

                <label class="check-row">

                    <input
                        type="checkbox"
                        name="is_published"
                        value="1"
                        <?= (int) $selectedPeriod['is_published'] === 1 ? 'checked' : '' ?>
                    >

                    Publikasikan periode ini

                </label>

                <p class="status-text">
                    Status publikasi disimpan pada kolom
                    <code>graduation_periods.is_published</code>.
                    Pastikan tanggal pengumuman sudah benar sebelum memublikasikan.
                </p>

            </section>

            <!-- PENGUMUMAN -->

            <section class="settings-section">

                <h3>Pengumuman Kelulusan</h3>

                <p class="section-description">
                    Judul dan pesan yang akan digunakan pada area
                    pengumuman website.
                </p>

                <div class="field-grid">

                    <div class="field full">

                        <label for="announcement_title">Judul pengumuman</label>

                        <input
                            id="announcement_title"
                            name="announcement_title"
                            value="<?= e($settings['announcement_title']) ?>"
                            placeholder="Pengumuman Kelulusan"
                        >

                    </div>

                    <div class="field full">

                        <label for="announcement_message">
                            Isi pesan pengumuman
                        </label>

                        <textarea
                            id="announcement_message"
                            name="announcement_message"
                        ><?= e($settings['announcement_message']) ?></textarea>

                    </div>

                </div>

            </section>

            <!-- RECAPTCHA -->

            <section class="settings-section">

                <h3>Keamanan reCAPTCHA</h3>

                <p class="section-description">
                    Konfigurasikan Google reCAPTCHA untuk membantu
                    melindungi website dari aktivitas otomatis atau bot.
                    Pastikan kedua key berasal dari konfigurasi domain yang sama.
                </p>

                <div class="field-grid">

                    <div class="field">

                        <label for="recaptcha_site_key">
                            Site Key
                        </label>

                        <input
                            id="recaptcha_site_key"
                            name="recaptcha_site_key"
                            value="<?= e($settings['recaptcha_site_key']) ?>"
                            autocomplete="off"
                            placeholder="Masukkan Site Key"
                        >

                        <small>
                            Belum memiliki Site Key?
                            Kunjungi
                            <a
                                href="https://www.google.com/recaptcha/admin/"
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                Google reCAPTCHA Admin Console
                            </a>
                            untuk mendapatkannya.
                        </small>

                    </div>

                    <div class="field">

                        <label for="recaptcha_secret_key">
                            Secret Key
                        </label>

                        <input
                            id="recaptcha_secret_key"
                            name="recaptcha_secret_key"
                            type="password"
                            autocomplete="new-password"
                            placeholder="<?= $secretKeyExists
                                ? 'Secret key tersimpan; kosongkan untuk mempertahankan'
                                : 'Masukkan Secret Key' ?>"
                        >

                        <small>
                            Secret Key didapatkan dari konfigurasi
                            reCAPTCHA yang sama.
                            Kunjungi
                            <a
                                href="https://www.google.com/recaptcha/admin/"
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                Google reCAPTCHA Admin Console
                            </a>.
                            Jangan bagikan Secret Key kepada orang lain.
                        </small>

                        <small>
                            <?= $secretKeyExists
                                ? 'Secret key sudah tersimpan dan tidak ditampilkan kembali.'
                                : 'Belum ada Secret Key yang tersimpan.' ?>
                        </small>

                    </div>

                </div>

            </section>

            <!-- STATUS WEBSITE -->

            <section class="settings-section">

                <h3>Status Website Pengumuman Kelulusan</h3>

                <p class="section-description">
                    Atur apakah halaman pengumuman kelulusan dapat
                    digunakan pengunjung. Pengaturan ini disimpan pada
                    <code>settings.open_status</code>.
                </p>

                <p class="status-text">

                    Status saat ini:

                    <strong style="color: <?= $openStatus === 'buka' ? '#16803c' : '#b42318' ?>">
                        <?= $openStatus === 'buka' ? 'BUKA' : 'TUTUP' ?>
                    </strong>

                </p>

                <div class="settings-actions" style="border-top:0;padding-top:8px">

                    <button
                        class="btn"
                        type="button"
                        onclick="setAnnouncementStatus('buka')"
                        <?= $openStatus === 'buka' ? 'disabled' : '' ?>
                    >
                        Buka Website
                    </button>

                    <button
                        class="btn btn-secondary"
                        type="button"
                        onclick="setAnnouncementStatus('tutup')"
                        <?= $openStatus === 'tutup' ? 'disabled' : '' ?>
                    >
                        Tutup Website
                    </button>

                </div>

                <p class="status-text">
                    Tombol ini hanya mengubah status website pengumuman,
                    tidak mengubah periode kelulusan maupun mode maintenance lainnya.
                </p>

            </section>

            <!-- MAINTENANCE -->

            <section class="settings-section">

                <h3>Mode Maintenance</h3>

                <p class="section-description">
                    Pengaturan maintenance terpisah dari tombol buka/tutup
                    website pengumuman kelulusan.
                </p>

                <label class="check-row">

                    <input
                        type="checkbox"
                        name="maintenance_mode"
                        value="1"
                        <?= $maintenanceMode ? 'checked' : '' ?>
                    >

                    Aktifkan mode maintenance

                </label>

            </section>

            <!-- ACTIONS -->

            <div class="settings-actions">

                <button class="btn" type="submit">
                    Simpan Semua Pengaturan
                </button>

                <button class="btn btn-secondary" type="reset">
                    Reset Perubahan Form
                </button>

            </div>

        </form>

    </main>

</div>

<script>
(function () {

    const periodSelect = document.getElementById('period_id');
    const yearInput = document.getElementById('tahun');
    const schoolYearInput = document.getElementById('tahun_ajaran');
    const nameInput = document.getElementById('nama_periode');
    const announcementInput = document.getElementById('announcement_at');
    const publishedInput = document.querySelector(
        'input[name="is_published"]'
    );

    function toLocalDateTime(value) {
        if (!value) return '';
        return value.replace(' ', 'T').slice(0, 16);
    }

    periodSelect.addEventListener('change', function () {

        const option = periodSelect.options[
            periodSelect.selectedIndex
        ];

        if (periodSelect.value === '0') {

            yearInput.value = new Date().getFullYear();
            schoolYearInput.value = '';
            nameInput.value = '';
            announcementInput.value = '';
            publishedInput.checked = false;

            return;
        }

        yearInput.value = option.dataset.year || '';
        schoolYearInput.value = option.dataset.schoolYear || '';
        nameInput.value = option.dataset.periodName || '';

        announcementInput.value = toLocalDateTime(
            option.dataset.announcement || ''
        );

        publishedInput.checked =
            option.dataset.published === '1';

    });

})();

function setAnnouncementStatus(status) {

    const form = document.getElementById('settingsMainForm');
    const action = document.getElementById('settingsAction');
    const statusInput = document.getElementById('settingsOpenStatus');

    if (
        !form ||
        !action ||
        !statusInput ||
        !['buka', 'tutup'].includes(status)
    ) {
        return;
    }

    action.value = 'set_open_status';
    statusInput.value = status;

    form.submit();
}
</script>
<script src="../assets/js/credit.js"></script>
</body>
</html>