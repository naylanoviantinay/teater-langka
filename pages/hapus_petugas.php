
<?php
require_once __DIR__ . '/../includes/auth.php';

cekAkses('Data Petugas');

require_once __DIR__ . '/../config/database.php';

/*
|--------------------------------------------------------------------------
| PENGHAPUSAN HANYA MELALUI POST
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: petugas.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| VALIDASI CSRF
|--------------------------------------------------------------------------
*/

$csrfToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($csrfToken) ||
    !isset($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $csrfToken)
) {
    http_response_code(403);
    exit('Permintaan tidak valid. Silakan muat ulang halaman.');
}

/*
|--------------------------------------------------------------------------
| VALIDASI ID PETUGAS
|--------------------------------------------------------------------------
*/

$id = filter_input(INPUT_POST, 'id_petugas', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header('Location: petugas.php?status=hapus_gagal');
    exit;
}

/*
|--------------------------------------------------------------------------
| CEGAH HAPUS AKUN SENDIRI
|--------------------------------------------------------------------------
*/

if ((int) $id === (int) $_SESSION['id_petugas']) {
    header('Location: petugas.php?status=hapus_akun_sendiri');
    exit;
}

try {
    $pdo->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | KUNCI DATA PETUGAS
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT id_petugas
        FROM petugas
        WHERE id_petugas = :id
        FOR UPDATE
    ");

    $stmt->execute([
        'id' => $id
    ]);

    $petugas = $stmt->fetch();

    if (!$petugas) {
        $pdo->rollBack();

        header('Location: petugas.php?status=hapus_gagal');
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | HAPUS PETUGAS
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        DELETE FROM petugas
        WHERE id_petugas = :id
    ");

    $stmt->execute([
        'id' => $id
    ]);

    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException('Penghapusan data petugas gagal.');
    }

    $pdo->commit();

    header('Location: petugas.php?status=hapus_berhasil');
    exit;

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // Petugas masih digunakan dalam transaksi
    if ($e->getCode() === '23503') {
        header('Location: petugas.php?status=petugas_digunakan');
        exit;
    }

    error_log('Hapus petugas: ' . $e->getMessage());

    header('Location: petugas.php?status=hapus_gagal');
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Hapus petugas: ' . $e->getMessage());

    header('Location: petugas.php?status=hapus_gagal');
    exit;
}
