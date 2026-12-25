<?php
declare(strict_types=1);

$envFile = __DIR__ . '/.env';

if (!is_file($envFile) || !is_readable($envFile)) {
    error_log('[Gradexa] File .env tidak ditemukan atau tidak dapat dibaca.');
    http_response_code(500);
    exit('Konfigurasi aplikasi tidak tersedia.');
}

$env = [];

foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    $line = trim($line);

    if ($line === '' || strpos($line, '#') === 0) {
        continue;
    }

    $parts = explode('=', $line, 2);
    if (count($parts) !== 2) {
        continue;
    }

    $key = trim($parts[0]);
    $value = trim($parts[1]);

    if (
        strlen($value) >= 2 &&
        (($value[0] === '"' && substr($value, -1) === '"') ||
         ($value[0] === "'" && substr($value, -1) === "'"))
    ) {
        $value = substr($value, 1, -1);
    }

    $env[$key] = $value;
}

/* Helper untuk membaca nilai .env jika masih dibutuhkan. */
if (!function_exists('env')) {
    function env(string $key, string $default = ''): string
    {
        global $env;
        return (string)($env[$key] ?? $default);
    }
}

$dbHost = env('DB_HOST', 'localhost');
$dbPort = env('DB_PORT', '3306');
$dbName = env('DB_DATABASE');
$dbUser = env('DB_USERNAME');
$dbPass = env('DB_PASSWORD');
$dbCharset = env('DB_CHARSET', 'utf8mb4');

if ($dbName === '' || $dbUser === '') {
    error_log('[Gradexa] DB_DATABASE atau DB_USERNAME belum diatur di .env.');
    http_response_code(500);
    exit('Konfigurasi database belum lengkap.');
}

try {
    $dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset={$dbCharset}";

    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_PERSISTENT         => false,
    ]);
} catch (PDOException $e) {
    error_log('[Gradexa DB] ' . $e->getMessage());
    http_response_code(500);
    exit('Tidak dapat terhubung ke database. Periksa konfigurasi server.');
}
