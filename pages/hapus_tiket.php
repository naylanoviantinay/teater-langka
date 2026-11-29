
<?php
require_once __DIR__ . '/../includes/auth.php';

cekAkses('Data Tiket');

require_once __DIR__ . '/../config/database.php';

/*
|--------------------------------------------------------------------------
| HAK AKSES PENGELOLAAN TIKET
|--------------------------------------------------------------------------
*/

$bolehKelolaTiket = in_array(
    $_SESSION['jabatan'] ?? '',
    ['Admin', 'Supervisor'],
    true
);

if (!$bolehKelolaTiket) {
    http_response_code(403);
    exit('403 - Kamu tidak memiliki izin untuk menghapus tiket.');
}

/*
|--------------------------------------------------------------------------
| HANYA BOLEH MENGHAPUS MELALUI POST
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: tiket.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| VALIDASI ID TIKET
|--------------------------------------------------------------------------
*/

$idTiket = filter_input(INPUT_POST, 'id_tiket', FILTER_VALIDATE_INT);

if (!$idTiket || $idTiket <= 0) {
    header('Location: tiket.php?status=tiket_tidak_ditemukan');
    exit;
}

try {

    $pdo->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | KUNCI DAN PERIKSA DATA TIKET
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT id_tiket
        FROM tiket
        WHERE id_tiket = :id
        FOR UPDATE
    ");

    $stmt->execute([
        'id' => $idTiket
    ]);

    $tiket = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$tiket) {

        $pdo->rollBack();

        header('Location: tiket.php?status=tiket_tidak_ditemukan');
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | PERIKSA APAKAH TIKET SUDAH MEMILIKI BATCH
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM batch_tiket
        WHERE id_tiket = :id
    ");

    $stmt->execute([
        'id' => $idTiket
    ]);

    $jumlahBatch = (int) $stmt->fetchColumn();

    if ($jumlahBatch > 0) {

        $pdo->rollBack();

        header('Location: tiket.php?status=tiket_memiliki_batch');
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | HAPUS DATA SUBTABEL TIKET
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        DELETE FROM tiket_reguler
        WHERE id_tiket = :id
    ");

    $stmt->execute([
        'id' => $idTiket
    ]);

    $stmt = $pdo->prepare("
        DELETE FROM tiket_vip
        WHERE id_tiket = :id
    ");

    $stmt->execute([
        'id' => $idTiket
    ]);

    $stmt = $pdo->prepare("
        DELETE FROM tiket_vvip
        WHERE id_tiket = :id
    ");

    $stmt->execute([
        'id' => $idTiket
    ]);

    /*
    |--------------------------------------------------------------------------
    | HAPUS DATA UTAMA TIKET
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        DELETE FROM tiket
        WHERE id_tiket = :id
    ");

    $stmt->execute([
        'id' => $idTiket
    ]);

    if ($stmt->rowCount() === 0) {
        throw new RuntimeException('Data tiket gagal dihapus.');
    }

    $pdo->commit();

    header('Location: tiket.php?status=hapus_berhasil');
    exit;

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Gagal menghapus tiket: ' . $e->getMessage());

    // Pelanggaran foreign key
    if ($e->getCode() === '23503') {
        header('Location: tiket.php?status=tiket_digunakan');
        exit;
    }

    header('Location: tiket.php?status=hapus_gagal');
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Kesalahan penghapusan tiket: ' . $e->getMessage());

    header('Location: tiket.php?status=hapus_gagal');
    exit;
}
