
<?php
require_once __DIR__ . '/../includes/auth.php';

cekAkses('Data Pembeli');

require_once __DIR__ . '/../config/database.php';

/*
|--------------------------------------------------------------------------
| PENGHAPUSAN HANYA MELALUI POST
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: pembeli.php');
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
    empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $csrfToken)
) {
    header('Location: pembeli.php?status=hapus_gagal');
    exit;
}

/*
|--------------------------------------------------------------------------
| VALIDASI ID PEMBELI
|--------------------------------------------------------------------------
*/

$id = filter_input(INPUT_POST, 'id_pembeli', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header('Location: pembeli.php?status=hapus_gagal');
    exit;
}

/*
|--------------------------------------------------------------------------
| PROSES PENGHAPUSAN
|--------------------------------------------------------------------------
*/

try {

    $pdo->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | KUNCI DATA PEMBELI
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT id_pembeli
        FROM pembeli
        WHERE id_pembeli = :id
        FOR UPDATE
    ");

    $stmt->execute([
        'id' => $id
    ]);

    $pembeli = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$pembeli) {
        $pdo->rollBack();

        header('Location: pembeli.php?status=hapus_gagal');
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | HAPUS DATA PEMBELI
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        DELETE FROM pembeli
        WHERE id_pembeli = :id
    ");

    $stmt->execute([
        'id' => $id
    ]);

    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException(
            'Penghapusan data pembeli gagal.'
        );
    }

    $pdo->commit();

    /*
    |--------------------------------------------------------------------------
    | ROTASI CSRF TOKEN
    |--------------------------------------------------------------------------
    */

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    header('Location: pembeli.php?status=hapus_berhasil');
    exit;

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    /*
    |--------------------------------------------------------------------------
    | PEMBELI MASIH MEMILIKI RIWAYAT TRANSAKSI
    |--------------------------------------------------------------------------
    */

    if ($e->getCode() === '23503') {
        header('Location: pembeli.php?status=pembeli_digunakan');
        exit;
    }

    error_log('Hapus pembeli gagal: ' . $e->getMessage());

    header('Location: pembeli.php?status=hapus_gagal');
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Hapus pembeli gagal: ' . $e->getMessage());

    header('Location: pembeli.php?status=hapus_gagal');
    exit;
}
