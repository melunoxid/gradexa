<?php
declare(strict_types=1);

session_start();

if (!isset($_SESSION['admin_id']) && !isset($_SESSION['admin'])) {
    header('Location: login.php');
    exit;
}

require_once dirname(__DIR__) . '/connection.php';

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function getSetting(PDO $pdo, string $key, string $default = ''): string {
    $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = :key LIMIT 1');
    $stmt->execute(['key' => $key]);
    $value = $stmt->fetchColumn();
    return $value === false ? $default : (string)$value;
}

$schoolName = getSetting($pdo, 'school_name', 'Sekolah');
$nisn = trim((string)($_GET['nisn'] ?? $_POST['nisn'] ?? ''));

if ($nisn === '' || !preg_match('/^[0-9]{10}$/', $nisn)) {
    header('Location: siswa.php');
    exit;
}

// Periode dapat dipilih lewat URL (?period_id=...), atau memakai active_period / periode terbaru.
$periodId = filter_var($_GET['period_id'] ?? $_POST['period_id'] ?? null, FILTER_VALIDATE_INT);
if (!$periodId || $periodId < 1) {
    $activePeriod = filter_var(getSetting($pdo, 'active_period'), FILTER_VALIDATE_INT);
    if ($activePeriod && $activePeriod > 0) {
        $periodId = $activePeriod;
    } else {
        $periodId = (int)$pdo->query('SELECT id FROM graduation_periods ORDER BY tahun DESC, id DESC LIMIT 1')->fetchColumn();
    }
}

if (!$periodId) {
    http_response_code(400);
    exit('Belum ada periode kelulusan. Buat periode terlebih dahulu.');
}

$studentStmt = $pdo->prepare(
    'SELECT s.id, s.nisn, s.nama, s.jenis_kelamin,
            se.kelas, gr.status, gr.keterangan
     FROM students s
     LEFT JOIN student_enrollments se
       ON se.student_id = s.id AND se.period_id = :enrollment_period
     LEFT JOIN graduation_results gr
       ON gr.student_id = s.id AND gr.period_id = :result_period
     WHERE s.nisn = :nisn
     LIMIT 1'
);
$studentStmt->execute([
    'enrollment_period' => $periodId,
    'result_period' => $periodId,
    'nisn' => $nisn
]);
$student = $studentStmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    header('Location: siswa.php');
    exit;
}

$periodStmt = $pdo->prepare('SELECT tahun_ajaran, nama_periode FROM graduation_periods WHERE id = :id LIMIT 1');
$periodStmt->execute(['id' => $periodId]);
$period = $periodStmt->fetch(PDO::FETCH_ASSOC);

if (!$period) {
    http_response_code(404);
    exit('Periode kelulusan tidak ditemukan.');
}

$data = [
    'nama' => (string)($student['nama'] ?? ''),
    'jk' => (string)($student['jenis_kelamin'] ?? ''),
    'kelas' => (string)($student['kelas'] ?? ''),
    'status' => (string)($student['status'] ?? ''),
    'keterangan' => (string)($student['keterangan'] ?? '')
];

