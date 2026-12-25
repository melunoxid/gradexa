<?php
declare(strict_types=1);
session_start();

/*
 * Gradexa 2.0 Dashboard
 * File ini diasumsikan berada di: admin/defaultadminpage/dashboard.php
 */

// Temukan root project (folder yang berisi connection.php).
$rootPath = dirname(__DIR__, 2);
if (!is_file($rootPath . '/connection.php')) {
    $rootPath = dirname(__DIR__);
}
if (!is_file($rootPath . '/connection.php')) {
    http_response_code(500);
    exit('connection.php tidak ditemukan di root Gradexa.');
}

// Proteksi halaman dashboard.
if (!isset($_SESSION['admin_id']) && !isset($_SESSION['admin'])) {
    header('Location: ../login.php');
    exit;
}

require_once $rootPath . '/connection.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    exit('Koneksi database tidak tersedia.');
}

// Ambil pengaturan aplikasi.
$settings = [];

$stmt = $pdo->query(
    'SELECT setting_key, setting_value FROM settings'
);

foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $settings[$row['setting_key']] = (string) ($row['setting_value'] ?? '');
}

$appName = 'Gradexa';
$namaSekolah = $settings['school_name'] ?? 'Sekolah';

$judulPengumuman = trim($settings['announcement_title'] ?? '')
    ?: 'Belum ada pengumuman';

$isiPengumuman = trim($settings['announcement_message'] ?? '')
    ?: 'Tidak ada informasi.';

// Tentukan periode aktif.
$periodId = 0;

$activePeriodSetting = trim($settings['active_period'] ?? '');

if ($activePeriodSetting !== '' && ctype_digit($activePeriodSetting)) {
    $periodId = (int) $activePeriodSetting;
}

if ($periodId > 0) {
    $periodStmt = $pdo->prepare(
        'SELECT id, is_published, announcement_at
         FROM graduation_periods
         WHERE id = :id
         LIMIT 1'
    );

    $periodStmt->execute(['id' => $periodId]);
    $period = $periodStmt->fetch(PDO::FETCH_ASSOC);

} else {
    $periodStmt = $pdo->query(
        'SELECT id, is_published, announcement_at
         FROM graduation_periods
         ORDER BY tahun DESC, id DESC
         LIMIT 1'
    );

    $period = $periodStmt->fetch(PDO::FETCH_ASSOC);
}

if (!$period) {
    $period = null;
    $periodId = 0;
} else {
    $periodId = (int) $period['id'];
}

// STATUS WEBSITE
// Sinkronisasi langsung dengan settings.open_status.
$openStatus = strtolower(
    trim($settings['open_status'] ?? 'tutup')
);

$websiteOpen = ($openStatus === 'buka');

// Statistik siswa berdasarkan periode yang dipilih.
$siswaLulus = 0;
$siswaGagal = 0;
$totalSiswa = 0;

if ($periodId > 0) {
    $statsStmt = $pdo->prepare(
        "SELECT
            COUNT(DISTINCT se.student_id) AS total,
            COUNT(DISTINCT CASE
                WHEN gr.status = 'lulus'
                THEN se.student_id
            END) AS lulus,
            COUNT(DISTINCT CASE
                WHEN gr.status = 'tidak_lulus'
                THEN se.student_id
            END) AS tidak_lulus
         FROM student_enrollments se
         LEFT JOIN graduation_results gr
            ON gr.student_id = se.student_id
            AND gr.period_id = se.period_id
         WHERE se.period_id = :period_id"
    );

    $statsStmt->execute(['period_id' => $periodId]);

    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $totalSiswa = (int) ($stats['total'] ?? 0);
    $siswaLulus = (int) ($stats['lulus'] ?? 0);
    $siswaGagal = (int) ($stats['tidak_lulus'] ?? 0);
}

// Hitung ukuran folder aplikasi.
function hitungUkuranFolder(string $directory): int
{
    if (!is_dir($directory) || !is_readable($directory)) {
        return 0;
    }

    $total = 0;

    try {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(
                $directory,
                FilesystemIterator::SKIP_DOTS
            ),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $item) {
            if ($item->isFile() && !$item->isLink()) {
                $total += max(0, $item->getSize());
            }
        }

    } catch (Throwable $e) {
        // Gunakan ukuran yang berhasil dibaca.
    }

    return $total;
}

