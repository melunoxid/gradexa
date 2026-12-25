<?php
declare(strict_types=1);

session_start();
date_default_timezone_set('Asia/Jakarta');

/*
|--------------------------------------------------------------------------
| Load .env dan koneksi database
|--------------------------------------------------------------------------
| connection.php dan .env berada di root public_html.
*/
require_once __DIR__ . '/connection.php';

$appName = env('APP_NAME', 'Gradexa');

/*
|--------------------------------------------------------------------------
| Ambil pengaturan aplikasi dari tabel settings
|--------------------------------------------------------------------------
*/
try {
    $settingsRows = $pdo->query(
        "SELECT setting_key, setting_value FROM settings"
    )->fetchAll();

    $settings = [];
    foreach ($settingsRows as $row) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
} catch (PDOException $e) {
    error_log('[Gradexa Settings] ' . $e->getMessage());
    http_response_code(500);
    exit('Pengaturan aplikasi gagal dimuat.');
}

$setting = static function (string $key, string $default = '') use (&$settings): string {
    return isset($settings[$key]) && $settings[$key] !== null
        ? (string)$settings[$key]
        : $default;
};

$namaSekolah = $setting('school_name', 'Sekolah');
$webSch = $setting('web_sch', '');
$bgFile = $setting('bg_file', 'assets/photo/bg.png');
$schPicture = $setting('sch_picture', '');
$recaptchaSecret = $setting('recaptcha_secret_key', '');
$recaptchaSite = $setting('recaptcha_site_key', '');

$recaptchaEnabled = ($recaptchaSecret !== '' && $recaptchaSite !== '');

$data = null;
$message = '';
$boxClass = '';

/*
|--------------------------------------------------------------------------
| Ambil periode kelulusan aktif
|--------------------------------------------------------------------------
| Jika settings.active_period berisi ID periode, gunakan periode tersebut.
| Jika belum diatur, gunakan periode terbaru.
*/
$activePeriodId = (int)$setting('active_period', '0');

try {
    if ($activePeriodId > 0) {
        $periodQuery = $pdo->prepare(
            "SELECT * FROM graduation_periods WHERE id = :id LIMIT 1"
        );
        $periodQuery->execute(['id' => $activePeriodId]);
    } else {
        $periodQuery = $pdo->query(
            "SELECT * FROM graduation_periods
             ORDER BY tahun DESC, id DESC
             LIMIT 1"
        );
    }

    $period = $periodQuery->fetch() ?: null;
} catch (PDOException $e) {
    error_log('[Gradexa Period] ' . $e->getMessage());
    http_response_code(500);
    exit('Periode kelulusan gagal dimuat.');
}

$now = time();
$announcementTimestamp = (
    $period && !empty($period['announcement_at'])
) ? strtotime($period['announcement_at']) : false;

$hasAnnouncementTime = ($announcementTimestamp !== false);
$target = $hasAnnouncementTime ? $announcementTimestamp : 0;

/*
|--------------------------------------------------------------------------
| Status buka/tutup website dari tabel settings
|--------------------------------------------------------------------------
| Ketika waktu pengumuman sudah tiba, PHP otomatis mengubah open_status
| menjadi "buka". Pembaruan ini dilakukan saat halaman diminta atau saat
| browser mengirim permintaan otomatis dari countdown.
*/
$openStatus = strtolower(trim($setting('open_status', 'tutup')));

/* Endpoint ringan yang dipanggil countdown tepat saat jadwal tiba. */
if (
    isset($_GET['auto_open']) &&
    $_GET['auto_open'] === '1'
) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    if (
        $hasAnnouncementTime &&
        $now >= $announcementTimestamp &&
        $openStatus !== 'buka'
    ) {
        try {
            $saveOpenStatus = $pdo->prepare(
                "INSERT INTO settings (setting_key, setting_value)
                 VALUES ('open_status', 'buka')
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
            );
            $saveOpenStatus->execute();
            $openStatus = 'buka';
            $settings['open_status'] = 'buka';
        } catch (PDOException $e) {
            error_log('[Gradexa Auto Open] ' . $e->getMessage());
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'open' => false
            ]);
            exit;
        }
    }

    echo json_encode([
        'success' => true,
        'open' => ($openStatus === 'buka')
    ]);
    exit;
}

