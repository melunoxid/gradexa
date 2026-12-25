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

function settingValue(PDO $pdo, string $key, string $default = ''): string
{
    $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = :key LIMIT 1');
    $stmt->execute([':key' => $key]);
    $value = $stmt->fetchColumn();
    return $value === false || $value === null ? $default : (string) $value;
}

$schoolName = settingValue($pdo, 'school_name', 'Sekolah');

/* Periode aktif: settings.active_period, atau periode terbaru jika belum diatur. */
$activePeriodId = (int) settingValue($pdo, 'active_period', '0');
if ($activePeriodId > 0) {
    $periodStmt = $pdo->prepare('SELECT id, tahun_ajaran, nama_periode FROM graduation_periods WHERE id = :id LIMIT 1');
    $periodStmt->execute([':id' => $activePeriodId]);
    $period = $periodStmt->fetch(PDO::FETCH_ASSOC);
} else {
    $periodStmt = $pdo->query('SELECT id, tahun_ajaran, nama_periode FROM graduation_periods ORDER BY tahun DESC, id DESC LIMIT 1');
    $period = $periodStmt->fetch(PDO::FETCH_ASSOC);
}
$activePeriodId = $period ? (int) $period['id'] : 0;

$success = '';
$error = '';
$old = [
    'nisn' => '',
    'nama' => '',
    'jk' => '',
    'kelas' => '',
    'status' => '',
    'keterangan' => ''
];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save'])) {
    foreach ($old as $key => $value) {
        $old[$key] = trim((string) ($_POST[$key] ?? ''));
    }

    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    } elseif ($activePeriodId < 1) {
        $error = 'Belum ada periode kelulusan. Buat periode terlebih dahulu.';
    } elseif ($old['nisn'] === '' || $old['nama'] === '' || $old['jk'] === '' ||
              $old['kelas'] === '' || $old['status'] === '') {
        $error = 'Semua kolom wajib diisi.';
    } elseif (!preg_match('/^[0-9]{10}$/', $old['nisn'])) {
        $error = 'NISN harus terdiri dari tepat 10 angka.';
    } elseif (!in_array($old['jk'], ['L', 'P'], true)) {
        $error = 'Pilihan jenis kelamin tidak valid.';
    } elseif (!in_array($old['status'], ['lulus', 'tidak_lulus'], true)) {
        $error = 'Pilihan status kelulusan tidak valid.';
    } else {
        try {
            $pdo->beginTransaction();

            $findStudent = $pdo->prepare('SELECT id FROM students WHERE nisn = :nisn LIMIT 1');
            $findStudent->execute([':nisn' => $old['nisn']]);
            $studentId = $findStudent->fetchColumn();

            if ($studentId !== false) {
                $studentId = (int) $studentId;

                $updateStudent = $pdo->prepare(
                    'UPDATE students SET nama = :nama, jenis_kelamin = :jk WHERE id = :id'
                );
                $updateStudent->execute([
                    ':nama' => $old['nama'],
                    ':jk' => $old['jk'],
                    ':id' => $studentId
                ]);
            } else {
                $insertStudent = $pdo->prepare(
                    'INSERT INTO students (nisn, nama, jenis_kelamin) VALUES (:nisn, :nama, :jk)'
                );
                $insertStudent->execute([
                    ':nisn' => $old['nisn'],
                    ':nama' => $old['nama'],
                    ':jk' => $old['jk']
                ]);
                $studentId = (int) $pdo->lastInsertId();
            }

            $enrollment = $pdo->prepare(
                'INSERT INTO student_enrollments (student_id, period_id, kelas)
                 VALUES (:student_id, :period_id, :kelas)
                 ON DUPLICATE KEY UPDATE kelas = VALUES(kelas)'
            );
            $enrollment->execute([
                ':student_id' => $studentId,
                ':period_id' => $activePeriodId,
                ':kelas' => $old['kelas']
            ]);

            $result = $pdo->prepare(
                'INSERT INTO graduation_results (student_id, period_id, status, keterangan)
                 VALUES (:student_id, :period_id, :status, :keterangan)
                 ON DUPLICATE KEY UPDATE
                    status = VALUES(status),
                    keterangan = VALUES(keterangan),
                    updated_at = CURRENT_TIMESTAMP'
            );
            $result->execute([
                ':student_id' => $studentId,
                ':period_id' => $activePeriodId,
                ':status' => $old['status'],
                ':keterangan' => $old['keterangan']
            ]);

            $pdo->commit();

            $success = 'Data siswa berhasil disimpan ke database.';
            $old = array_fill_keys(array_keys($old), '');
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = 'Data gagal disimpan: ' . $exception->getMessage();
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
<title>Tambah Data Siswa | Gradexa</title>
<link rel="icon" type="image/x-icon" href="../assets/photo/favicon.ico">
<link rel="stylesheet" href="css/dashboard.css">
<link rel="stylesheet" href="css/sidebar.css">
<style>
:root{--primary:#2878d0;--primary-dark:#1d5fae;--ink:#172b4d;--muted:#718096;--line:#e5eaf1;--surface:#fff;--page:#f4f7fb}
*{box-sizing:border-box}body{background:var(--page);color:var(--ink)}
.content{padding:30px 34px;min-width:0}
.page-heading{display:flex;justify-content:space-between;align-items:flex-start;gap:18px;margin-bottom:24px}
.eyebrow{font-size:12px;font-weight:800;letter-spacing:1.2px;color:var(--primary);text-transform:uppercase;margin:0 0 7px}
.page-heading h1{font-size:27px;line-height:1.2;margin:0 0 8px;color:#172b4d}
.page-heading p{margin:0;color:var(--muted);font-size:14px}
.back-link{display:inline-flex;align-items:center;text-decoration:none;color:#42617f;background:#fff;border:1px solid var(--line);padding:10px 14px;border-radius:10px;font-size:13px;font-weight:700;white-space:nowrap}
.form-layout{display:grid;grid-template-columns:minmax(0,1fr) 285px;gap:22px;align-items:start;max-width:1120px}
.form-card,.info-card{background:var(--surface);border:1px solid #e8edf4;border-radius:16px;box-shadow:0 8px 28px rgba(31,55,86,.055)}
.form-card{padding:26px}.card-title{display:flex;align-items:center;gap:13px;padding-bottom:20px;margin-bottom:22px;border-bottom:1px solid #edf1f6}
.title-icon{width:44px;height:44px;border-radius:13px;background:#eaf3ff;color:var(--primary);display:grid;place-items:center;font-size:21px}
.card-title h2{font-size:17px;margin:0 0 4px}.card-title p{font-size:12px;color:var(--muted);margin:0}
.alert{padding:13px 15px;border-radius:11px;margin-bottom:20px;font-size:13px;line-height:1.5}
.alert.success{background:#eaf8f0;color:#187847;border:1px solid #c8ecd7}.alert.error{background:#fff0ef;color:#b8322a;border:1px solid #ffd4d0}
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:19px 20px}.form-group{min-width:0}.form-group.full{grid-column:1/-1}
.form-group label{display:block;font-size:13px;font-weight:700;color:#344761;margin-bottom:8px}.required{color:#e05252}
.field-wrap{position:relative}.field-icon{position:absolute;left:13px;top:50%;transform:translateY(-50%);font-size:15px;color:#8a9bb0;pointer-events:none}
.form-group input,.form-group select,.form-group textarea{width:100%;border:1px solid #dce4ee;border-radius:10px;background:#fff;padding:12px 13px 12px 40px;font:inherit;font-size:13px;color:#263b53;outline:none}
.form-group input,.form-group select{height:46px}.form-group textarea{min-height:90px;resize:vertical}
.form-group input:focus,.form-group select:focus,.form-group textarea:focus{border-color:#78ace8;box-shadow:0 0 0 3px rgba(40,120,208,.11)}
.form-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:26px;padding-top:20px;border-top:1px solid #edf1f6}
.btn{display:inline-flex;align-items:center;justify-content:center;min-height:43px;padding:0 18px;border-radius:10px;text-decoration:none;font-size:13px;font-weight:750;cursor:pointer}
.btn-cancel{background:#f3f6fa;color:#52647a;border:1px solid #e5eaf1}.btn-save{background:var(--primary);color:#fff;border:1px solid var(--primary)}
.info-card{padding:22px}.info-icon{width:42px;height:42px;display:grid;place-items:center;border-radius:12px;background:#fff5df;color:#bd831c;font-size:20px;margin-bottom:15px}
.info-card h3{font-size:15px;margin:0 0 9px}.info-card p{font-size:12px;color:var(--muted);line-height:1.7;margin:0 0 15px}
.info-list{list-style:none;padding:0;margin:0}.info-list li{display:flex;gap:9px;font-size:12px;color:#52647a;line-height:1.5;margin:11px 0}.info-list span{color:#22a06b;font-weight:900}
.period-note{font-size:12px;color:#64748b;margin:0 0 18px}
@media(max-width:900px){.form-layout{grid-template-columns:1fr}.info-card{order:2}}
@media(max-width:650px){.content{padding:20px 15px}.page-heading{flex-direction:column}.page-heading h1{font-size:23px}.form-card{padding:19px}.form-grid{grid-template-columns:1fr;gap:16px}.form-group.full{grid-column:auto}.form-actions{flex-direction:column-reverse}.btn{width:100%}}
</style>
</head>
<body>
<div class="container">
    <aside class="sidebar">
        <div class="logo">
            <img src="../assets/photo/logo.png" class="logo-gradexa" alt="Logo Gradexa">
            <img src="../assets/photo/sekolah.png" class="logo-smp" alt="Logo sekolah">
            <div class="logo-text"><b><?= e($schoolName) ?></b></div>
        </div>
        <nav class="menu">
            <a href="dashboard.php">Dashboard</a>
            <a href="siswa.php" class="active">Data Siswa</a>
            <a href="settings.php">Settings</a>
            <hr>
            <a href="import/index.php">Import</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php" class="logout">Logout</a>
        </nav>
    </aside>

    <main class="content">
        <div class="page-heading">
            <div>
                <p class="eyebrow">Manajemen Data</p>
                <h1>Tambah Data Siswa</h1>
                <p>Masukkan informasi siswa ke dalam database Gradexa.</p>
            </div>
            <a href="siswa.php" class="back-link">← Kembali ke Data Siswa</a>
        </div>

        <div class="form-layout">
            <section class="form-card">
                <div class="card-title">
                    <div class="title-icon">＋</div>
                    <div><h2>Informasi Siswa</h2><p>Lengkapi seluruh kolom yang tersedia.</p></div>
                </div>

                <?php if ($success !== ''): ?><div class="alert success"><?= e($success) ?></div><?php endif; ?>
                <?php if ($error !== ''): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>

                <?php if ($period): ?>
                    <p class="period-note">Periode: <strong><?= e($period['nama_periode'] ?: $period['tahun_ajaran']) ?></strong></p>
                <?php else: ?>
                    <p class="period-note">Belum ada periode kelulusan. Buat periode terlebih dahulu sebelum menambahkan siswa.</p>
                <?php endif; ?>

                <form method="POST" autocomplete="on">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="nisn">NISN <span class="required">*</span></label>
                            <div class="field-wrap"><span class="field-icon">#</span>
                                <input id="nisn" type="text" name="nisn" inputmode="numeric" maxlength="10" pattern="[0-9]{10}" placeholder="10 digit NISN" value="<?= e($old['nisn']) ?>" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="nama">Nama Lengkap <span class="required">*</span></label>
                            <div class="field-wrap"><span class="field-icon">♙</span>
                                <input id="nama" type="text" name="nama" maxlength="150" placeholder="Nama lengkap siswa" value="<?= e($old['nama']) ?>" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="jk">Jenis Kelamin <span class="required">*</span></label>
                            <div class="field-wrap"><span class="field-icon">⚥</span>
                                <select id="jk" name="jk" required>
                                    <option value="">Pilih jenis kelamin</option>
                                    <option value="L" <?= $old['jk'] === 'L' ? 'selected' : '' ?>>Laki-laki</option>
                                    <option value="P" <?= $old['jk'] === 'P' ? 'selected' : '' ?>>Perempuan</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="kelas">Kelas <span class="required">*</span></label>
                            <div class="field-wrap"><span class="field-icon">▤</span>
                                <input id="kelas" type="text" name="kelas" maxlength="30" placeholder="Contoh: IX-A" value="<?= e($old['kelas']) ?>" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="status">Status Kelulusan <span class="required">*</span></label>
                            <div class="field-wrap"><span class="field-icon">✓</span>
                                <select id="status" name="status" required>
                                    <option value="">Pilih status</option>
                                    <option value="lulus" <?= $old['status'] === 'lulus' ? 'selected' : '' ?>>Lulus</option>
                                    <option value="tidak_lulus" <?= $old['status'] === 'tidak_lulus' ? 'selected' : '' ?>>Tidak Lulus</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-group full">
                            <label for="keterangan">Keterangan</label>
                            <div class="field-wrap"><span class="field-icon">✎</span>
                                <textarea id="keterangan" name="keterangan" maxlength="1000" placeholder="Keterangan tambahan (opsional)"><?= e($old['keterangan']) ?></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="form-actions">
                        <a href="siswa.php" class="btn btn-cancel">Batal</a>
                        <button type="submit" name="save" value="1" class="btn btn-save">▣ Simpan Data Siswa</button>
                    </div>
                </form>
            </section>

            <aside class="info-card">
                <div class="info-icon">ⓘ</div>
                <h3>Petunjuk Pengisian</h3>
                <p>Pastikan informasi yang dimasukkan sudah benar sebelum menyimpan data siswa.</p>
                <ul class="info-list">
                    <li><span>✓</span> NISN harus unik dan terdiri dari 10 angka.</li>
                    <li><span>✓</span> Nama ditulis sesuai data resmi siswa.</li>
                    <li><span>✓</span> Pilih kelas sesuai periode kelulusan.</li>
                    <li><span>✓</span> Periksa kembali status kelulusan.</li>
                </ul>
            </aside>
        </div>
    </main>
</div>
<script src="../assets/js/credit.js"></script>
</body>
</html>