function formatUkuran(int $bytes): string
{
    if ($bytes < 1024) {
        return number_format($bytes, 2, ',', '.') . ' B';
    }

    if ($bytes < 1048576) {
        return number_format($bytes / 1024, 2, ',', '.') . ' KB';
    }

    return number_format($bytes / 1048576, 2, ',', '.') . ' MB';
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

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">
<link rel="icon" type="image/x-icon" href="../assets/photo/favicon.ico">
<title>
    <?= htmlspecialchars($appName, ENT_QUOTES, 'UTF-8') ?>
    - Dashboard Admin
</title>

<link rel="stylesheet"
      href="css/dashboard.css">

<link rel="stylesheet"
      href="css/sidebar.css">

</head>

<style>

.welcome-box {
    background: linear-gradient(135deg, #3b82f6, #22c55e);
    color: white;
    padding: 25px;
    border-radius: 15px;
    box-shadow: 0 10px 25px rgba(0,0,0,0.1);
    margin-bottom: 20px;
    position: relative;
    overflow: hidden;
}

.welcome-box h2 {
    margin: 0;
    font-size: 22px;
    font-weight: bold;
}

.welcome-box p {
    margin-top: 8px;
    font-size: 14px;
    opacity: 0.9;
}

.welcome-box::before {
    content: "";
    position: absolute;
    width: 150px;
    height: 150px;
    background: rgba(255,255,255,0.1);
    border-radius: 50%;
    top: -40px;
    right: -40px;
}

.welcome-box::after {
    content: "";
    position: absolute;
    width: 100px;
    height: 100px;
    background: rgba(255,255,255,0.08);
    border-radius: 50%;
    bottom: -30px;
    left: -30px;
}

/* Pengumuman kiri dan System Status kanan */
.dashboard-bottom-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.25fr) minmax(300px, .85fr);
    gap: 20px;
    align-items: stretch;
    margin-top: 22px;
}

.dashboard-bottom-grid .pengumuman-box {
    min-width: 0;
    margin: 0;
    height: 100%;
}

.dashboard-bottom-grid .pengumuman-content {
    min-height: 220px;
}

