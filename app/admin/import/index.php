<?php
declare(strict_types=1);

session_start();

/*
 * Gradexa 2.0 - Import Data Siswa
 * Lokasi file: /admin/import/index.php
 */

if (!isset($_SESSION['admin_id']) && !isset($_SESSION['admin'])) {
    header('Location: ../login.php');
    exit;
}

$projectRoot = dirname(__DIR__, 2);
require_once $projectRoot . '/connection.php';

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$messages = [];
$summary = null;
$period = null;
$periodId = 0;

/* Ambil periode aktif dari settings, atau gunakan periode terbaru. */
$stmtActive = $pdo->prepare(
    "SELECT setting_value
     FROM settings
     WHERE setting_key = 'active_period'
     LIMIT 1"
);
$stmtActive->execute();
$activePeriodValue = $stmtActive->fetchColumn();

if ($activePeriodValue !== false && ctype_digit((string) $activePeriodValue)) {
    $periodId = (int) $activePeriodValue;
}

if ($periodId > 0) {
    $stmtPeriod = $pdo->prepare(
        'SELECT id, tahun, tahun_ajaran, nama_periode
         FROM graduation_periods
         WHERE id = :id
         LIMIT 1'
    );
    $stmtPeriod->execute(['id' => $periodId]);
    $period = $stmtPeriod->fetch(PDO::FETCH_ASSOC);
}

if (!$period) {
    $stmtPeriod = $pdo->query(
        'SELECT id, tahun, tahun_ajaran, nama_periode
         FROM graduation_periods
         ORDER BY tahun DESC, id DESC
         LIMIT 1'
    );
    $period = $stmtPeriod->fetch(PDO::FETCH_ASSOC);
}

$periodId = $period ? (int) $period['id'] : 0;

