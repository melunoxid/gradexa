<?php
declare(strict_types=1);

/*
 * Gradexa 2.0 - Admin Login
 * File ini mendukung lokasi admin/login.php maupun admin/defaultadminpage/login.php.
 */

$rootCandidates = [
    dirname(__DIR__, 2), // admin/defaultadminpage/login.php
    dirname(__DIR__),    // admin/login.php
    __DIR__,             // login.php di root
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
    exit('Konfigurasi Gradexa tidak ditemukan. Pastikan connection.php berada di root website.');
}

require_once $projectRoot . '/connection.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    exit('Koneksi database belum tersedia. Periksa connection.php.');
}

// Ambil konfigurasi dari tabel settings.
$settings = [];
try {
    $stmt = $pdo->query(
        "SELECT setting_key, setting_value
         FROM settings
         WHERE setting_key IN ('recaptcha_site_key', 'recaptcha_secret_key')"
    );
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $settings[$row['setting_key']] = trim((string) ($row['setting_value'] ?? ''));
    }
} catch (PDOException $e) {
    error_log('Gradexa login settings error: ' . $e->getMessage());
    http_response_code(500);
    exit('Tidak dapat membaca pengaturan login dari database.');
}

$siteKey = $settings['recaptcha_site_key'] ?? '';
$secretKey = $settings['recaptcha_secret_key'] ?? '';
$recaptchaEnabled = ($siteKey !== '' && $secretKey !== '');

$logoUrl = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/../../assets/photo/logo.png';
if ($projectRoot === dirname(__DIR__)) {
    $logoUrl = '../assets/photo/logo.png';
} elseif ($projectRoot === __DIR__) {
    $logoUrl = 'assets/photo/logo.png';
}

$errorMessage = '';
if (isset($_GET['error'])) {
    $errorMessage = 'Username atau password salah. Silakan coba lagi.';
} elseif (isset($_GET['captcha'])) {
    $errorMessage = 'Verifikasi CAPTCHA gagal. Silakan coba kembali.';
} elseif (isset($_GET['inactive'])) {
    $errorMessage = 'Akun sedang dinonaktifkan. Hubungi administrator.';
}

$appName = 'Gradexa';
try {
    $appStmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'school_name' LIMIT 1");
    $appStmt->execute();
    $schoolName = trim((string) ($appStmt->fetchColumn() ?: ''));
} catch (Throwable $e) {
    $schoolName = '';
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
    <meta name="theme-color" content="#172554">
    <title>Masuk Admin | <?= htmlspecialchars($appName, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="icon" type="image/png" href="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <?php if ($recaptchaEnabled): ?>
        <script src="https://www.google.com/recaptcha/api.js" async defer></script>
    <?php endif; ?>
    <style>
        :root {
            color-scheme: light;
            --navy: #172554;
            --blue: #2563eb;
            --muted: #64748b;
            --line: #e2e8f0;
        }
        * { box-sizing: border-box; }
        body {
            min-height: 100vh;
            margin: 0;
            padding: 28px 16px;
            display: grid;
            place-items: center;
            font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            color: #0f172a;
            background:
                radial-gradient(ellipse at 12% 12%, rgba(96,165,250,.22), transparent 35%),
                radial-gradient(ellipse at 88% 88%, rgba(129,140,248,.20), transparent 36%),
                #f1f5f9;
        }
        .login-card {
            width: min(100%, 430px);
            padding: 38px;
            border: 1px solid rgba(255,255,255,.85);
            border-radius: 24px;
            background: rgba(255,255,255,.96);
            box-shadow: 0 24px 70px rgba(15,23,42,.12);
        }
        .brand { text-align: center; margin-bottom: 28px; }
        .brand img {
            width: 76px; height: 76px; object-fit: contain;
            padding: 8px; border-radius: 20px;
            background: #eff6ff;
        }
        .eyebrow {
            margin: 17px 0 7px;
            color: var(--blue);
            font-size: 11px;
            font-weight: 800;
            letter-spacing: .16em;
            text-transform: uppercase;
        }
        h1 { margin: 0; color: var(--navy); font-size: 25px; letter-spacing: -.04em; }
        .subtitle { margin: 9px 0 0; color: var(--muted); font-size: 13px; line-height: 1.6; }
        .alert {
            margin: 0 0 18px; padding: 12px 14px;
            border: 1px solid #fecaca; border-radius: 12px;
            color: #b91c1c; background: #fef2f2;
            font-size: 13px; line-height: 1.5;
        }
        .field { margin-bottom: 17px; }
        label { display: block; margin-bottom: 8px; color: #334155; font-size: 12px; font-weight: 700; }
        input {
            width: 100%; height: 48px; padding: 0 14px;
            border: 1px solid var(--line); border-radius: 12px;
            outline: none; background: #f8fafc; color: #0f172a;
            font: inherit; font-size: 14px; transition: .2s;
        }
        input:focus {
            border-color: #60a5fa; background: #fff;
            box-shadow: 0 0 0 4px rgba(59,130,246,.12);
        }
        .captcha-wrap { margin: 4px 0 19px; overflow-x: auto; }
        .g-recaptcha { transform-origin: left top; }
        .submit {
            width: 100%; min-height: 49px; border: 0; border-radius: 12px;
            color: white; background: linear-gradient(135deg, #2563eb, #1d4ed8);
            font: inherit; font-size: 14px; font-weight: 800;
            cursor: pointer; box-shadow: 0 9px 20px rgba(37,99,235,.22);
            transition: transform .15s, box-shadow .15s;
        }
        .submit:hover { transform: translateY(-1px); box-shadow: 0 12px 24px rgba(37,99,235,.28); }
        .submit:active { transform: translateY(0); }
        .footer { margin-top: 25px; color: #94a3b8; text-align: center; font-size: 11px; }
        .footer strong { color: #64748b; font-weight: 700; }
        @media (max-width: 480px) {
            .login-card { padding: 30px 22px; border-radius: 20px; }
            h1 { font-size: 23px; }
        }
    </style>
</head>
<body>
    <main class="login-card">
        <header class="brand">
            <img src="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="Logo Gradexa"
                 onerror="this.style.display='none'">
            <div class="eyebrow">Gradexa Administration</div>
            <h1>Selamat Datang</h1>
            <p class="subtitle">Masuk ke panel pengelolaan<?= $schoolName !== '' ? ' ' . htmlspecialchars($schoolName, ENT_QUOTES, 'UTF-8') : '' ?>.</p>
        </header>

        <?php if ($errorMessage !== ''): ?>
            <div class="alert" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form method="POST" action="proses_login.php">
            <div class="field">
                <label for="username">Username</label>
                <input id="username" type="text" name="username" placeholder="Masukkan username"
                       autocomplete="username" required autofocus>
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input id="password" type="password" name="password" placeholder="Masukkan password"
                       autocomplete="current-password" required>
            </div>

            <?php if ($recaptchaEnabled): ?>
                <div class="captcha-wrap">
                    <div class="g-recaptcha"
                         data-sitekey="<?= htmlspecialchars($siteKey, ENT_QUOTES, 'UTF-8') ?>"></div>
                </div>
            <?php endif; ?>

            <button class="submit" type="submit">Masuk ke Dashboard</button>
        </form>

        <footer class="footer">
            © <?= date('Y') ?> <strong>Gradexa</strong> · Versi 2.0
        </footer>
    </main>
    <script src="../assets/js/credit.js"></script>
</body>
</html>
