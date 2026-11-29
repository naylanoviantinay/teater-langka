
<?php
require_once __DIR__ . '/../includes/auth.php';

cekAkses('Transaksi Penjualan');

require_once __DIR__ . '/../config/database.php';

/* =====================================================
   VALIDASI HAK AKSES PEMBATALAN TRANSAKSI
===================================================== */

// Hanya Admin, Supervisor, dan Kasir yang boleh membatalkan
$bolehBatalkanTransaksi = in_array(
    $_SESSION['jabatan'] ?? '',
    ['Admin', 'Supervisor', 'Kasir'],
    true
);

if (!$bolehBatalkanTransaksi) {
    http_response_code(403);
    exit('403 - Kamu tidak memiliki izin untuk membatalkan transaksi.');
}

/* =====================================================
   VALIDASI METODE REQUEST
===================================================== */

// Pastikan permintaan menggunakan POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: transaksi_penjualan.php');
    exit;
}

/* =====================================================
   AMBIL ID TRANSAKSI
===================================================== */

$idTransaksi = filter_input(
    INPUT_POST,
    'id_transaksi',
    FILTER_VALIDATE_INT
);

if (!$idTransaksi || $idTransaksi <= 0) {
    header('Location: transaksi_penjualan.php?status=data_tidak_valid');
    exit;
}

/* =====================================================
   PROSES PEMBATALAN TRANSAKSI
===================================================== */

try {

    $pdo->beginTransaction();

    // Kunci transaksi agar tidak dibatalkan bersamaan
    $stmt = $pdo->prepare("
        SELECT
            id_transaksi,
            status_transaksi
        FROM transaksi_penjualan
        WHERE id_transaksi = :id_transaksi
        FOR UPDATE
    ");

    $stmt->execute([
        'id_transaksi' => $idTransaksi
    ]);

    $transaksi = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$transaksi) {
        throw new Exception('Transaksi tidak ditemukan.');
    }

    // Hanya transaksi Menunggu yang dapat dibatalkan
    if ($transaksi['status_transaksi'] !== 'Menunggu') {
        throw new Exception(
            'Hanya transaksi dengan status Menunggu yang dapat dibatalkan.'
        );
    }

    // Ubah status transaksi
    $stmtUpdate = $pdo->prepare("
        UPDATE transaksi_penjualan
        SET status_transaksi = 'Dibatalkan'
        WHERE id_transaksi = :id_transaksi
    ");

    $stmtUpdate->execute([
        'id_transaksi' => $idTransaksi
    ]);

    $pdo->commit();

    header('Location: transaksi_penjualan.php?status=batalkan_berhasil');
    exit;

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    header('Location: transaksi_penjualan.php?status=gagal');
    exit;

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    header(
        'Location: transaksi_penjualan.php?status=gagal_batal'
    );
    exit;
}