/* Fallback: jika sudah melewati jadwal dan ada request halaman baru,
   langsung buka dari sisi server tanpa menunggu JavaScript. */
if (
    $hasAnnouncementTime &&
    $now >= $announcementTimestamp &&
    $openStatus !== 'buka'
) {
    try {
        $saveOpenStatus = $pdo->prepare(
            "INSERT INTO settings (setting_key, setting_value)
             VALUES ('open_status', 'buka')
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
        );
        $saveOpenStatus->execute();
        $openStatus = 'buka';
        $settings['open_status'] = 'buka';
    } catch (PDOException $e) {
        error_log('[Gradexa Auto Open] ' . $e->getMessage());
    }
}

$websiteOpen = ($openStatus === 'buka');

$announcementYear = $period['tahun'] ?? date('Y');

/*
|--------------------------------------------------------------------------
| Pencarian hasil kelulusan berdasarkan NISN
|--------------------------------------------------------------------------
*/
if ($websiteOpen && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nisn'])) {
    $nisn = trim((string)$_POST['nisn']);

    if (!preg_match('/^[0-9]{10}$/', $nisn)) {
        $message = 'NISN harus terdiri dari 10 angka.';
        $boxClass = 'gagal';
    } else {
        $captchaValid = true;

        if ($recaptchaEnabled) {
            $captcha = trim((string)($_POST['g-recaptcha-response'] ?? ''));

            if ($captcha === '') {
                $captchaValid = false;
                $message = 'Harap verifikasi captcha!';
            } else {
                $verifyContext = stream_context_create([
                    'http' => [
                        'method' => 'POST',
                        'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                        'content' => http_build_query([
                            'secret' => $recaptchaSecret,
                            'response' => $captcha,
                        ]),
                        'timeout' => 10,
                    ],
                ]);

                $verify = @file_get_contents(
                    'https://www.google.com/recaptcha/api/siteverify',
                    false,
                    $verifyContext
                );

                $captchaResponse = ($verify !== false)
                    ? json_decode($verify)
                    : null;

                if (!$captchaResponse || empty($captchaResponse->success)) {
                    $captchaValid = false;
                    $message = 'Captcha tidak valid!';
                }
            }
        }

        if ($captchaValid && $period) {
            try {
                $stmt = $pdo->prepare(
                    "SELECT
                        s.nisn,
                        s.nama,
                        s.jenis_kelamin AS jk,
                        se.kelas,
                        gr.status
                     FROM students AS s
                     INNER JOIN student_enrollments AS se
                        ON se.student_id = s.id
                     INNER JOIN graduation_results AS gr
                        ON gr.student_id = s.id
                       AND gr.period_id = se.period_id
                     WHERE s.nisn = :nisn
                       AND se.period_id = :period_id
                     LIMIT 1"
                );

                $stmt->execute([
                    'nisn' => $nisn,
                    'period_id' => $period['id'],
                ]);

                $data = $stmt->fetch() ?: null;

                if ($data) {
                    if (strtolower($data['status']) === 'lulus') {
                        $message = 'Selamat atas kelulusan Ananda dari ' . $namaSekolah;
                        $boxClass = 'lulus';
                    } else {
                        $message = '';
                        $boxClass = 'gagal';
                    }
                } else {
                    $message = 'Data siswa atau hasil kelulusan tidak ditemukan.';
                    $boxClass = 'gagal';
                }
            } catch (PDOException $e) {
                error_log('[Gradexa Student Lookup] ' . $e->getMessage());
                $message = 'Terjadi kesalahan saat mengambil data siswa.';
                $boxClass = 'gagal';
            }
        }
    }
}

$announcementDateText = $hasAnnouncementTime
    ? date('d F Y', $announcementTimestamp)
    : '';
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
<title><?= htmlspecialchars($appName, ENT_QUOTES, "UTF-8") ?> | Pengumuman Kelulusan Sekolah</title>
<link rel="stylesheet" href="assets/css/style.css">
<link rel="icon" type="image/x-icon" href="assets/photo/favicon.ico">
<?php if ($recaptchaEnabled): ?>
<script src="https://www.google.com/recaptcha/api.js?hl=id" async defer></script>
<?php endif; ?>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<style>
body {
    min-height: 100vh;
    background: url("<?= htmlspecialchars($bgFile, ENT_QUOTES, "UTF-8") ?>") center/cover no-repeat;
    display: flex;
    justify-content: center;
    align-items: center;
}