/* Proses file CSV. */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $messages[] = [
            'type' => 'error',
            'text' => 'Permintaan tidak valid. Muat ulang halaman lalu coba lagi.'
        ];
    } elseif (!$period) {
        $messages[] = [
            'type' => 'error',
            'text' => 'Belum ada periode kelulusan. Buat periode terlebih dahulu.'
        ];
    } elseif (!isset($_FILES['file'])) {
        $messages[] = [
            'type' => 'error',
            'text' => 'Pilih file CSV terlebih dahulu.'
        ];
    } else {
        $upload = $_FILES['file'];

        if ($upload['error'] !== UPLOAD_ERR_OK) {
            $messages[] = [
                'type' => 'error',
                'text' => 'Upload gagal. Kode error: ' . (int) $upload['error']
            ];
        } elseif (!is_uploaded_file($upload['tmp_name'])) {
            $messages[] = [
                'type' => 'error',
                'text' => 'File upload tidak valid.'
            ];
        } elseif ((int) $upload['size'] > 5 * 1024 * 1024) {
            $messages[] = [
                'type' => 'error',
                'text' => 'Ukuran file maksimal 5 MB.'
            ];
        } elseif (strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION)) !== 'csv') {
            $messages[] = [
                'type' => 'error',
                'text' => 'Format file harus CSV.'
            ];
        } else {
            $handle = fopen($upload['tmp_name'], 'rb');

            if ($handle === false) {
                $messages[] = [
                    'type' => 'error',
                    'text' => 'File CSV tidak dapat dibaca.'
                ];
            } else {
                /*
                 * Deteksi pemisah sederhana: koma atau titik koma.
                 * Baris pertama wajib berisi nama kolom.
                 */
                $firstLine = fgets($handle);
                rewind($handle);

                $delimiter = ',';
                if ($firstLine !== false
                    && substr_count($firstLine, ';') > substr_count($firstLine, ',')) {
                    $delimiter = ';';
                }

                $header = fgetcsv($handle, 0, $delimiter);

                if ($header === false || count($header) < 5) {
                    $messages[] = [
                        'type' => 'error',
                        'text' => 'Header CSV tidak valid atau kolomnya kurang.'
                    ];
                } else {
                    // Hilangkan BOM UTF-8 dari kolom pertama jika ada.
                    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);

                    $header = array_map(
                        static fn($value): string => strtolower(trim((string) $value)),
                        $header
                    );

                    $requiredColumns = [
                        'nisn',
                        'nama',
                        'jenis_kelamin',
                        'kelas',
                        'status'
                    ];

                    $missingColumns = array_diff($requiredColumns, $header);

                    if ($missingColumns) {
                        $messages[] = [
                            'type' => 'error',
                            'text' => 'Kolom wajib belum lengkap: ' . implode(', ', $missingColumns)
                        ];
                    } else {
                        $columnIndex = array_flip($header);
                        $success = 0;
                        $skipped = 0;
                        $lineNumber = 1;
                        $rowMessages = [];

                        try {
                            $pdo->beginTransaction();

                            $stmtFindStudent = $pdo->prepare(
                                'SELECT id FROM students WHERE nisn = :nisn LIMIT 1'
                            );

                            $stmtInsertStudent = $pdo->prepare(
                                'INSERT INTO students
                                    (nisn, nama, jenis_kelamin, created_at)
                                 VALUES
                                    (:nisn, :nama, :jk, NOW())'
                            );

                            $stmtUpdateStudent = $pdo->prepare(
                                'UPDATE students
                                 SET nama = :nama, jenis_kelamin = :jk
                                 WHERE id = :id'
                            );

                            $stmtEnrollment = $pdo->prepare(
                                'INSERT INTO student_enrollments
                                    (student_id, period_id, kelas)
                                 VALUES
                                    (:student_id, :period_id, :kelas)
                                 ON DUPLICATE KEY UPDATE kelas = VALUES(kelas)'
                            );

                            $stmtResult = $pdo->prepare(
                                'INSERT INTO graduation_results
                                    (student_id, period_id, status, keterangan, updated_at)
                                 VALUES
                                    (:student_id, :period_id, :status, :keterangan, NOW())
                                 ON DUPLICATE KEY UPDATE
                                    status = VALUES(status),
                                    keterangan = VALUES(keterangan),
                                    updated_at = NOW()'
                            );

                            while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
                                $lineNumber++;

                                if ($data === [null] || $data === false) {
                                    continue;
                                }

                                $getValue = static function (string $column) use ($columnIndex, $data): string {
                                    if (!isset($columnIndex[$column])) {
                                        return '';
                                    }

                                    return trim((string) ($data[$columnIndex[$column]] ?? ''));
                                };

                                $nisn = $getValue('nisn');
                                $nama = $getValue('nama');
                                $jk = strtoupper($getValue('jenis_kelamin'));
                                $kelas = $getValue('kelas');
                                $status = strtolower($getValue('status'));
                                $keterangan = $getValue('keterangan');

                                if ($nisn === '' && $nama === '') {
                                    continue;
                                }

                                $error = null;

                                if (!preg_match('/^\d{10}$/', $nisn)) {
                                    $error = 'NISN harus tepat 10 digit.';
                                } elseif ($nama === '') {
                                    $error = 'Nama tidak boleh kosong.';
                                } elseif (!in_array($jk, ['L', 'P'], true)) {
                                    $error = 'Jenis kelamin harus L atau P.';
                                } elseif ($kelas === '') {
                                    $error = 'Kelas tidak boleh kosong.';
                                } elseif (!in_array($status, ['lulus', 'tidak_lulus'], true)) {
                                    $error = 'Status harus lulus atau tidak_lulus.';
                                }

                                if ($error !== null) {
                                    $skipped++;
                                    $rowMessages[] = [
                                        'type' => 'error',
                                        'text' => 'Baris ' . $lineNumber . ' (' . ($nisn !== '' ? $nisn : 'tanpa NISN') . '): ' . $error
                                    ];
                                    continue;
                                }

                                $stmtFindStudent->execute(['nisn' => $nisn]);
                                $studentId = $stmtFindStudent->fetchColumn();

                                if ($studentId !== false) {
                                    $studentId = (int) $studentId;
                                    $stmtUpdateStudent->execute([
                                        'nama' => $nama,
                                        'jk' => $jk,
                                        'id' => $studentId
                                    ]);
                                } else {
                                    $stmtInsertStudent->execute([
                                        'nisn' => $nisn,
                                        'nama' => $nama,
                                        'jk' => $jk
                                    ]);
                                    $studentId = (int) $pdo->lastInsertId();
                                }

                                $stmtEnrollment->execute([
                                    'student_id' => $studentId,
                                    'period_id' => $periodId,
                                    'kelas' => $kelas
                                ]);

                                $stmtResult->execute([
                                    'student_id' => $studentId,
                                    'period_id' => $periodId,
                                    'status' => $status,
                                    'keterangan' => $keterangan !== '' ? $keterangan : null
                                ]);

                                $success++;
                                $rowMessages[] = [
                                    'type' => 'success',
                                    'text' => 'Baris ' . $lineNumber . ': ' . $nisn . ' — ' . $nama . ' berhasil diimpor.'
                                ];
                            }

                            $pdo->commit();

                            $summary = [
                                'success' => $success,
                                'skipped' => $skipped
                            ];

                            $messages = array_merge($messages, $rowMessages);

                            $messages[] = [
                                'type' => 'success',
                                'text' => 'Import selesai. ' . $success . ' data berhasil diproses, ' . $skipped . ' baris dilewati.'
                            ];
                        } catch (Throwable $exception) {
                            if ($pdo->inTransaction()) {
                                $pdo->rollBack();
                            }

                            $messages[] = [
                                'type' => 'error',
                                'text' => 'Import dibatalkan karena kesalahan database: ' . $exception->getMessage()
                            ];
                        }
                    }
                }

                fclose($handle);
            }
        }
    }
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
<title>Import Data Siswa - Gradexa</title>
<link rel="icon" type="image/x-icon" href="../../assets/photo/favicon.ico">
<link rel="stylesheet" href="../css/dashboard.css">
<link rel="stylesheet" href="../css/sidebar.css">

