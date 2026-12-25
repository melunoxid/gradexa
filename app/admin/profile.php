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

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$adminId = isset($_SESSION['admin_id'])
    ? (int) $_SESSION['admin_id']
    : 0;

// Ambil identitas admin
if ($adminId > 0) {
    $stmt = $pdo->prepare(
        'SELECT id, username, nama, role FROM admin_users WHERE id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $adminId]);
} else {
    $stmt = $pdo->prepare(
        'SELECT id, username, nama, role FROM admin_users WHERE username = :username LIMIT 1'
    );
    $stmt->execute([':username' => (string) $_SESSION['admin']]);
}

$admin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$admin) {
    http_response_code(403);
    exit('Data akun admin tidak ditemukan. Silakan logout dan login kembali.');
}

$adminId = (int) $admin['id'];

$notice = '';
$error = '';

// Proses formulir
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrfToken = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $error = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    } else {

        $action = (string) ($_POST['action'] ?? '');

        try {

            // =====================================
            // GANTI NAMA DAN USERNAME
            // =====================================
            if ($action === 'update_profile') {

                $nama = trim((string) ($_POST['nama'] ?? ''));
                $username = trim((string) ($_POST['username'] ?? ''));

                if ($nama === '') {
                    throw new RuntimeException('Nama tidak boleh kosong.');
                }

                if ($username === '') {
                    throw new RuntimeException('Username tidak boleh kosong.');
                }

                if (mb_strlen($nama) > 100) {
                    throw new RuntimeException('Nama maksimal 100 karakter.');
                }

                if (mb_strlen($username) > 50) {
                    throw new RuntimeException('Username maksimal 50 karakter.');
                }

                // Periksa apakah username sudah digunakan akun lain.
                $checkUsername = $pdo->prepare(
                    'SELECT id FROM admin_users
                     WHERE username = :username AND id != :id
                     LIMIT 1'
                );

                $checkUsername->execute([
                    ':username' => $username,
                    ':id' => $adminId
                ]);

                if ($checkUsername->fetchColumn()) {
                    throw new RuntimeException(
                        'Username tersebut sudah digunakan oleh admin lain.'
                    );
                }

                $update = $pdo->prepare(
                    'UPDATE admin_users
                     SET nama = :nama, username = :username
                     WHERE id = :id'
                );

                $update->execute([
                    ':nama' => $nama,
                    ':username' => $username,
                    ':id' => $adminId
                ]);

                // Perbarui session agar sidebar dan halaman lain
                // dapat menggunakan identitas terbaru.
                $_SESSION['admin'] = $username;
                $_SESSION['admin_name'] = $nama;

                $notice = 'Informasi akun berhasil diperbarui.';

            }

            // =====================================
            // GANTI PASSWORD
            // =====================================
            elseif ($action === 'change_password') {

                $oldPassword = (string) ($_POST['old_password'] ?? '');
                $newPassword = (string) ($_POST['new_password'] ?? '');
                $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

                if (
                    $oldPassword === '' ||
                    $newPassword === '' ||
                    $confirmPassword === ''
                ) {
                    throw new RuntimeException(
                        'Semua kolom password wajib diisi.'
                    );
                }

                if (strlen($newPassword) < 8) {
                    throw new RuntimeException(
                        'Password baru minimal 8 karakter.'
                    );
                }

                if ($newPassword !== $confirmPassword) {
                    throw new RuntimeException(
                        'Konfirmasi password baru tidak cocok.'
                    );
                }

                if ($oldPassword === $newPassword) {
                    throw new RuntimeException(
                        'Password baru harus berbeda dari password lama.'
                    );
                }

                // Ambil password lama dari database.
                // Diasumsikan kolom password bernama "password".
                $passwordStmt = $pdo->prepare(
                    'SELECT password FROM admin_users
                     WHERE id = :id LIMIT 1'
                );

                $passwordStmt->execute([
                    ':id' => $adminId
                ]);

                $storedPassword = $passwordStmt->fetchColumn();

                if (
                    $storedPassword === false ||
                    !password_verify($oldPassword, (string) $storedPassword)
                ) {
                    throw new RuntimeException(
                        'Password lama yang Anda masukkan salah.'
                    );
                }

                // Hash password baru.
                $newPasswordHash = password_hash(
                    $newPassword,
                    PASSWORD_DEFAULT
                );

                if ($newPasswordHash === false) {
                    throw new RuntimeException(
                        'Password baru gagal diproses.'
                    );
                }

                // Simpan password baru.
                $updatePassword = $pdo->prepare(
                    'UPDATE admin_users
                     SET password = :password
                     WHERE id = :id'
                );

                $updatePassword->execute([
                    ':password' => $newPasswordHash,
                    ':id' => $adminId
                ]);

                $notice = 'Password berhasil diperbarui. Silakan gunakan password baru saat login berikutnya.';

            } else {
                throw new RuntimeException('Aksi tidak dikenal.');
            }

        } catch (PDOException $exception) {

            $error = 'Terjadi kesalahan database. Silakan coba kembali.';

        } catch (Throwable $exception) {

            $error = $exception->getMessage();

        }
    }

    // Ambil ulang data admin setelah proses.
    $stmt = $pdo->prepare(
        'SELECT id, username, nama, role
         FROM admin_users
         WHERE id = :id LIMIT 1'
    );

    $stmt->execute([':id' => $adminId]);

    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$admin) {
        http_response_code(403);
        exit('Data akun tidak ditemukan.');
    }
}