.result-box{
margin-top:20px;
text-align:left;
}

.status-box{
margin-top:15px;
padding:12px;
border-radius:6px;
font-weight:bold;
}

.lulus{
background:#baf5ba;
color:#000;
}

.gagal{
background:#ffb0b0;
color:#000;
}

.lock-box{
text-align:center;
margin-top:40px;
}

.lock-box img{
width:120px;
margin-bottom:15px;
}

.lock-text{
font-size:18px;
font-weight:bold;
}

.countdown{
display:flex;
justify-content:center;
gap:15px;
margin-top:20px;
flex-wrap:wrap;
}

.cd-box{
background:rgba(255,255,255,0.1);
padding:15px;
border-radius:10px;
min-width:70px;
backdrop-filter:blur(5px);
}

.cd-box div{
font-size:24px;
font-weight:bold;
}

.cd-box span{
font-size:12px;
opacity:0.8;
}
    
.g-recaptcha {
 display: flex;
 justify-content: center;
}

@media (max-width: 480px) {
    .g-recaptcha {
        transform: scale(0.85);
        transform-origin: center;
    }
}

.maskot-video{
width:180px;
border-radius:15px;
margin-bottom:15px;
object-fit:cover;
pointer-events:none;
}

.info-lulus{
margin-top:10px;
font-size:14px;
color:#666;
text-align:center;
font-style:italic;
}

:root {
    --gx-navy: #111735;
    --gx-indigo: #343b82;
    --gx-blue: #168fe5;
    --gx-white: #ffffff;
}

html {
    min-height: 100%;
    background: url("<?= htmlspecialchars($bgFile, ENT_QUOTES, "UTF-8") ?>") center/cover no-repeat;
}

body {
    background: url("<?= htmlspecialchars($bgFile, ENT_QUOTES, "UTF-8") ?>") center/cover no-repeat;
    min-height: 100vh !important;
    margin: 0 !important;
    padding: 34px !important;
    box-sizing: border-box;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    font-family: Inter, "Segoe UI", Arial, sans-serif;
}

body * {
    box-sizing: border-box;
}

.overlay {
    display: none !important;
}

.split-layout {
    width: min(1120px, 100%);
    min-height: 650px;
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    overflow: hidden;
    border: 1px solid rgba(255, 255, 255, .24);
    border-radius: 28px;
    background: #fff;
    box-shadow: 0 28px 80px rgba(0, 0, 0, .38);
}