<style>
.import-box {
    background:#fff;
    padding:22px;
    border-radius:15px;
    box-shadow:0 5px 18px rgba(0,0,0,.06);
    margin-top:20px;
}

.import-description {
    color:#738099;
    font-size:13px;
    line-height:1.7;
}

.import-form {
    display:flex;
    align-items:center;
    flex-wrap:wrap;
    gap:12px;
    margin-top:18px;
}

.import-form input[type=file] {
    max-width:100%;
    padding:10px;
    border:1px solid #e1e7f0;
    border-radius:9px;
    background:#fafbfd;
}

.btn {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    background:#22a568;
    color:#fff;
    border:0;
    padding:11px 17px;
    border-radius:9px;
    font-weight:700;
    cursor:pointer;
}

.btn:hover {
    filter:brightness(.95);
}

.btn:disabled {
    opacity:.6;
    cursor:not-allowed;
}

.notice {
    padding:11px 14px;
    border-radius:9px;
    margin-top:12px;
    font-size:13px;
    line-height:1.5;
}

.notice.success {
    background:#eaf8f0;
    color:#187747;
    border:1px solid #c9ecd8;
}

.notice.error {
    background:#fff0ef;
    color:#b93832;
    border:1px solid #f4d1ce;
}

.log-box {
    background:#0f172a;
    color:#d5deed;
    min-height:100px;
    max-height:320px;
    overflow-y:auto;
    margin-top:18px;
    padding:13px;
    border-radius:10px;
    font-size:12px;
    line-height:1.8;
}

.log-success {
    color:#4ade80;
}

.log-error {
    color:#fca5a5;
}

.csv-example {
    margin-top:18px;
    padding:14px;
    background:#f6f8fc;
    border:1px solid #e8edf5;
    border-radius:10px;
    overflow-x:auto;
}

.csv-example code {
    display:block;
    color:#33415e;
    font-size:12px;
    white-space:pre;
}