// Nama sekolah
$stmtSchool = $pdo->prepare(
    "SELECT setting_value FROM settings
     WHERE setting_key = 'school_name' LIMIT 1"
);

$stmtSchool->execute();

$namaSekolah = $stmtSchool->fetchColumn() ?: 'Sekolah';

$namaAdmin = $admin['nama'] ?: $admin['username'];

$roleLabel = $admin['role'] === 'guru'
    ? 'Guru'
    : 'Administrator';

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

<title>Profile Admin - <?= e($namaSekolah) ?></title>
<link rel="icon" type="image/x-icon" href="../assets/photo/favicon.ico">
<link rel="stylesheet" href="css/dashboard.css">
<link rel="stylesheet" href="css/sidebar.css">

<style>

.profile-header {
    display: flex;
    align-items: center;
    gap: 20px;
    background: #fff;
    padding: 22px;
    border: 1px solid #e1e7ef;
    border-radius: 9px;
    margin-bottom: 22px;
    max-width: 850px;
}

.profile-img {
    width: 85px;
    height: 85px;
    border-radius: 50%;
    object-fit: cover;
}

.profile-name {
    font-size: 20px;
    font-weight: 700;
    color: #26334e;
    margin-bottom: 5px;
}

.profile-username {
    color: #68758c;
    font-size: 13px;
    margin-bottom: 8px;
}

.profile-role {
    display: inline-block;
    padding: 5px 12px;
    border-radius: 20px;
    background: #edf4ff;
    color: #2866c9;
    font-size: 12px;
    font-weight: 700;
}

.profile-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
    max-width: 850px;
}

.profile-card {
    background: #fff;
    border: 1px solid #e1e7ef;
    border-radius: 9px;
    padding: 23px;
    box-shadow: 0 2px 8px rgba(25, 45, 75, .04);
}

.profile-card h3 {
    margin: 0 0 6px;
    color: #26334e;
    font-size: 16px;
}

.card-description {
    color: #7a8799;
    font-size: 12px;
    line-height: 1.6;
    margin-bottom: 20px;
}

.form-group {
    margin-bottom: 15px;
}

.form-group label {
    display: block;
    color: #34445d;
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 7px;
}

.form-group input {
    box-sizing: border-box;
    width: 100%;
    min-height: 41px;
    padding: 10px 12px;
    border: 1px solid #cfd8e3;
    border-radius: 5px;
    font-size: 13px;
    color: #26334e;
    outline: none;
}

.form-group input:focus {
    border-color: #4778b8;
    box-shadow: 0 0 0 2px rgba(71,120,184,.12);
}

.form-group small {
    display: block;
    margin-top: 6px;
    color: #8793a3;
    font-size: 11px;
}

.profile-btn {
    width: 100%;
    padding: 11px 15px;
    border: 0;
    border-radius: 5px;
    background: #2c609b;
    color: white;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
}

.profile-btn:hover {
    background: #234f80;
}

.notice,
.error {
    max-width: 850px;
    padding: 12px 15px;
    margin-bottom: 17px;
    border-radius: 5px;
    font-size: 13px;
}

.notice {
    background: #edf7f0;
    border: 1px solid #cce8d5;
    color: #276749;
}

.error {
    background: #fff1f1;
    border: 1px solid #f0c9cd;
    color: #a8323e;
}

.security-note {
    padding: 10px 12px;
    background: #f4f7fb;
    border-radius: 5px;
    color: #64748b;
    font-size: 11px;
    line-height: 1.6;
    margin-bottom: 16px;
}