/* Panel kiri */
.hero-panel {
    position: relative;
    isolation: isolate;
    min-width: 0;
    min-height: 650px;
    display: flex;
    overflow: hidden;
    color: #fff;
    /* Wallpaper khusus panel kiri dari .env SCH_PICTURE.
       BG_FILE tetap digunakan untuk wallpaper utama halaman. */
    background-color: #414b91;
    background-image:
        linear-gradient(180deg, rgba(89, 108, 190, .58), rgba(44, 48, 127, .88)),
        url("<?= htmlspecialchars($schPicture, ENT_QUOTES, "UTF-8") ?>"),
        linear-gradient(145deg, #8299d6 0%, #5555a0 48%, #30366f 100%);
    background-position: center, center, center;
    background-size: cover, cover, cover;
    background-repeat: no-repeat;
}

.hero-panel::after {
    content: "";
    position: absolute;
    inset: 0;
    z-index: -1;
    background: linear-gradient(120deg, rgba(255,255,255,.12), transparent 42%);
    pointer-events: none;
}

.hero-content {
    width: 100%;
    min-height: 650px;
    padding: 48px 42px 42px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    backdrop-filter: blur(1.5px);
    -webkit-backdrop-filter: blur(1.5px);
}

.hero-brand {
    display: flex;
    align-items: center;
    gap: 14px;
    color: rgba(255,255,255,.96);
    font-size: 15px;
    font-weight: 750;
    letter-spacing: .2px;
    text-transform: uppercase;
}

.hero-icon {
    width: 58px;
    height: 58px;
    flex: 0 0 58px;
    display: grid;
    place-items: center;
    border: 1px solid rgba(255,255,255,.34);
    border-radius: 16px;
    background: rgba(255,255,255,.17);
    box-shadow: inset 0 1px 0 rgba(255,255,255,.18);
    font-size: 35px;
    line-height: 1;
}

.hero-copy {
    margin: 34px 0 auto;
    padding: 28px 0 20px;
}

.hero-copy h2 {
    margin: 0 0 22px;
    color: #fff;
    font-size: clamp(42px, 5vw, 62px);
    line-height: .99;
    font-weight: 800;
    letter-spacing: -2px;
}

.hero-copy p {
    max-width: 440px;
    margin: 0;
    color: rgba(255,255,255,.88);
    font-size: 16px;
    line-height: 1.65;
}

.hero-footer {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.hero-progress {
    display: flex;
    align-items: center;
    gap: 9px;
}

.hero-progress span {
    width: 25px;
    height: 5px;
    border-radius: 10px;
    background: rgba(255,255,255,.24);
}

.hero-progress span.active {
    width: 34px;
    background: #fff;
}

.hero-tags {
    display: flex;
    gap: 12px;
}

.hero-tags span {
    padding: 9px 15px;
    border: 1px solid rgba(255,255,255,.25);
    border-radius: 11px;
    color: rgba(255,255,255,.94);
    background: rgba(255,255,255,.12);
    font-size: 13px;
    font-weight: 600;
    backdrop-filter: blur(8px);
}

/* Panel kanan — mempertahankan form dan elemen PHP yang sudah ada */
.announcement-panel.container {
    width: auto !important;
    max-width: none !important;
    min-width: 0;
    min-height: 650px;
    margin: 0 !important;
    padding: 42px 48px !important;
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: stretch;
    border: 0 !important;
    border-radius: 0 !important;
    background: #fff !important;
    color: #171717;
    box-shadow: none !important;
}

.announcement-panel .logo-wrapper {
    display: flex;
    align-items: center;
    justify-content: flex-start;
    gap: 18px;
    margin: 0 0 22px;
}

.announcement-panel .logo {
    width: auto;
    max-width: 92px;
    max-height: 82px;
    object-fit: contain;
}

.announcement-panel h1 {
    margin: 0 0 20px;
    color: #111 !important;
    font-size: clamp(25px, 2.7vw, 32px);
    line-height: 1.25;
    font-weight: 800;
    text-align: center;
}

.announcement-panel .subtitle {
    margin: 0 0 26px;
    color: #555 !important;
    font-size: 15px;
    line-height: 1.55;
    text-align: left;
}

.announcement-panel form {
    width: 100%;
    margin: 0;
}

.announcement-panel label {
    display: block;
    margin: 0 0 8px;
    color: #222 !important;
    font-size: 14px;
    font-weight: 500;
}

.announcement-panel input[type="text"] {
    width: 100%;
    min-height: 46px;
    margin: 0 0 20px;
    padding: 12px 14px;
    border: 1px solid #d2d2d8 !important;
    border-radius: 9px !important;
    outline: none;
    background: #f5f5f7 !important;
    color: #171717 !important;
    font-size: 14px;
    box-shadow: none !important;
}

.announcement-panel input[type="text"]:focus {
    border-color: #168fe5 !important;
    box-shadow: 0 0 0 3px rgba(22,143,229,.13) !important;
}

.announcement-panel button[type="submit"] {
    width: 100%;
    min-height: 48px;
    margin: 0 0 20px;
    padding: 13px 18px;
    border: 0 !important;
    border-radius: 999px !important;
    background: linear-gradient(100deg, #219cf4, #0879ce) !important;
    color: #fff !important;
    font-size: 14px;
    font-weight: 750;
    cursor: pointer;
    box-shadow: none !important;
    transition: filter .2s ease, transform .2s ease;
}

.announcement-panel button[type="submit"]:hover {
    filter: brightness(1.06);
    transform: translateY(-1px);
}

.announcement-panel .pdf-link {
    display: block;
    align-self: flex-end;
    margin-top: 0;
    color: #168fe5 !important;
    font-size: 13px;
    text-decoration: none;
}

.announcement-panel .result-box {
    margin-top: 20px;
    color: #222;
}

.announcement-panel .status-box {
    border-radius: 10px;
    line-height: 1.5;
}

.announcement-panel .lock-box {
    margin-top: 20px;
    color: #222;
}

.announcement-panel .lock-text {
    color: #222;
}

.announcement-panel .cd-box {
    border: 1px solid #e5e7ef;
    background: #f3f5fb;
    color: #20264c;
    backdrop-filter: none;
}

.announcement-panel .info-lulus {
    color: #666;
}

.announcement-panel .g-recaptcha {
    margin: 0 0 18px;
}

/* Tablet dan ponsel */
@media (max-width: 800px) {
    body {
        padding: 20px !important;
        align-items: flex-start !important;
    }

    .split-layout {
        width: min(560px, 100%);
        grid-template-columns: 1fr;
        border-radius: 22px;
    }

    .hero-panel,
    .hero-content {
        min-height: 340px;
    }

    .hero-content {
        padding: 28px;
    }

    .hero-copy {
        margin: 20px 0 auto;
        padding: 22px 0;
    }

    .hero-copy h2 {
        font-size: clamp(38px, 9vw, 52px);
    }

    .hero-copy p {
        font-size: 14px;
    }

    .announcement-panel.container {
        min-height: 0;
        padding: 32px 28px !important;
    }
}

@media (max-width: 420px) {
    body {
        padding: 12px !important;
    }

    .split-layout {
        border-radius: 18px;
    }

    .hero-panel,
    .hero-content {
        min-height: 310px;
    }

    .hero-content {
        padding: 24px 22px;
    }

    .hero-brand {
        font-size: 12px;
    }

    .hero-icon {
        width: 48px;
        height: 48px;
        flex-basis: 48px;
    }

    .announcement-panel.container {
        padding: 28px 20px !important;
    }

    .announcement-panel .logo {
        max-width: 76px;
        max-height: 68px;
    }

    .announcement-panel h1 {
        font-size: 24px;
    }
}
</style>
<body>

<div class="overlay"></div>

<main class="split-layout">
    <section class="hero-panel" aria-label="Informasi sistem">
        <div class="hero-content">
            <div class="hero-brand">
                <div class="hero-icon" aria-hidden="true">▦</div>
                <span><?= htmlspecialchars($namaSekolah, ENT_QUOTES, "UTF-8") ?></span>
            </div>

            <div class="hero-copy">
                <h2>Sistem<br>Pengumuman<br>Kelulusan<br>Digital</h2>
                <p>Platform manajemen pengumuman kelulusan siswa yang terintegrasi, real-time, dan mudah digunakan.</p>
            </div>

            <div class="hero-footer">
                <div class="hero-progress" aria-hidden="true">
                    <span class="active"></span><span></span><span></span><span></span>
                </div>
                <div class="hero-tags">
                    <span>v2</span>
                </div>
            </div>
        </div>
    </section>

    <section class="container announcement-panel">

<div class="logo-wrapper">
<img src="assets/photo/sekolah.png" alt="<?= htmlspecialchars($namaSekolah, ENT_QUOTES, "UTF-8") ?>" class="logo">
<img src="assets/photo/disdikbud.png" alt="DISDIKBUD Kota Serang" class="logo">
</div>
<center>
<h1>PENGUMUMAN<br>KELULUSAN SEKOLAH<br><?= htmlspecialchars((string)$announcementYear, ENT_QUOTES, "UTF-8") ?></h1>
</center>
<?php if(!$websiteOpen): ?>

<!-- MODE TERKUNCI -->
<div class="lock-box">
    <video class="maskot-video" autoplay muted loop playsinline>
    <source src="assets/mp4/maskot.mp4" type="video/mp4">
    </video>
    <div class="lock-text">
        Halo!, Pengumuman Kelulusan belum dibuka ya😊
    </div>
    <?php if ($hasAnnouncementTime): ?>
    <div class="countdown">
        <div class="cd-box"><div id="hari">0</div><span>Hari</span></div>
        <div class="cd-box"><div id="jam">0</div><span>Jam</span></div>
        <div class="cd-box"><div id="menit">0</div><span>Menit</span></div>
        <div class="cd-box"><div id="detik">0</div><span>Detik</span></div>
    </div>
    <?php else: ?>
    <p>Jadwal pengumuman belum ditentukan.</p>
    <?php endif; ?>
    <a href="<?= htmlspecialchars($webSch, ENT_QUOTES, "UTF-8") ?>" class="pdf-link"><?= htmlspecialchars($namaSekolah, ENT_QUOTES, "UTF-8") ?></a>
</div>
</div>

<?php else: ?>

<!-- MODE NORMAL -->

<p class="subtitle">
Masukkan Nomor Induk Siswa Nasional (NISN) untuk melihat hasil kelulusan.
</p>

<?php if(!$data): ?>
<form method="POST">
<label>Nomor Induk Siswa Nasional</label>
<input type="text" name="nisn" placeholder="NISN pada kartu siswa" required>
    
<?php if ($recaptchaEnabled): ?>
    <div class="g-recaptcha"
         data-sitekey="<?= htmlspecialchars($recaptchaSite, ENT_QUOTES, "UTF-8") ?>">
    </div>
<?php endif; ?>
<button type="submit">LIHAT HASIL KELULUSAN</button>
</form>
<?php endif; ?>
    <a href="<?= htmlspecialchars($webSch, ENT_QUOTES, "UTF-8") ?>" class="pdf-link"><?= htmlspecialchars($namaSekolah, ENT_QUOTES, "UTF-8") ?></a>
    <?php if($data && strtolower($data['status']) == "lulus"): ?>
   <div class="info-lulus">
Dinyatakan Lulus pada <?= htmlspecialchars($announcementDateText, ENT_QUOTES, "UTF-8") ?>
</div>
<?php endif; ?>

<?php if($data): ?>

<div class="result-box">

<p><b>NISN :</b> <?= htmlspecialchars((string)$data['nisn'], ENT_QUOTES, "UTF-8") ?></p>
<p><b>Nama :</b> <?= htmlspecialchars((string)$data['nama'], ENT_QUOTES, "UTF-8") ?></p>
<?php
if($data['jk'] == "L"){
    $jkText = "Laki-Laki";
}elseif($data['jk'] == "P"){
    $jkText = "Perempuan";
}else{
    $jkText = "Tidak Diketahui";
}
?>

<p><b>Jenis Kelamin :</b> <?= htmlspecialchars($jkText, ENT_QUOTES, "UTF-8") ?></p>
<p><b>Kelas :</b> <?= htmlspecialchars((string)$data['kelas'], ENT_QUOTES, "UTF-8") ?></p>
<p><b>Status :</b> <?= htmlspecialchars((string)$data['status'], ENT_QUOTES, "UTF-8") ?></p>

<?php if($message != ""): ?>
<div class="status-box <?php echo $boxClass; ?>">
<?= htmlspecialchars($message, ENT_QUOTES, "UTF-8") ?>
</div>
<?php endif; ?>

</div>

<?php elseif($message != ""): ?>

<div class="status-box gagal">
<?= htmlspecialchars($message, ENT_QUOTES, "UTF-8") ?>
</div>

<?php endif; ?>

<?php endif; ?>

</div>
</main>
<script src="assets/js/credit.js"></script>
</body>
    <?php if(!$websiteOpen && $hasAnnouncementTime): ?>
<script>
let targetTime = <?= $target * 1000 ?>;
let serverNow = <?= $now * 1000 ?>;

let clientNow = new Date().getTime();
let offset = serverNow - clientNow;

function updateCountdown(){
    let now = new Date().getTime() + offset;
    let distance = targetTime - now;

    if(distance <= 0){
        // Minta PHP membuka website satu kali saat jadwal tercapai.
        // Tidak melakukan reload berulang jika status sudah "buka".
        if (!window.autoOpenRequested) {
            window.autoOpenRequested = true;

            fetch(window.location.pathname + '?auto_open=1', {
                method: 'GET',
                cache: 'no-store',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Gagal memperbarui status website.');
                }
                return response.json();
            })
            .then(result => {
                if (result.success && result.open) {
                    window.location.reload();
                } else {
                    window.autoOpenRequested = false;
                }
            })
            .catch(error => {
                console.error(error);
                window.autoOpenRequested = false;
            });
        }
        return;
    }

    let hari = Math.floor(distance / (1000*60*60*24));
    let jam = Math.floor((distance % (1000*60*60*24)) / (1000*60*60));
    let menit = Math.floor((distance % (1000*60*60)) / (1000*60));
    let detik = Math.floor((distance % (1000*60)) / 1000);

    document.getElementById("hari").innerText = hari;
    document.getElementById("jam").innerText = jam;
    document.getElementById("menit").innerText = menit;
    document.getElementById("detik").innerText = detik;
}

setInterval(updateCountdown, 1000);
updateCountdown();
</script>
<?php endif; ?>
</html>