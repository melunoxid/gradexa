<?php
declare(strict_types=1);

session_start();

/*
 * Gradexa 2.0 - Data Siswa
 * Lokasi: /admin/siswa.php
 */

if (!isset($_SESSION['admin_id']) && !iAsset($_SESSION['admin'])) {
    header('Location: login.php');
    exit;
}

$projectRoot = dirname(__DIR__);
require_once $projectRoot . '/connection.php';

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/* CSRF token dan notifikasi aksi hapus. */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$deleteSuccess = (string) ($_SESSION['delete_success'] ?? '');
$deleteError = (string) ($_SESSION['delete_error'] ?? '');
unset($_SESSION['delete_success'], $_SESSION['delete_error']);

/* Ambil pengaturan sekolah dari database. */
$settings = [];
$stmtSettings = $pdo->query(
    'SELECT setting_key, setting_value FROM settings'
);

foreach ($stmtSettings->fetchAll(PDO::FETCH_ASSOC) as $setting) {
    $settings[$setting['setting_key']] = $setting['setting_value'];
}

$namaSekolah = $settings['school_name'] ?? 'Sekolah';

/* Tentukan periode aktif; jika belum disetel, gunakan periode terbaru. */
$periodId = isset($settings['active_period'])
    && ctype_digit((string) $settings['active_period'])
        ? (int) $settings['active_period']
        : 0;

if ($periodId > 0) {
    $stmtPeriod = $pdo->prepare(
        'SELECT id, tahun, tahun_ajaran, nama_periode
         FROM graduation_periods
         WHERE id = :id
         LIMIT 1'
    );
    $stmtPeriod->execute(['id' => $periodId]);
    $period = $stmtPeriod->fetch(PDO::FETCH_ASSOC);
} else {
    $stmtPeriod = $pdo->query(
        'SELECT id, tahun, tahun_ajaran, nama_periode
         FROM graduation_periods
         ORDER BY tahun DESC, id DESC
         LIMIT 1'
    );
    $period = $stmtPeriod->fetch(PDO::FETCH_ASSOC);
}

$periodId = $period ? (int) $period['id'] : 0;

/* Pencarian dan pagination. */
$search = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 50;

$where = '';
$params = ['period_id' => $periodId];

if ($search !== '') {
    // Placeholder dibuat berbeda agar kompatibel dengan PDO native prepares.
    $where = ' AND (
        s.nisn LIKE :search_nisn
        OR s.nama LIKE :search_nama
        OR s.jenis_kelamin LIKE :search_jk
        OR se.kelas LIKE :search_kelas
        OR gr.status LIKE :search_status
        OR gr.keterangan LIKE :search_keterangan
    )';

    $like = '%' . $search . '%';

    $params += [
        'search_nisn' => $like,
        'search_nama' => $like,
        'search_jk' => $like,
        'search_kelas' => $like,
        'search_status' => $like,
        'search_keterangan' => $like
    ];
}

/* Hitung jumlah data sesuai periode dan pencarian. */
$sqlCount = '
    SELECT COUNT(*)
    FROM student_enrollments se
    INNER JOIN students s ON s.id = se.student_id
    LEFT JOIN graduation_results gr
        ON gr.student_id = se.student_id
        AND gr.period_id = se.period_id
    WHERE se.period_id = :period_id
' . $where;

$stmtCount = $pdo->prepare($sqlCount);
$stmtCount->execute($params);
$totalData = (int) $stmtCount->fetchColumn();