@media (max-width: 750px) {
    .profile-grid {
        grid-template-columns: 1fr;
    }

    .profile-header {
        padding: 16px;
    }

    .profile-img {
        width: 65px;
        height: 65px;
    }
}

</style>

</head>

<body>

<div class="container">

    <!-- SIDEBAR -->

    <aside class="sidebar">

        <div class="logo">

            <img
                src="../assets/photo/logo.png"
                class="logo-gradexa"
                alt="Logo Gradexa"
            >

            <img
                src="../assets/photo/sekolah.png"
                class="logo-smp"
                alt="Logo sekolah"
            >

            <div class="logo-text">
                <b><?= e($namaSekolah) ?></b>
            </div>

        </div>

        <nav class="menu">

            <a href="dashboard.php">Dashboard</a>
            <a href="siswa.php">Data Siswa</a>
            <a href="settings.php">Settings</a>

            <hr>

            <a href="profile.php" class="active">Profile</a>
            <a href="logout.php" class="logout">Logout</a>

        </nav>

    </aside>

    <!-- CONTENT -->

    <main class="content">

        <h2>Profile Admin</h2>

        <p style="color:#718096;font-size:13px;margin-bottom:20px;">
            Kelola informasi akun dan keamanan password Anda.
        </p>

        <?php if ($notice !== ''): ?>

            <div class="notice">
                <?= e($notice) ?>
            </div>

        <?php endif; ?>

        <?php if ($error !== ''): ?>

            <div class="error">
                <?= e($error) ?>
            </div>

        <?php endif; ?>

        <!-- PROFILE HEADER -->

        <div class="profile-header">

            <img
                src="../assets/photo/logo.png"
                class="profile-img"
                alt="Foto profil"
            >

            <div>

                <div class="profile-name">
                    <?= e($namaAdmin) ?>
                </div>

                <div class="profile-username">
                    @<?= e($admin['username']) ?>
                </div>

                <span class="profile-role">
                    <?= e($roleLabel) ?>
                </span>

            </div>

        </div>

        <div class="profile-grid">

            <!-- CARD INFORMASI AKUN -->

            <section class="profile-card">

                <h3>Informasi Akun</h3>

                <p class="card-description">
                    Ubah nama dan username yang digunakan
                    pada akun administrator Gradexa.
                </p>

                <form method="post">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_token']) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="update_profile"
                    >

                    <div class="form-group">

                        <label for="nama">
                            Nama Lengkap
                        </label>

                        <input
                            type="text"
                            id="nama"
                            name="nama"
                            value="<?= e($admin['nama']) ?>"
                            maxlength="100"
                            required
                        >

                    </div>

                    <div class="form-group">

                        <label for="username">
                            Username
                        </label>

                        <input
                            type="text"
                            id="username"
                            name="username"
                            value="<?= e($admin['username']) ?>"
                            maxlength="50"
                            required
                        >

                        <small>
                            Username digunakan untuk login ke Gradexa.
                        </small>

                    </div>

                    <button type="submit" class="profile-btn">
                        Simpan Perubahan
                    </button>

                </form>

            </section>

            <!-- CARD GANTI PASSWORD -->

            <section class="profile-card">

                <h3>Ganti Password</h3>

                <p class="card-description">
                    Perbarui password akun Anda untuk menjaga
                    keamanan akses administrator.
                </p>

                <div class="security-note">
                    Pastikan password baru tidak mudah ditebak
                    dan jangan membagikannya kepada orang lain.
                </div>

                <form method="post">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_token']) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="change_password"
                    >

                    <div class="form-group">

                        <label for="old_password">
                            Password Lama
                        </label>

                        <input
                            type="password"
                            id="old_password"
                            name="old_password"
                            autocomplete="current-password"
                            required
                        >

                    </div>

                    <div class="form-group">

                        <label for="new_password">
                            Password Baru
                        </label>

                        <input
                            type="password"
                            id="new_password"
                            name="new_password"
                            minlength="8"
                            autocomplete="new-password"
                            required
                        >

                        <small>
                            Minimal 8 karakter.
                        </small>

                    </div>

                    <div class="form-group">

                        <label for="confirm_password">
                            Konfirmasi Password Baru
                        </label>

                        <input
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            minlength="8"
                            autocomplete="new-password"
                            required
                        >

                    </div>

                    <button type="submit" class="profile-btn">
                        Perbarui Password
                    </button>

                </form>

            </section>

        </div>

    </main>

</div>
<script src="../assets/js/credit.js"></script>
</body>
</html>