.summary {
    display:flex;
    flex-wrap:wrap;
    gap:12px;
    margin-top:15px;
}

.summary span {
    padding:9px 12px;
    background:#f3f6fb;
    border-radius:8px;
    color:#42516d;
    font-size:12px;
    font-weight:700;
}

@media(max-width:600px) {
    .import-form {
        align-items:stretch;
        flex-direction:column;
    }

    .import-form input,
    .import-form button {
        width:100%;
    }
}
</style>
</head>

<body>
<div class="container">

<aside class="sidebar">
    <div class="logo">
        <img src="../../assets/photo/logo.png" class="logo-gradexa" alt="Logo Gradexa">
        <img src="../../assets/photo/sekolah.png" class="logo-smp" alt="Logo sekolah">
        <div class="logo-text">
            <b>Gradexa</b>
        </div>
    </div>

    <nav class="menu">
        <a href="../dashboard.php">Dashboard</a>
        <a href="../siswa.php">Data Siswa</a>
        <a href="index.php" class="active">Import Data</a>
        <a href="../settings.php">Settings</a>
        <hr>
        <a href="../profile.php">Profile</a>
        <a href="../logout.php" class="logout">Logout</a>
    </nav>
</aside>

<main class="content">
    <h2>Import Data Siswa</h2>

    <?php if ($period): ?>
        <p style="color:#8993a7;font-size:12px;margin-top:-8px;">
            Periode tujuan:
            <?= e($period['nama_periode'] ?: $period['tahun_ajaran']) ?>
        </p>
    <?php else: ?>
        <div class="notice error">
            Belum ada periode kelulusan. Buat periode terlebih dahulu sebelum import.
        </div>
    <?php endif; ?>

    <div class="import-box">
        <p class="import-description">
            Unggah file CSV untuk memasukkan data siswa ke database Gradexa.
            Jika NISN sudah terdaftar, data nama dan jenis kelamin akan diperbarui,
            sedangkan kelas dan hasil kelulusan diperbarui untuk periode yang dipilih.
        </p>

        <form method="POST" enctype="multipart/form-data" class="import-form">
            <input type="hidden"
                   name="csrf_token"
                   value="<?= e($_SESSION['csrf_token']) ?>">

            <input type="file"
                   name="file"
                   accept=".csv,text/csv"
                   required
                   <?= !$period ? 'disabled' : '' ?>>

            <button type="submit"
                    name="import"
                    class="btn"
                    <?= !$period ? 'disabled' : '' ?>>
                Import Data
            </button>
        </form>

        <div class="csv-example">
            <strong style="display:block;margin-bottom:8px;color:#34415e;font-size:12px;">
                Format CSV (baris pertama adalah header)
            </strong>
            <code>nisn,nama,jenis_kelamin,kelas,status,keterangan
1234567890,Andi,L,9A,lulus,-
1234567891,Budi,L,9A,tidak_lulus,Administrasi</code>
        </div>

        <p class="import-description">
            Kolom wajib: <b>nisn</b>, <b>nama</b>, <b>jenis_kelamin</b>,
            <b>kelas</b>, dan <b>status</b>. Kolom <b>keterangan</b> opsional.
            NISN harus 10 digit, jenis kelamin L/P, dan status lulus/tidak_lulus.
            Maksimal ukuran file 5 MB.
        </p>

        <?php if ($summary !== null): ?>
            <div class="summary">
                <span>Berhasil: <?= (int) $summary['success'] ?></span>
                <span>Dilewati: <?= (int) $summary['skipped'] ?></span>
            </div>
        <?php endif; ?>

        <?php if ($messages): ?>
            <div class="log-box" aria-live="polite">
                <?php foreach ($messages as $message): ?>
                    <div class="<?= $message['type'] === 'error' ? 'log-error' : 'log-success' ?>">
                        <?= $message['type'] === 'error' ? '✖ ' : '✓ ' ?><?= e($message['text']) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</main>
<script src="../../assets/js/credit.js"></script>
</div>
</body>
</html>
