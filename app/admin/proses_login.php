<?php
declare(strict_types=1);

session_start();

/*
 * Gradexa 2.0 - proses_login.php
 * Mendukung file di /admin/ maupun /admin/defaultadminpage/.
 */

function redirectLogin(string $query = ''): void
{
    $url = 'login.php' . ($query !== '' ? '?' . $query : '');
    header('Location: ' . $url, true, 303);
    exit;
}

// Temukan root project berdasarkan lokasi connection.php.
$rootCandidates = [
    dirname(__DIR__, 2), // /admin/defaultadminpage/proses_login.php
    dirname(__DIR__),    // /admin/proses_login.php
    __DIR__,
];

$projectRoot = null;
foreach ($rootCandidates as $candidate) {
    if (is_file($candidate . '/connection.php')) {
        $projectRoot = $candidate;
        break;
    }
}

if ($projectRoot === null) {
    http_response_code(500);
    exit('connection.php tidak ditemukan di root Gradexa.');
}

require_once $projectRoot . '/connection.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    exit('Koneksi database tidak tersedia.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectLogin();
}

$username = trim((string) ($_POST['username'] ?? ''));
// Jangan trim password: spasi bisa menjadi bagian dari password.
$password = (string) ($_POST['password'] ?? '');

if ($username === '' || $password === '') {
    redirectLogin('error=1');
}

// Baca konfigurasi CAPTCHA dari database.
try {
    $settingsStmt = $pdo->query(
        "SELECT setting_key, setting_value
         FROM settings
         WHERE setting_key IN ('recaptcha_site_key', 'recaptcha_secret_key')"
    );

    $captchaSettings = [];
    foreach ($settingsStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $captchaSettings[$row['setting_key']] = trim((string) ($row['setting_value'] ?? ''));
    }
} catch (PDOException $e) {
    error_log('Gradexa CAPTCHA settings error: ' . $e->getMessage());
    http_response_code(500);
    exit('Gagal membaca pengaturan keamanan login.');
}

$siteKey = $captchaSettings['recaptcha_site_key'] ?? '';
$secretKey = $captchaSettings['recaptcha_secret_key'] ?? '';
$captchaEnabled = ($siteKey !== '' && $secretKey !== '');

if ($captchaEnabled) {
    $captchaResponse = trim((string) ($_POST['g-recaptcha-response'] ?? ''));

    if ($captchaResponse === '') {
        redirectLogin('captcha=1');
    }

    $verifyUrl = 'https://www.google.com/recaptcha/api/siteverify';
    $postData = http_build_query([
        'secret' => $secretKey,
        'response' => $captchaResponse,
        'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
    ]);

    $verificationBody = false;

    if (function_exists('curl_init')) {
        $ch = curl_init($verifyUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $postData,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $verificationBody = curl_exec($ch);
        if ($verificationBody === false) {
            error_log('Gradexa reCAPTCHA cURL error: ' . curl_error($ch));
        }
        curl_close($ch);
    } else {
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content' => $postData,
                'timeout' => 10,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        $verificationBody = @file_get_contents($verifyUrl, false, $context);
    }

    $verification = is_string($verificationBody)
        ? json_decode($verificationBody, true)
        : null;

    if (!is_array($verification) || empty($verification['success'])) {
        redirectLogin('captcha=1');
    }
}

// Cari akun admin berdasarkan username.
try {
    $stmt = $pdo->prepare(
        "SELECT id, username, password, nama, role, is_active
         FROM admin_users
         WHERE username = :username
         LIMIT 1"
    );
    $stmt->execute(['username' => $username]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Gradexa admin login query error: ' . $e->getMessage());
    http_response_code(500);
    exit('Terjadi kesalahan saat memeriksa akun admin.');
}

if (
    !$admin ||
    (int) $admin['is_active'] !== 1 ||
    !password_verify($password, (string) $admin['password'])
) {
    // Pesan dibuat sama agar tidak membocorkan apakah username terdaftar.
    redirectLogin('error=1');
}

// Login berhasil.
session_regenerate_id(true);

$_SESSION['admin_id'] = (int) $admin['id'];
$_SESSION['admin'] = $admin['username'];
$_SESSION['admin_name'] = $admin['nama'] ?? $admin['username'];
$_SESSION['admin_role'] = $admin['role'] ?? 'admin';

// Catat waktu login jika kolom tersedia di struktur tabel.
try {
    $updateStmt = $pdo->prepare(
        "UPDATE admin_users SET last_login = NOW() WHERE id = :id"
    );
    $updateStmt->execute(['id' => (int) $admin['id']]);
} catch (PDOException $e) {
    // Tidak menggagalkan login jika kolom last_login belum tersedia.
    error_log('Gradexa last_login update warning: ' . $e->getMessage());
}

// Dashboard berada satu folder dengan login.php/proses_login.php.
header('Location: dashboard.php', true, 303);
exit;
