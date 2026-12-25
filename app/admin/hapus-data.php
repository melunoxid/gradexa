<?php
declare(strict_types=1);

session_start();

if (!isset($_SESSION['admin_id']) && !isset($_SESSION['admin'])) {
    header('Location: login.php');
    exit;
}

require_once dirname(__DIR__) . '../connection.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: siswa.php');
    exit;
}

$nisn = trim((string)($_POST['nisn'] ?? ''));
$token = (string)($_POST['csrf_token'] ?? '');

if (!preg_match('/^[0-9]{10}$/', $nisn)) {
    header('Location: siswa.php');
    exit;
}

if (
    empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $token)
) {
    $_SESSION['delete_error'] = 'Sesi tidak valid. Silakan coba lagi.';
    header('Location: siswa.php');
    exit;
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        'SELECT id FROM students WHERE nisn = :nisn LIMIT 1 FOR UPDATE'
    );
    $stmt->execute(['nisn' => $nisn]);
    $studentId = $stmt->fetchColumn();

    if ($studentId !== false) {
        $pdo->prepare(
            'DELETE FROM graduation_results WHERE student_id = :id'
        )->execute(['id' => $studentId]);

        $pdo->prepare(
            'DELETE FROM student_enrollments WHERE student_id = :id'
        )->execute(['id' => $studentId]);

        $pdo->prepare(
            'DELETE FROM students WHERE id = :id'
        )->execute(['id' => $studentId]);
    }

    $pdo->commit();

    $_SESSION['delete_success'] = 'Data siswa berhasil dihapus.';
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Gradexa delete student error: ' . $e->getMessage());
    $_SESSION['delete_error'] = 'Data siswa gagal dihapus. Periksa log PHP.';
}

header('Location: siswa.php');
exit;