$error = '';
$success = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update'])) {
    $token = (string)($_POST['csrf_token'] ?? '');
    $data['nama'] = trim((string)($_POST['nama'] ?? ''));
    $data['jk'] = trim((string)($_POST['jk'] ?? ''));
    $data['kelas'] = trim((string)($_POST['kelas'] ?? ''));
    $data['status'] = trim((string)($_POST['status'] ?? ''));
    $data['keterangan'] = trim((string)($_POST['keterangan'] ?? ''));

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif ($data['nama'] === '' || mb_strlen($data['nama']) > 150 || $data['kelas'] === '' || mb_strlen($data['kelas']) > 30) {
        $error = 'Nama wajib diisi (maksimal 150 karakter) dan kelas wajib diisi (maksimal 30 karakter).';
    } elseif (!in_array($data['jk'], ['L', 'P'], true)) {
        $error = 'Pilih jenis kelamin yang valid.';
    } elseif (!in_array($data['status'], ['lulus', 'tidak_lulus'], true)) {
        $error = 'Pilih status kelulusan yang valid.';
    } elseif (mb_strlen($data['keterangan']) > 2000) {
        $error = 'Keterangan maksimal 2.000 karakter.';
    } else {
        try {
            $pdo->beginTransaction();

            $updateStudent = $pdo->prepare(
                'UPDATE students SET nama = :nama, jenis_kelamin = :jk WHERE id = :id'
            );
            $updateStudent->execute([
                'nama' => $data['nama'],
                'jk' => $data['jk'],
                'id' => $student['id']
            ]);

            $upsertEnrollment = $pdo->prepare(
                'INSERT INTO student_enrollments (student_id, period_id, kelas)
                 VALUES (:student_id, :period_id, :kelas)
                 ON DUPLICATE KEY UPDATE kelas = VALUES(kelas)'
            );
            $upsertEnrollment->execute([
                'student_id' => $student['id'],
                'period_id' => $periodId,
                'kelas' => $data['kelas']
            ]);

            $upsertResult = $pdo->prepare(
                'INSERT INTO graduation_results (student_id, period_id, status, keterangan, updated_at)
                 VALUES (:student_id, :period_id, :status, :keterangan, CURRENT_TIMESTAMP)
                 ON DUPLICATE KEY UPDATE
                    status = VALUES(status),
                    keterangan = VALUES(keterangan),
                    updated_at = CURRENT_TIMESTAMP'
            );
            $upsertResult->execute([
                'student_id' => $student['id'],
                'period_id' => $periodId,
                'status' => $data['status'],
                'keterangan' => $data['keterangan'] !== '' ? $data['keterangan'] : null
            ]);

            $pdo->commit();
            $success = 'Data siswa berhasil diperbarui.';
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Gradexa edit student error: ' . $exception->getMessage());
            $error = 'Data gagal disimpan. Periksa struktur database dan log PHP.';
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
<title>Edit Data Siswa | Gradexa</title>
<link rel="stylesheet" href="css/dashboard.css">
<link rel="stylesheet" href="css/sidebar.css">
<style>
:root{--primary:#2878d0;--primary-dark:#1763b4;--ink:#172b4d;--muted:#718096;--line:#e5ebf3;--surface:#fff;--page:#f4f7fb}
*{box-sizing:border-box}
body{background:var(--page);color:var(--ink)}
.content{padding:30px clamp(18px,3vw,38px)}
.page-heading{display:flex;justify-content:space-between;align-items:flex-start;gap:18px;margin-bottom:24px}
.eyebrow{font-size:11px;font-weight:800;letter-spacing:1.5px;color:var(--primary);text-transform:uppercase;margin:0 0 7px}
.page-heading h1{font-size:26px;line-height:1.2;margin:0 0 8px;color:#172b4d}
.page-heading p{margin:0;color:var(--muted);font-size:14px}
.back-link{display:inline-flex;align-items:center;gap:8px;text-decoration:none;color:#42617f;background:#fff;border:1px solid var(--line);padding:10px 14px;border-radius:10px;font-size:13px;font-weight:700;white-space:nowrap}
.edit-layout{display:grid;grid-template-columns:minmax(0,1fr) 270px;gap:20px;align-items:start;max-width:1100px}
.form-card,.info-card{background:var(--surface);border:1px solid var(--line);border-radius:16px;box-shadow:0 8px 28px rgba(28,55,90,.055)}
.form-card{padding:26px}
.card-heading{display:flex;align-items:center;gap:13px;padding-bottom:20px;margin-bottom:22px;border-bottom:1px solid #edf1f6}
.heading-icon{width:43px;height:43px;display:grid;place-items:center;background:#eaf3ff;color:var(--primary);border-radius:12px;font-size:20px}
.card-heading h2{font-size:17px;margin:0 0 4px}
.card-heading p{font-size:12px;color:var(--muted);margin:0}
.alert{display:flex;align-items:flex-start;gap:10px;padding:13px 15px;border-radius:11px;margin-bottom:18px;font-size:13px;line-height:1.5}
.alert.success{background:#eaf8f0;color:#187747;border:1px solid #c9ecd8}
.alert.error{background:#fff0ef;color:#b93832;border:1px solid #f4d1ce}
.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:19px 17px}
.form-field{min-width:0}
.form-field.full{grid-column:1/-1}
.form-field label{display:block;font-size:12px;font-weight:750;color:#344b67;margin-bottom:8px}
.required{color:#e05252}
.form-field input,.form-field select,.form-field textarea{width:100%;padding:12px 13px;border:1px solid #dce4ee;border-radius:9px;background:#fff;color:#263b56;font:inherit;font-size:13px;outline:none}
.form-field input,.form-field select{height:45px}
.form-field textarea{min-height:90px;resize:vertical}
.form-field input:focus,.form-field select:focus,.form-field textarea:focus{border-color:#70a9e8;box-shadow:0 0 0 3px rgba(40,120,208,.11)}
.form-field input:disabled{background:#f3f6fa;color:#74849a}
.field-hint{font-size:11px;color:#8a98aa;margin:7px 0 0}
.form-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:25px;padding-top:20px;border-top:1px solid #edf1f6}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:42px;padding:0 17px;border-radius:9px;font-size:13px;font-weight:750;text-decoration:none;border:0;cursor:pointer}
.btn-cancel{background:#f1f4f8;color:#52657d}
.btn-save{background:var(--primary);color:#fff}
.info-card{padding:21px}
.info-top{display:flex;align-items:center;gap:10px;margin-bottom:15px}
.info-symbol{width:35px;height:35px;border-radius:10px;background:#eef5ff;color:var(--primary);display:grid;place-items:center}
.info-top h3{font-size:14px;margin:0}
.info-card p{font-size:12px;line-height:1.7;color:#718096;margin:0 0 13px}
.info-list{list-style:none;padding:0;margin:0}
.info-list li{display:flex;gap:9px;font-size:12px;color:#52657d;line-height:1.55;margin:11px 0}
.info-list span{color:#25a36a;font-weight:900}
.student-chip{display:inline-flex;align-items:center;gap:7px;padding:7px 10px;border-radius:8px;background:#f2f7fd;color:#416b9b;font-size:11px;font-weight:750;margin-top:4px}
@media(max-width:900px){.edit-layout{grid-template-columns:1fr}}
@media(max-width:600px){.content{padding:20px 14px}.page-heading{flex-direction:column}.page-heading h1{font-size:22px}.form-card{padding:19px 15px}.form-grid{grid-template-columns:1fr;gap:15px}.form-field.full{grid-column:auto}.form-actions{flex-direction:column-reverse}.btn{width:100%}}
</style>
</head>
<body>
<div class="container">
<aside class="sidebar">
    <div class="logo">
        <img src="../assets/photo/logo.png" class="logo-gradexa" alt="Logo Gradexa">
        <img src="../assets/photo/smpn4.png" class="logo-smp" alt="Logo sekolah">
        <div class="logo-text"><b><?= e($schoolName) ?></b></div>
    </div>
    <nav class="menu">
        <a href="dashboard.php">Dashboard</a>
        <a href="siswa.php" class="active">Data Siswa</a>
        <a href="settings.php">Settings</a>
        <hr>
        <a href="profile.php">Profile</a>
        <a href="logout.php" class="logout">Logout</a>
    </nav>
</aside>

<main class="content">
    <div class="page-heading">
        <div>
            <p class="eyebrow">Manajemen data akademik</p>
            <h1>Edit Data Siswa</h1>
            <p>Perbarui informasi siswa dengan teliti sebelum menyimpan perubahan.</p>
        </div>
        <a class="back-link" href="siswa.php">← Kembali ke Data Siswa</a>
    </div>

    <div class="edit-layout">
        <section class="form-card">
            <div class="card-heading">
                <div class="heading-icon">✎</div>
                <div>
                    <h2>Informasi Siswa</h2>
                    <p>Periode: <?= e($period['nama_periode'] ?: $period['tahun_ajaran']) ?></p>
                </div>
            </div>

            <?php if ($success): ?><div class="alert success"><strong>✓</strong><span><?= e($success) ?></span></div><?php endif; ?>
            <?php if ($error): ?><div class="alert error"><strong>!</strong><span><?= e($error) ?></span></div><?php endif; ?>

            <form method="POST" action="edit-data.php?nisn=<?= e($nisn) ?>&period_id=<?= (int)$periodId ?>">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="nisn" value="<?= e($nisn) ?>">
                <input type="hidden" name="period_id" value="<?= (int)$periodId ?>">
                <div class="form-grid">
                    <div class="form-field full">
                        <label for="nisn">NISN</label>
                        <input id="nisn" type="text" value="<?= e($nisn) ?>" disabled>
                        <p class="field-hint">NISN merupakan identitas siswa dan tidak dapat diubah dari halaman ini.</p>
                    </div>
                    <div class="form-field full">
                        <label for="nama">Nama Lengkap <span class="required">*</span></label>
                        <input id="nama" type="text" name="nama" value="<?= e($data['nama']) ?>" maxlength="150" required>
                    </div>
                    <div class="form-field">
                        <label for="jk">Jenis Kelamin <span class="required">*</span></label>
                        <select id="jk" name="jk" required>
                            <option value="">Pilih jenis kelamin</option>
                            <option value="L" <?= $data['jk'] === 'L' ? 'selected' : '' ?>>Laki-laki</option>
                            <option value="P" <?= $data['jk'] === 'P' ? 'selected' : '' ?>>Perempuan</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="kelas">Kelas <span class="required">*</span></label>
                        <input id="kelas" type="text" name="kelas" value="<?= e($data['kelas']) ?>" maxlength="30" placeholder="Contoh: IX-A" required>
                    </div>
                    <div class="form-field">
                        <label for="status">Status Kelulusan <span class="required">*</span></label>
                        <select id="status" name="status" required>
                            <option value="">Pilih status</option>
                            <option value="lulus" <?= $data['status'] === 'lulus' ? 'selected' : '' ?>>Lulus</option>
                            <option value="tidak_lulus" <?= $data['status'] === 'tidak_lulus' ? 'selected' : '' ?>>Tidak Lulus</option>
                        </select>
                    </div>
                    <div class="form-field full">
                        <label for="keterangan">Keterangan</label>
                        <textarea id="keterangan" name="keterangan" maxlength="2000" placeholder="Keterangan tambahan (opsional)"><?= e($data['keterangan']) ?></textarea>
                    </div>
                </div>
                <div class="form-actions">
                    <a href="siswa.php" class="btn btn-cancel">Batal</a>
                    <button type="submit" name="update" class="btn btn-save">✓ Simpan Perubahan</button>
                </div>
            </form>
        </section>

        <aside class="info-card">
            <div class="info-top"><div class="info-symbol">ⓘ</div><h3>Informasi Pengeditan</h3></div>
            <p>Pastikan data yang diperbarui sudah sesuai dengan dokumen dan informasi resmi siswa.</p>
            <ul class="info-list">
                <li><span>✓</span> NISN tidak dapat diubah pada halaman ini.</li>
                <li><span>✓</span> Nama dan kelas wajib diisi.</li>
                <li><span>✓</span> Status disimpan sesuai periode kelulusan yang dipilih.</li>
                <li><span>✓</span> Nilai akhir tidak digunakan dalam Gradexa 2.0.</li>
            </ul>
            <div class="student-chip">▣ Data siswa · <?= e($nisn) ?></div>
        </aside>
    </div>
</main>
</div>
<script src="../assets/js/credit.js"></script>
</body>
</html>
