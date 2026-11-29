
<?php
require_once __DIR__ . '/../includes/auth.php';

cekAkses('Batch Tiket');

require_once __DIR__ . '/../config/database.php';

/*
|--------------------------------------------------------------------------
| HAK AKSES HAPUS BATCH
|--------------------------------------------------------------------------
*/

$bolehHapusBatch = in_array(
    $_SESSION['jabatan'] ?? '',
    ['Admin', 'Supervisor'],
    true
);

if (!$bolehHapusBatch) {
    http_response_code(403);
    exit('403 - Hanya Admin dan Supervisor yang dapat menghapus batch tiket.');
}

/*
|--------------------------------------------------------------------------
| HANYA MENERIMA POST
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: batch_tiket.php?status=hapus_gagal');
    exit;
}

/*
|--------------------------------------------------------------------------
| VALIDASI ID BATCH
|--------------------------------------------------------------------------
*/

$idBatch = filter_input(
    INPUT_POST,
    'id_batch',
    FILTER_VALIDATE_INT
);

if (!$idBatch || $idBatch <= 0) {
    header('Location: batch_tiket.php?status=hapus_gagal');
    exit;
}

try {

    $pdo->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | MENGAMBIL TIKET INDUK BATCH
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT id_tiket
        FROM batch_tiket
        WHERE id_batch = :id
    ");

    $stmt->execute([
        'id' => $idBatch
    ]);

    $dataBatch = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$dataBatch) {

        $pdo->rollBack();

        header('Location: batch_tiket.php?status=batch_tidak_ditemukan');
        exit;
    }

    $idTiket = (int) $dataBatch['id_tiket'];

    /*
    |--------------------------------------------------------------------------
    | KUNCI TIKET INDUK
    |--------------------------------------------------------------------------
    | Disamakan dengan mekanisme tambah, edit, dan hapus tiket.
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

    if (!$stmt->fetch(PDO::FETCH_ASSOC)) {

        throw new RuntimeException(
            'Tiket induk batch tidak ditemukan.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | KUNCI DATA BATCH
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT id_batch, id_tiket
        FROM batch_tiket
        WHERE id_batch = :id
        FOR UPDATE
    ");

    $stmt->execute([
        'id' => $idBatch
    ]);

    $batch = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$batch) {

        $pdo->rollBack();

        header('Location: batch_tiket.php?status=batch_tidak_ditemukan');
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | MEMASTIKAN TIKET INDUK TIDAK BERUBAH
    |--------------------------------------------------------------------------
    */

    if ((int) $batch['id_tiket'] !== $idTiket) {

        throw new RuntimeException(
            'Data batch berubah. Silakan coba kembali.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | MEMERIKSA RIWAYAT TRANSAKSI
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM detail_penjualan
        WHERE id_batch = :id
    ");

    $stmt->execute([
        'id' => $idBatch
    ]);

    $jumlahTransaksi = (int) $stmt->fetchColumn();

    if ($jumlahTransaksi > 0) {

        $pdo->rollBack();

        header('Location: batch_tiket.php?status=batch_digunakan');
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | HAPUS BATCH
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        DELETE FROM batch_tiket
        WHERE id_batch = :id
    ");

    $stmt->execute([
        'id' => $idBatch
    ]);

    $pdo->commit();

    header('Location: batch_tiket.php?status=hapus_berhasil');
    exit;

} catch (RuntimeException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Gagal menghapus batch tiket: ' . $e->getMessage());

    header('Location: batch_tiket.php?status=hapus_gagal');
    exit;

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Gagal menghapus batch tiket: ' . $e->getMessage());

    // SQLSTATE 23503 = masih direferensikan tabel lain
    $sqlState = $e->errorInfo[0] ?? $e->getCode();

    if ($sqlState === '23503') {
        header('Location: batch_tiket.php?status=batch_digunakan');
        exit;
    }

    header('Location: batch_tiket.php?status=hapus_gagal');
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Kesalahan hapus batch tiket: ' . $e->getMessage());

    header('Location: batch_tiket.php?status=hapus_gagal');
    exit;
}