.system-status-box {
    min-width: 0;
    padding: 22px;
    border: 1px solid rgba(105,125,190,.16);
    border-radius: 18px;
    background: linear-gradient(150deg,#fff,#f8faff);
    box-shadow: 0 10px 28px rgba(30,48,95,.07);
    color: #17213d;
}

.system-status-heading {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
}

.system-status-eyebrow {
    display: block;
    margin-bottom: 5px;
    color: #7282ad;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
}

.system-status-heading h3 {
    margin: 0;
    color: #17213d;
    font-size: 20px;
    font-weight: 800;
}

.system-status-heading p {
    margin: 6px 0 0;
    color: #7b849b;
    font-size: 12px;
    line-height: 1.5;
}

.system-live-indicator {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 9px;
    border: 1px solid #d9f3e5;
    border-radius: 999px;
    background: #effbf4;
    color: #16834c;
    font-size: 10px;
    font-weight: 750;
    white-space: nowrap;
}

.system-live-indicator i {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #22b66b;
}

.storage-summary {
    margin-top: 24px;
    padding: 15px;
    border: 1px solid #e9edf7;
    border-radius: 13px;
    background: #fff;
}

.storage-summary-label {
    color: #77819a;
    font-size: 12px;
    font-weight: 600;
}

.storage-number {
    margin-top: 7px;
    color: #202d55;
    font-size: clamp(22px,2.3vw,29px);
    font-weight: 850;
    letter-spacing: -.8px;
    overflow-wrap: anywhere;
}

.storage-number span {
    color: #929bb0;
    font-size: 14px;
    font-weight: 650;
    letter-spacing: 0;
}

.storage-progress-track {
    height: 8px;
    margin-top: 15px;
    overflow: hidden;
    border-radius: 20px;
    background: #e9edf7;
}

.storage-progress-track span {
    display: block;
    height: 100%;
    border-radius: inherit;
    background: linear-gradient(90deg,#5596f5,#7765d9);
}

.storage-progress-caption {
    display: flex;
    justify-content: space-between;
    gap: 8px;
    margin-top: 8px;
    color: #8992a8;
    font-size: 10px;
}

.storage-chart-area {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: clamp(18px,3vw,32px);
    padding: 22px 5px 17px;
}

.storage-donut {
    --storage-used: 0%;
    position: relative;
    width: 142px;
    height: 142px;
    flex: 0 0 142px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: conic-gradient(
        #637fe8 0 var(--storage-used),
        #e8edf7 var(--storage-used) 100%
    );
    transform: rotate(-90deg);
}

.storage-donut::before {
    content: "";
    position: absolute;
    inset: 13px;
    border-radius: 50%;
    background: #fff;
}

.storage-donut-center {
    position: relative;
    z-index: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    transform: rotate(90deg);
}

.storage-donut-center strong {
    color: #26365f;
    font-size: 24px;
    font-weight: 850;
    letter-spacing: -1px;
}

.storage-donut-center span {
    margin-top: 1px;
    color: #929bb0;
    font-size: 10px;
    font-weight: 650;
}

.storage-legend {
    display: flex;
    flex-direction: column;
    gap: 16px;
    min-width: 0;
}

.storage-legend-item {
    display: flex;
    align-items: flex-start;
    gap: 9px;
}

.legend-dot {
    width: 9px;
    height: 9px;
    flex: 0 0 9px;
    margin-top: 4px;
    border-radius: 3px;
}

.legend-dot.used {
    background: #637fe8;
}

.legend-dot.free {
    background: #dce3f1;
}

.storage-legend-item b,
.storage-legend-item small {
    display: block;
}

.storage-legend-item b {
    color: #45516f;
    font-size: 11px;
    font-weight: 750;
}

.storage-legend-item small {
    margin-top: 3px;
    color: #8b94a9;
    font-size: 11px;
}

.storage-status-note {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 11px 12px;
    border-radius: 10px;
    font-size: 11px;
    line-height: 1.45;
}

.storage-status-note.is-normal {
    border: 1px solid #dcefe5;
    background: #f1faf5;
    color: #287b51;
}

.storage-status-note.is-warning {
    border: 1px solid #f5dfc7;
    background: #fff7ed;
    color: #a85b17;
}

.status-note-icon {
    width: 19px;
    height: 19px;
    flex: 0 0 19px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: rgba(34,160,95,.12);
    font-size: 12px;
    font-weight: 850;
}

.is-warning .status-note-icon {
    background: rgba(205,119,36,.13);
}

.system-status-footnote {
    margin-top: 11px;
    color: #9aa2b4;
    font-size: 10px;
    line-height: 1.5;
}

@media(max-width:1050px) {
    .dashboard-bottom-grid {
        grid-template-columns: minmax(0,1fr);
    }
}

@media(max-width:520px) {
    .system-status-box {
        padding: 17px;
    }

    .storage-chart-area {
        gap: 17px;
    }

    .storage-donut {
        width: 120px;
        height: 120px;
        flex-basis: 120px;
    }

    .storage-donut-center strong {
        font-size: 21px;
    }

    .storage-progress-caption {
        font-size: 9px;
    }
}

</style>

<body>

<div class="container">

<!-- SIDEBAR -->

<aside class="sidebar">

    <div class="logo">

        <!-- Logo Gradexa -->
        <img
            src="../assets/photo/logo.png"
            class="logo-gradexa"
            alt="<?= htmlspecialchars($appName, ENT_QUOTES, 'UTF-8') ?>"
        >

        <!-- Logo Sekolah -->
        <img
            src="../assets/photo/sekolah.png"
            class="logo-smp"
            alt="<?= htmlspecialchars($namaSekolah, ENT_QUOTES, 'UTF-8') ?>"
        >

        <!-- Nama Sekolah -->
        <div class="logo-text">
            <b>
                <?= htmlspecialchars(
                    $namaSekolah,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>
            </b>
        </div>

    </div>

    <nav class="menu">

        <a href="dashboard.php" class="active">
            Dashboard
        </a>

        <a href="siswa.php">
            Data Siswa
        </a>

        <a href="settings.php">
            Settings
        </a>

        <hr>

        <a href="profile.php">
            Profile
        </a>

        <a href="logout.php" class="logout">
            Logout
        </a>

    </nav>

</aside>

<!-- CONTENT -->

<main class="content">

    <!-- WELCOME -->

    <div class="welcome-box">

        <h2>
            Selamat Datang di
            <?= htmlspecialchars(
                $appName,
                ENT_QUOTES,
                'UTF-8'
            ) ?>
        </h2>

        <p>
            Platform Pengumuman Kelulusan Digital dan Modern.
        </p>

    </div>

    <!-- CARDS -->

    <div class="cards">

        <div class="card green">

            <div class="card-title">
                Siswa Lulus
            </div>

            <div class="card-value">
                <?= $siswaLulus ?>
            </div>

        </div>

        <div class="card red">

            <div class="card-title">
                Siswa Gagal
            </div>

            <div class="card-value">
                <?= $siswaGagal ?>
            </div>

        </div>

        <div class="card yellow">

            <div class="card-title">
                Total Siswa
            </div>

            <div class="card-value">
                <?= $totalSiswa ?>
            </div>

        </div>

        <div class="card blue">

            <div class="card-title">
                Status Website
            </div>

            <div class="card-value">
                <?= $websiteOpen ? 'Dibuka' : 'Ditutup' ?>
            </div>

        </div>

    </div>

    <!-- PENGUMUMAN -->

    <section class="dashboard-bottom-grid">

        <div class="pengumuman-box">

            <div class="pengumuman-header">

                <span>📢 Pengumuman</span>

                <button
                    type="button"
                    onclick="location.reload()"
                >
                    Refresh
                </button>

            </div>

            <div class="pengumuman-content">

                <div class="badge">
                    Pengumuman Terakhir
                </div>

                <h3>
                    <?= htmlspecialchars(
                        $judulPengumuman,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </h3>

                <p>
                    <?= nl2br(
                        htmlspecialchars(
                            $isiPengumuman,
                            ENT_QUOTES,
                            'UTF-8'
                        )
                    ) ?>
                </p>

            </div>

        </div>

    </section>

</main>

</div>
<script src="../assets/js/credit.js"></script>
</body>
</html>