$totalPages = max(1, (int) ceil($totalData / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

/* Ambil data siswa untuk halaman saat ini. */
$sqlStudents = '
    SELECT
        s.id AS student_id,
        s.nisn,
        s.nama,
        s.jenis_kelamin,
        se.kelas,
        gr.status,
        gr.keterangan
    FROM student_enrollments se
    INNER JOIN students s ON s.id = se.student_id
    LEFT JOIN graduation_results gr
        ON gr.student_id = se.student_id
        AND gr.period_id = se.period_id
    WHERE se.period_id = :period_id
' . $where . '
    ORDER BY s.nama ASC
    LIMIT :limit OFFSET :offset
';

$stmtStudents = $pdo->prepare($sqlStudents);

foreach ($params as $key => $value) {
    $type = $key === 'period_id'
        ? PDO::PARAM_INT
        : PDO::PARAM_STR;

    $stmtStudents->bindValue(':' . $key, $value, $type);
}

$stmtStudents->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmtStudents->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtStudents->execute();

$dataHalaman = $stmtStudents->fetchAll(PDO::FETCH_ASSOC);

$firstItem = $totalData > 0 ? $offset + 1 : 0;
$lastItem = min($offset + $perPage, $totalData);

function pageUrl(int $page, string $search): string
{
    $params = ['page' => $page];

    if ($search !== '') {
        $params['q'] = $search;
    }

    return '?' . http_build_query($params);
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
<title>Data Siswa - <?= e($namaSekolah) ?></title>
<link rel="icon" type="image/x-icon" href="../assets/photo/favicon.ico">
<link rel="stylesheet" href="css/dashboard.css">
<link rel="stylesheet" href="css/sidebar.css">
<link rel="stylesheet" href="css/siswa.css">

<style>
.student-toolbar {
    display:flex;
    align-items:center;
    justify-content:space-between;
    flex-wrap:wrap;
    gap:14px;
    margin:18px 0;
}

.student-actions {
    display:flex;
    flex-wrap:wrap;
    gap:10px;
}

.student-actions .btn-action {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:7px;
    min-height:42px;
    padding:10px 16px;
    border:0;
    border-radius:10px;
    background:#286fe8;
    color:#fff;
    text-decoration:none;
    font-size:13px;
    font-weight:700;
    cursor:pointer;
    transition:.2s ease;
}

.student-actions .btn-action:hover {
    filter:brightness(1.07);
    transform:translateY(-1px);
}

.student-actions .btn-refresh {
    background:#eef3ff;
    color:#315ca8;
}

.student-search {
    display:flex;
    align-items:center;
    gap:9px;
    width:min(390px,100%);
    min-height:44px;
    padding:0 13px;
    border:1px solid #e0e6f1;
    border-radius:12px;
    background:#fff;
    box-shadow:0 4px 14px rgba(30,50,90,.04);
}

.student-search:focus-within {
    border-color:#6b94ed;
    box-shadow:0 0 0 3px rgba(69,119,230,.12);
}

.student-search .search-icon {
    color:#8793aa;
    font-size:17px;
}

.student-search input {
    width:100%;
    min-width:0;
    border:0;
    outline:0;
    background:transparent;
    color:#26334e;
    font-size:13px;
}

.student-search button {
    border:0;
    background:transparent;
    color:#7b879e;
    font-size:18px;
    cursor:pointer;
    padding:3px 5px;
}

.table-container {
    overflow:hidden;
    border:1px solid #e8edf5;
    border-radius:15px;
    background:#fff;
    box-shadow:0 8px 26px rgba(32,52,91,.055);
}

.table-meta {
    display:flex;
    justify-content:space-between;
    align-items:center;
    flex-wrap:wrap;
    gap:8px;
    padding:15px 18px;
    border-bottom:1px solid #edf0f6;
    color:#7d879b;
    font-size:12px;
}

.table-meta strong {
    color:#34415e;
}

.table-scroll {
    width:100%;
    overflow-x:auto;
}

.table-scroll table {
    width:100%;
    min-width:900px;
    border-collapse:separate;
    border-spacing:0;
}

.table-scroll thead th {
    padding:14px 13px;
    background:#f6f8fc;
    color:#65718a;
    text-align:left;
    white-space:nowrap;
    font-size:11px;
    font-weight:800;
    letter-spacing:.45px;
    text-transform:uppercase;
    border-bottom:1px solid #e9edf4;
}

.table-scroll tbody td {
    padding:13px;
    color:#46516a;
    font-size:12px;
    border-bottom:1px solid #f0f2f7;
    vertical-align:middle;
}

.table-scroll tbody tr:last-child td {
    border-bottom:0;
}

.table-scroll tbody tr:hover {
    background:#f9fbff;
}

.table-scroll tbody td:first-child {
    color:#9aa4b7;
    font-weight:700;
}

.student-name {
    color:#273653;
    font-weight:700;
}

.student-nisn {
    display:inline-block;
    padding:5px 8px;
    border-radius:7px;
    background:#f2f5fb;
    color:#65728d;
    font-family:monospace;
    font-size:11px;
}

.status-pill {
    display:inline-flex;
    align-items:center;
    gap:6px;
    padding:5px 9px;
    border-radius:30px;
    font-size:10px;
    font-weight:800;
}

.status-pill::before {
    content:"";
    width:6px;
    height:6px;
    border-radius:50%;
    background:currentColor;
}

.status-lulus {
    color:#16834f;
    background:#eaf8f0;
}

.status-gagal {
    color:#c34b56;
    background:#fff0f1;
}

.status-other {
    color:#8a6a20;
    background:#fff8e7;
}

.row-actions {
    display:flex;
    align-items:center;
    gap:6px;
}

.row-actions .btn {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-width:48px;
    padding:7px 10px;
    border:0;
    border-radius:7px;
    text-decoration:none;
    font-size:11px;
    font-weight:750;
    cursor:pointer;
}

.row-actions .btn.edit {
    color:#2866c9;
    background:#edf4ff;
}

.row-actions .btn.delete {
    color:#bd3946;
    background:#fff0f1;
}

.row-actions form {
    margin:0;
}

.empty-state {
    padding:38px 15px !important;
    text-align:center;
    color:#8993a7 !important;
}

.pagination-wrap {
    display:flex;
    justify-content:space-between;
    align-items:center;
    flex-wrap:wrap;
    gap:12px;
    padding:14px 18px;
    border-top:1px solid #edf0f6;
}

.pagination-info {
    color:#8993a7;
    font-size:11px;
}

.pagination {
    display:flex;
    align-items:center;
    flex-wrap:wrap;
    gap:5px;
}

.pagination a,
.pagination span {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-width:32px;
    height:32px;
    padding:0 9px;
    border-radius:8px;
    color:#65718a;
    background:#f4f6fa;
    text-decoration:none;
    font-size:11px;
    font-weight:700;
}

.pagination a:hover {
    background:#e8efff;
    color:#2866c9;
}

.pagination .current {
    background:#286fe8;
    color:#fff;
}

.pagination .disabled {
    opacity:.4;
    pointer-events:none;
}

.notice {
    padding:12px 15px;
    margin:14px 0;
    border-radius:10px;
    font-size:13px;
}

.notice.success {
    color:#187747;
    background:#eaf8f0;
    border:1px solid #c9ecd8;
}

.notice.error {
    color:#b93832;
    background:#fff0ef;
    border:1px solid #f4d1ce;
}

@media(max-width:650px) {
    .student-toolbar {
        align-items:stretch;
    }

    .student-search {
        width:100%;
        order:-1;
    }

    .student-actions {
        width:100%;
    }

    .student-actions .btn-action {
        flex:1;
    }

    .pagination-wrap {
        align-items:flex-start;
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
        <a href="siswa.php" class="active">Data Siswa</a>
        <a href="settings.php">Settings</a>
        <hr>
        <a href="profile.php">Profile</a>
        <a href="logout.php" class="logout">Logout</a>
    </nav>
</aside>

<main class="content">
    <h2>Data Siswa</h2>

    <?php if ($period): ?>
        <p style="color:#8993a7;font-size:12px;margin-top:-8px;">
            Periode:
            <?= e($period['nama_periode'] ?: $period['tahun_ajaran']) ?>
        </p>
    <?php else: ?>
        <p style="color:#a66b20;font-size:12px;margin-top:-8px;">
            Belum ada periode kelulusan. Tambahkan periode terlebih dahulu.
        </p>
    <?php endif; ?>

    <?php if ($deleteSuccess !== ''): ?>
        <div class="notice success"><?= e($deleteSuccess) ?></div>
    <?php endif; ?>

    <?php if ($deleteError !== ''): ?>
        <div class="notice error"><?= e($deleteError) ?></div>
    <?php endif; ?>

    <div class="student-toolbar">
        <div class="student-actions">
            <a href="tambah-data.php" class="btn-action">
                ＋ Tambah Data Siswa
            </a>

            <button type="button"
                    onclick="location.reload()"
                    class="btn-action btn-refresh">
                ↻ Refresh
            </button>
        </div>

        <form class="student-search" method="get" action="siswa.php">
            <span class="search-icon">⌕</span>

            <input type="search"
                   id="search"
                   name="q"
                   value="<?= e($search) ?>"
                   placeholder="Cari NISN, nama, kelas, status..."
                   autocomplete="off">

            <?php if ($search !== ''): ?>
                <a href="siswa.php"
                   aria-label="Hapus pencarian"
                   style="color:#7b879e;text-decoration:none;">×</a>
            <?php endif; ?>

            <button type="submit" aria-label="Cari">↵</button>
        </form>
    </div>

    <div class="table-container">
        <div class="table-meta">
            <span>Daftar seluruh data siswa</span>
            <span>
                Menampilkan
                <strong><?= $firstItem ?>–<?= $lastItem ?></strong>
                dari
                <strong><?= $totalData ?></strong> data
            </span>
        </div>

        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>NISN</th>
                        <th>Nama Lengkap</th>
                        <th>L/P</th>
                        <th>Kelas</th>
                        <th>Keterangan</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (!$dataHalaman): ?>
                    <tr>
                        <td colspan="8" class="empty-state">
                            <?= $search !== ''
                                ? 'Tidak ada siswa yang cocok dengan pencarian.'
                                : 'Belum ada data siswa pada periode ini.' ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($dataHalaman as $index => $s): ?>
                        <?php
                        $status = strtolower(trim((string) ($s['status'] ?? '')));

                        $statusClass = $status === 'lulus'
                            ? 'status-lulus'
                            : ($status === 'tidak_lulus'
                                ? 'status-gagal'
                                : 'status-other');

                        $statusLabel = $status === 'tidak_lulus'
                            ? 'Tidak Lulus'
                            : ($status !== ''
                                ? ucfirst($status)
                                : 'Belum diatur');
                        ?>

                        <tr>
                            <td><?= $offset + $index + 1 ?></td>

                            <td>
                                <span class="student-nisn">
                                    <?= e($s['nisn']) ?>
                                </span>
                            </td>

                            <td>
                                <span class="student-name">
                                    <?= e($s['nama']) ?>
                                </span>
                            </td>

                            <td><?= e($s['jenis_kelamin']) ?></td>
                            <td><?= e($s['kelas']) ?></td>
                            <td><?= e($s['keterangan'] ?? '') ?></td>

                            <td>
                                <span class="status-pill <?= e($statusClass) ?>">
                                    <?= e($statusLabel) ?>
                                </span>
                            </td>

                            <td>
                                <div class="row-actions">
                                    <a href="edit-data.php?nisn=<?= urlencode((string) $s['nisn']) ?>&period_id=<?= $periodId ?>"
                                       class="btn edit">
                                        Edit
                                    </a>

                                    <form method="POST"
                                          action="hapus-data.php"
                                          onsubmit="return confirm('Yakin ingin menghapus siswa ini beserta seluruh riwayat kelulusannya? Tindakan ini tidak dapat dibatalkan.');">

                                        <input type="hidden"
                                               name="nisn"
                                               value="<?= e($s['nisn']) ?>">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= e($_SESSION['csrf_token']) ?>">

                                        <button type="submit" class="btn delete">
                                            Hapus
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="pagination-wrap">
            <div class="pagination-info">
                Maksimal 50 data per halaman
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="pagination" aria-label="Navigasi halaman">

                    <a class="<?= $page <= 1 ? 'disabled' : '' ?>"
                       href="<?= e(pageUrl(max(1, $page - 1), $search)) ?>">
                        ‹
                    </a>

                    <?php
                    $startPage = max(1, $page - 2);
                    $endPage = min($totalPages, $page + 2);

                    if ($startPage > 1) {
                        echo '<a href="' . e(pageUrl(1, $search)) . '">1</a>';

                        if ($startPage > 2) {
                            echo '<span>…</span>';
                        }
                    }

                    for ($p = $startPage; $p <= $endPage; $p++):
                    ?>
                        <?php if ($p === $page): ?>
                            <span class="current" aria-current="page">
                                <?= $p ?>
                            </span>
                        <?php else: ?>
                            <a href="<?= e(pageUrl($p, $search)) ?>">
                                <?= $p ?>
                            </a>
                        <?php endif; ?>
                    <?php endfor;

                    if ($endPage < $totalPages) {
                        if ($endPage < $totalPages - 1) {
                            echo '<span>…</span>';
                        }

                        echo '<a href="' . e(pageUrl($totalPages, $search)) . '">'
                            . $totalPages . '</a>';
                    }
                    ?>

                    <a class="<?= $page >= $totalPages ? 'disabled' : '' ?>"
                       href="<?= e(pageUrl(min($totalPages, $page + 1), $search)) ?>">
                        ›
                    </a>

                </nav>
            <?php endif; ?>
        </div>
    </div>
</main>
</div>
<script src="../assets/js/credit.js"></script>
</body>
</html>
