
<?php
require_once __DIR__ . '/../includes/auth.php';

cekAkses('Pembayaran');

require_once __DIR__ . '/../config/database.php';

// Hak akses pengelolaan pembayaran
$bolehKelolaPembayaran = in_array(
    $_SESSION['jabatan'] ?? '',
    ['Admin', 'Supervisor', 'Kasir'],
    true
);

$pesan = '';
$jenisPesan = '';

/*
|--------------------------------------------------------------------------
| PROSES PEMBAYARAN
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Customer Service hanya boleh melihat data pembayaran
    if (!$bolehKelolaPembayaran) {
        http_response_code(403);
        exit('403 - Kamu tidak memiliki izin untuk mengelola pembayaran.');
    }

    $aksi = $_POST['aksi'] ?? '';

    try {

        $pdo->beginTransaction();

        /*
        |--------------------------------------------------------------------------
        | TAMBAH / PROSES ULANG PEMBAYARAN
        |--------------------------------------------------------------------------
        */

        if ($aksi === 'simpan') {

            $idTransaksi = filter_input(
                INPUT_POST,
                'id_transaksi',
                FILTER_VALIDATE_INT
            );

            $metodePembayaran = $_POST['metode_pembayaran'] ?? '';
            $jumlahBayar = trim($_POST['jumlah_bayar'] ?? '');

            $metodeDiizinkan = [
                'Cash',
                'Transfer Bank',
                'QRIS',
                'E-Wallet',
                'Kartu Kredit'
            ];

            if (
                !$idTransaksi ||
                !in_array($metodePembayaran, $metodeDiizinkan, true) ||
                !is_numeric($jumlahBayar) ||
                (float) $jumlahBayar <= 0
            ) {
                throw new Exception('Data pembayaran tidak valid.');
            }

            // Ambil dan kunci transaksi
            $stmtTransaksi = $pdo->prepare("
                SELECT
                    id_transaksi,
                    total_harga,
                    status_transaksi
                FROM transaksi_penjualan
                WHERE id_transaksi = :id_transaksi
                FOR UPDATE
            ");

            $stmtTransaksi->execute([
                'id_transaksi' => $idTransaksi
            ]);

            $transaksi = $stmtTransaksi->fetch(PDO::FETCH_ASSOC);

            if (!$transaksi) {
                throw new Exception('Transaksi tidak ditemukan.');
            }

            if ($transaksi['status_transaksi'] !== 'Menunggu') {
                throw new Exception(
                    'Pembayaran hanya dapat dilakukan untuk transaksi berstatus Menunggu.'
                );
            }

            // Pastikan nominal sesuai total transaksi
            if ((float) $jumlahBayar != (float) $transaksi['total_harga']) {
                throw new Exception(
                    'Jumlah pembayaran harus sama dengan total transaksi.'
                );
            }

            // Periksa apakah transaksi sudah memiliki pembayaran
            $stmtCek = $pdo->prepare("
                SELECT
                    id_pembayaran,
                    status_pembayaran
                FROM pembayaran
                WHERE id_transaksi = :id_transaksi
                FOR UPDATE
            ");

            $stmtCek->execute([
                'id_transaksi' => $idTransaksi
            ]);

            $pembayaranLama = $stmtCek->fetch(PDO::FETCH_ASSOC);

            if (!$pembayaranLama) {

                // Tambahkan pembayaran baru
                $stmtSimpan = $pdo->prepare("
                    INSERT INTO pembayaran (
                        id_transaksi,
                        metode_pembayaran,
                        jumlah_bayar
                    )
                    VALUES (
                        :id_transaksi,
                        :metode_pembayaran,
                        :jumlah_bayar
                    )
                ");

                $stmtSimpan->execute([
                    'id_transaksi' => $idTransaksi,
                    'metode_pembayaran' => $metodePembayaran,
                    'jumlah_bayar' => $jumlahBayar
                ]);

            } elseif ($pembayaranLama['status_pembayaran'] === 'Gagal') {

                // Gunakan kembali data pembayaran yang gagal
                $stmtUlang = $pdo->prepare("
                    UPDATE pembayaran
                    SET
                        metode_pembayaran = :metode_pembayaran,
                        tanggal_pembayaran = CURRENT_TIMESTAMP,
                        jumlah_bayar = :jumlah_bayar,
                        status_pembayaran = 'Menunggu'
                    WHERE id_pembayaran = :id_pembayaran
                ");

                $stmtUlang->execute([
                    'metode_pembayaran' => $metodePembayaran,
                    'jumlah_bayar' => $jumlahBayar,
                    'id_pembayaran' => $pembayaranLama['id_pembayaran']
                ]);

            } else {

                throw new Exception(
                    'Transaksi ini sudah memiliki pembayaran yang sedang diproses atau telah diverifikasi.'
                );
            }

            $pdo->commit();

            header('Location: pembayaran.php?status=simpan_berhasil');
            exit;
        }

        /*
        |--------------------------------------------------------------------------
        | VERIFIKASI / GAGALKAN PEMBAYARAN
        |--------------------------------------------------------------------------
        */

        elseif (
            $aksi === 'verifikasi' ||
            $aksi === 'gagal'
        ) {

            $idPembayaran = filter_input(
                INPUT_POST,
                'id_pembayaran',
                FILTER_VALIDATE_INT
            );

            if (!$idPembayaran) {
                throw new Exception('ID pembayaran tidak valid.');
            }

            // Ambil dan kunci pembayaran beserta transaksinya
            $stmtPembayaran = $pdo->prepare("
                SELECT
                    p.id_pembayaran,
                    p.id_transaksi,
                    p.jumlah_bayar,
                    p.status_pembayaran,
                    tp.total_harga,
                    tp.status_transaksi
                FROM pembayaran p
                JOIN transaksi_penjualan tp
                    ON p.id_transaksi = tp.id_transaksi
                WHERE p.id_pembayaran = :id_pembayaran
                FOR UPDATE OF p, tp
            ");

            $stmtPembayaran->execute([
                'id_pembayaran' => $idPembayaran
            ]);

            $pembayaran = $stmtPembayaran->fetch(PDO::FETCH_ASSOC);

            if (!$pembayaran) {
                throw new Exception('Data pembayaran tidak ditemukan.');
            }

            if ($pembayaran['status_pembayaran'] !== 'Menunggu') {
                throw new Exception(
                    'Pembayaran ini sudah tidak berstatus Menunggu.'
                );
            }

            if ($pembayaran['status_transaksi'] !== 'Menunggu') {
                throw new Exception(
                    'Transaksi tidak dapat diproses karena statusnya bukan Menunggu.'
                );
            }

            if ($aksi === 'verifikasi') {

                // Pastikan jumlah pembayaran sesuai
                if (
                    (float) $pembayaran['jumlah_bayar'] !=
                    (float) $pembayaran['total_harga']
                ) {
                    throw new Exception(
                        'Pembayaran tidak dapat diverifikasi karena nominal tidak sesuai.'
                    );
                }

                // Ubah status pembayaran
                $stmtVerifikasi = $pdo->prepare("
                    UPDATE pembayaran
                    SET status_pembayaran = 'Terverifikasi'
                    WHERE id_pembayaran = :id_pembayaran
                ");

                $stmtVerifikasi->execute([
                    'id_pembayaran' => $idPembayaran
                ]);

                // Ubah status transaksi menjadi Dibayar
                $stmtTransaksiUpdate = $pdo->prepare("
                    UPDATE transaksi_penjualan
                    SET status_transaksi = 'Dibayar'
                    WHERE id_transaksi = :id_transaksi
                ");

                $stmtTransaksiUpdate->execute([
                    'id_transaksi' => $pembayaran['id_transaksi']
                ]);

                // Ambil detail tiket yang dibeli dalam transaksi
                $stmtDetail = $pdo->prepare("
                    SELECT
                        id_batch,
                        jumlah_tiket
                    FROM detail_penjualan
                    WHERE id_transaksi = :id_transaksi
                    ORDER BY id_batch ASC
                ");

                $stmtDetail->execute([
                    'id_transaksi' => $pembayaran['id_transaksi']
                ]);

                $dataDetail = $stmtDetail->fetchAll(PDO::FETCH_ASSOC);

                if (count($dataDetail) === 0) {
                    throw new Exception(
                        'Tiket tidak dapat diterbitkan karena detail transaksi tidak ditemukan.'
                    );
                }

                // Pastikan belum ada tiket terbit untuk transaksi ini
                $stmtCekTiket = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM tiket_terbit
                    WHERE id_transaksi = :id_transaksi
                ");

                $stmtCekTiket->execute([
                    'id_transaksi' => $pembayaran['id_transaksi']
                ]);

                if ((int) $stmtCekTiket->fetchColumn() > 0) {
                    throw new Exception(
                        'Tiket untuk transaksi ini sudah pernah diterbitkan.'
                    );
                }

                // Kunci proses penerbitan agar nomor tidak bentrok
                $pdo->query("SELECT pg_advisory_xact_lock(20261128, 1)");

                // Ambil nomor urut terbesar dari format baru yang sudah ada
                $stmtNomor = $pdo->query("
                    SELECT COALESCE(
                        MAX(CAST(SUBSTRING(no_tiket FROM 3) AS BIGINT)),
                        0
                    )
                    FROM tiket_terbit
                    WHERE no_tiket ~ '^TL[0-9]+$'
                ");

                $nomorUrut = (int) $stmtNomor->fetchColumn();

                // Siapkan query penerbitan tiket
                $stmtTerbit = $pdo->prepare("
                    INSERT INTO tiket_terbit (
                        id_transaksi,
                        id_batch,
                        no_tiket,
                        qr_code
                    )
                    VALUES (
                        :id_transaksi,
                        :id_batch,
                        :no_tiket,
                        :qr_code
                    )
                ");

                // Terbitkan satu tiket untuk setiap jumlah tiket yang dibeli
                foreach ($dataDetail as $detail) {

                    $idBatch = $detail['id_batch'];
                    $jumlahTiket = (int) $detail['jumlah_tiket'];

                    for ($i = 1; $i <= $jumlahTiket; $i++) {

                        $nomorUrut++;

                        // Format nomor tiket: TL0001, TL0002, dan seterusnya
                        $noTiket = 'TL' . str_pad(
                            (string) $nomorUrut,
                            4,
                            '0',
                            STR_PAD_LEFT
                        );

                        // Tetap isi kolom qr_code untuk kompatibilitas database
                        $qrCode = bin2hex(random_bytes(16));

                        $stmtTerbit->execute([
                            'id_transaksi' => $pembayaran['id_transaksi'],
                            'id_batch' => $idBatch,
                            'no_tiket' => $noTiket,
                            'qr_code' => $qrCode
                        ]);
                    }
                }

                $pdo->commit();

                header('Location: pembayaran.php?status=verifikasi_berhasil');
                exit;
            }

            elseif ($aksi === 'gagal') {

                // Tandai pembayaran sebagai Gagal
                $stmtGagal = $pdo->prepare("
                    UPDATE pembayaran
                    SET status_pembayaran = 'Gagal'
                    WHERE id_pembayaran = :id_pembayaran
                ");

                $stmtGagal->execute([
                    'id_pembayaran' => $idPembayaran
                ]);

                // Status transaksi tetap Menunggu
                $pdo->commit();

                header('Location: pembayaran.php?status=gagal_berhasil');
                exit;
            }

        } else {

            throw new Exception('Aksi pembayaran tidak dikenali.');
        }

    } catch (PDOException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log($e->getMessage());

        $pesan = 'Terjadi kesalahan database saat memproses pembayaran.';
        $jenisPesan = 'error';

    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $pesan = $e->getMessage();
        $jenisPesan = 'error';
    }
}

/*
|--------------------------------------------------------------------------
| NOTIFIKASI
|--------------------------------------------------------------------------
*/

if (isset($_GET['status'])) {

    if ($_GET['status'] === 'simpan_berhasil') {
        $pesan = 'Pembayaran berhasil disimpan atau diproses ulang!';
        $jenisPesan = 'success';
    }
    elseif ($_GET['status'] === 'verifikasi_berhasil') {
        $pesan = 'Pembayaran berhasil diverifikasi. Status transaksi menjadi Dibayar.';
        $jenisPesan = 'success';
    }
    elseif ($_GET['status'] === 'gagal_berhasil') {
        $pesan = 'Pembayaran ditandai Gagal. Transaksi tetap berstatus Menunggu.';
        $jenisPesan = 'success';
    }
}

/*
|--------------------------------------------------------------------------
| TRANSAKSI YANG MEMERLUKAN PEMBAYARAN
|--------------------------------------------------------------------------
*/

$stmtTransaksi = $pdo->query("
    SELECT
        tp.id_transaksi,
        tp.total_harga,
        pb.nama_pembeli,
        p.status_pembayaran
    FROM transaksi_penjualan tp
    JOIN pembeli pb
        ON tp.id_pembeli = pb.id_pembeli
    LEFT JOIN pembayaran p
        ON tp.id_transaksi = p.id_transaksi
    WHERE tp.status_transaksi = 'Menunggu'
    AND (
        p.id_pembayaran IS NULL
        OR p.status_pembayaran = 'Gagal'
    )
    ORDER BY tp.id_transaksi ASC
");

$dataTransaksi = $stmtTransaksi->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| DAFTAR PEMBAYARAN
|--------------------------------------------------------------------------
*/

$stmtPembayaran = $pdo->query("
    SELECT
        p.id_pembayaran,
        p.id_transaksi,
        p.metode_pembayaran,
        TO_CHAR(
            p.tanggal_pembayaran,
            'DD-MM-YYYY HH24:MI:SS'
        ) AS tanggal_pembayaran,
        p.jumlah_bayar,
        p.status_pembayaran,
        tp.total_harga,
        tp.status_transaksi,
        pb.nama_pembeli
    FROM pembayaran p
    JOIN transaksi_penjualan tp
        ON p.id_transaksi = tp.id_transaksi
    JOIN pembeli pb
        ON tp.id_pembeli = pb.id_pembeli
    ORDER BY
        CASE
            WHEN p.status_pembayaran = 'Menunggu' THEN 0
            WHEN p.status_pembayaran = 'Terverifikasi' THEN 1
            WHEN p.status_pembayaran = 'Gagal' THEN 2
            ELSE 3
        END ASC,
        p.id_pembayaran DESC
");

$dataPembayaran = $stmtPembayaran->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Pembayaran - Teater Langka</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #F9F6BD;
            color: #700143;
        }

        .layout {
            display: flex;
            min-height: 100vh;
        }

        /* SIDEBAR */
        .sidebar {
            width: 250px;
            background: #700143;
            color: #FFFEEE;
            padding: 25px 18px;
            flex-shrink: 0;
        }

        .sidebar h2 {
            margin-top: 0;
            font-size: 23px;
        }

        .sidebar p {
            font-size: 13px;
            margin-bottom: 30px;
        }

        .sidebar h4 {
            margin-bottom: 14px;
            color: #CFD78C;
            font-size: 11px;
            letter-spacing: 1.5px;
        }

        .sidebar a {
            display: block;
            padding: 12px 15px;
            margin-bottom: 7px;
            color: #FFFEEE;
            text-decoration: none;
            border-radius: 8px;
            font-size: 14px;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background: #CFD78C;
            color: #700143;
        }

        /* KONTEN */
        .main-content {
            flex: 1;
            min-width: 0;
            padding: 35px;
        }

        h1 {
            margin-top: 0;
            font-size: 32px;
        }

        .deskripsi {
            margin-bottom: 25px;
            color: #806D78;
            font-size: 14px;
        }

        /* CARD */
        .card {
            background: #FFFEEE;
            padding: 25px;
            border-radius: 14px;
            margin-bottom: 25px;
            box-shadow: 0 3px 10px rgba(112, 1, 67, 0.06);
        }

        .card h2 {
            color: #700143;
            font-size: 20px;
            margin-top: 0;
            margin-bottom: 22px;
        }

        /* FORM */
        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0 20px;
        }

        .form-group {
            min-width: 0;
            margin-bottom: 17px;
        }

        label {
            display: block;
            font-weight: bold;
            margin-bottom: 7px;
            font-size: 14px;
        }

        input,
        select {
            width: 100%;
            padding: 11px 13px;
            border: 1px solid #CFD78C;
            border-radius: 8px;
            font-size: 14px;
            font-family: Arial, sans-serif;
            background: #FFFEEE;
            color: #700143;
        }

        input:focus,
        select:focus {
            outline: none;
            border-color: #700143;
        }

        input[readonly] {
            background: #F3F0D9;
        }

        .info-harga {
            background: #F9F6BD;
            padding: 16px;
            border-radius: 9px;
            margin-bottom: 20px;
            font-size: 14px;
            line-height: 1.8;
        }

        /* BUTTON */
        .btn {
            display: inline-block;
            background: #700143;
            color: #FFFEEE;
            border: none;
            padding: 12px 22px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: bold;
            font-size: 14px;
        }

        .btn:hover {
            background: #8A155C;
        }

        .btn-verifikasi {
            background: #E4F4DD;
            color: #28652D;
            border: 1px solid #B9D9AD;
            padding: 8px 11px;
            border-radius: 7px;
            cursor: pointer;
            font-weight: bold;
            font-size: 12px;
        }

        .btn-verifikasi:hover {
            background: #CDE8C2;
        }

        .btn-gagal {
            background: #FCE4E4;
            color: #A12626;
            border: 1px solid #E8BABA;
            padding: 8px 11px;
            border-radius: 7px;
            cursor: pointer;
            font-weight: bold;
            font-size: 12px;
        }

        .btn-gagal:hover {
            background: #F5CCCC;
        }

        /* NOTIFIKASI */
        .pesan {
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .success {
            background: #E4F4DD;
            color: #28652D;
        }

        .error {
            background: #FCE4E4;
            color: #A12626;
        }

        /* TABEL */
        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 950px;
        }

        th,
        td {
            padding: 13px 12px;
            border-bottom: 1px solid #E5E5D0;
            text-align: left;
            font-size: 14px;
            white-space: nowrap;
        }

        th {
            background: #700143;
            color: #FFFEEE;
        }

        tr:hover {
            background: #F9F6BD;
        }

        .kosong {
            text-align: center;
            padding: 25px;
            color: #806D78;
        }

        /* STATUS */
        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .menunggu {
            background: #FFF0C2;
            color: #795500;
        }

        .terverifikasi {
            background: #E4F4DD;
            color: #28652D;
        }

        .gagal {
            background: #FCE4E4;
            color: #A12626;
        }

        .dibatalkan {
            background: #FCE4E4;
            color: #A12626;
        }

        .aksi-form {
            display: inline-block;
            margin: 2px;
        }

        .catatan {
            color: #806D78;
            font-size: 13px;
            line-height: 1.7;
            margin-top: 0;
        }

        /* RESPONSIVE */
        @media (max-width: 768px) {
            .layout {
                flex-direction: column;
            }

            .sidebar {
                width: 100%;
            }

            .main-content {
                padding: 20px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<div class="layout">

    <aside class="sidebar">

        <h2>TEATER LANGKA</h2>
        <p>Sistem Informasi Penjualan Tiket</p>

        <h4>MENU UTAMA</h4>

        <?php foreach ($menuDiizinkan as $menu): ?>

            <?php
                if ($menu === 'Dashboard') {
                    $link = '../index.php';
                } elseif ($menu === 'Data Petugas') {
                    $link = 'petugas.php';
                } elseif ($menu === 'Data Pembeli') {
                    $link = 'pembeli.php';
                } elseif ($menu === 'Data Tiket') {
                    $link = 'tiket.php';
                } elseif ($menu === 'Batch Tiket') {
                    $link = 'batch_tiket.php';
                } elseif ($menu === 'Transaksi Penjualan') {
                    $link = 'transaksi_penjualan.php';
                } elseif ($menu === 'Pembayaran') {
                    $link = 'pembayaran.php';
                } elseif ($menu === 'Data Promo') {
                    $link = 'promo.php';
                } elseif ($menu === 'Tiket Terbit') {
                    $link = 'tiket_terbit.php';
                } elseif ($menu === 'Laporan Penjualan') {
                    $link = 'laporan.php';
                } else {
                    $link = '#';
                }
            ?>

            <a
                href="<?= htmlspecialchars($link) ?>"
                class="<?= $menu === 'Pembayaran' ? 'active' : '' ?>"
            >
                <?= htmlspecialchars($menu) ?>
            </a>

        <?php endforeach; ?>

    </aside>

    <main class="main-content">

        <h1>Pembayaran</h1>

        <p class="deskripsi">
            Kelola pembayaran transaksi penjualan tiket Teater Langka.
        </p>

        <?php if ($pesan !== ''): ?>

            <div class="pesan <?= htmlspecialchars($jenisPesan) ?>">
                <?= htmlspecialchars($pesan) ?>
            </div>

        <?php endif; ?>

        <!-- FORM PEMBAYARAN -->
        <?php if ($bolehKelolaPembayaran): ?>

        <div class="card">

            <h2>Tambah / Proses Ulang Pembayaran</h2>

            <p class="catatan">
                Pilih transaksi yang belum memiliki pembayaran atau pembayaran
                yang sebelumnya berstatus Gagal.
            </p>

            <form method="POST">

                <input type="hidden" name="aksi" value="simpan">

                <div class="form-grid">

                    <div class="form-group">

                        <label>Transaksi</label>

                        <select
                            name="id_transaksi"
                            id="id_transaksi"
                            required
                        >

                            <option value="">
                                -- Pilih Transaksi --
                            </option>

                            <?php foreach ($dataTransaksi as $transaksi): ?>

                                <option
                                    value="<?= htmlspecialchars((string) $transaksi['id_transaksi']) ?>"
                                    data-total="<?= htmlspecialchars((string) $transaksi['total_harga']) ?>"
                                >

                                    Transaksi #<?= htmlspecialchars((string) $transaksi['id_transaksi']) ?>
                                    -
                                    <?= htmlspecialchars($transaksi['nama_pembeli']) ?>
                                    -
                                    Rp<?= number_format((float) $transaksi['total_harga'], 0, ',', '.') ?>

                                    <?= $transaksi['status_pembayaran'] === 'Gagal'
                                        ? '(Pembayaran Gagal - Proses Ulang)'
                                        : '(Belum Dibayar)' ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="form-group">

                        <label>Metode Pembayaran</label>

                        <select name="metode_pembayaran" required>

                            <option value="">
                                -- Pilih Metode Pembayaran --
                            </option>

                            <option value="Cash">Cash</option>
                            <option value="Transfer Bank">Transfer Bank</option>
                            <option value="QRIS">QRIS</option>
                            <option value="E-Wallet">E-Wallet</option>
                            <option value="Kartu Kredit">Kartu Kredit</option>

                        </select>

                    </div>

                    <div class="form-group">

                        <label>Jumlah Bayar</label>

                        <input
                            type="number"
                            name="jumlah_bayar"
                            id="jumlah_bayar"
                            min="1"
                            step="1"
                            placeholder="Masukkan jumlah pembayaran"
                            required
                        >

                    </div>

                </div>

                <div class="info-harga">

                    Total transaksi:
                    <strong id="total_transaksi">Rp0</strong>

                    <br>

                    <small>
                        Jumlah pembayaran harus sama dengan total transaksi.
                    </small>

                </div>

                <button type="submit" class="btn">
                    Simpan Pembayaran
                </button>

            </form>

        </div>

        <?php endif; ?>

        <!-- DAFTAR PEMBAYARAN -->

        <div class="card">

            <h2>Daftar Pembayaran</h2>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>ID Pembayaran</th>
                            <th>ID Transaksi</th>
                            <th>Tanggal Pembayaran</th>
                            <th>Pembeli</th>
                            <th>Metode</th>
                            <th>Jumlah Bayar</th>
                            <th>Total Transaksi</th>
                            <th>Status Pembayaran</th>
                            <th>Status Transaksi</th>
                            <th>Aksi</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (count($dataPembayaran) > 0): ?>

                            <?php foreach ($dataPembayaran as $pembayaran): ?>

                                <?php
                                    $statusPembayaran = strtolower(
                                        $pembayaran['status_pembayaran']
                                    );

                                    $statusTransaksi = strtolower(
                                        $pembayaran['status_transaksi']
                                    );
                                ?>

                                <tr>

                                    <td>
                                        <?= htmlspecialchars((string) $pembayaran['id_pembayaran']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars((string) $pembayaran['id_transaksi']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($pembayaran['tanggal_pembayaran']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($pembayaran['nama_pembeli']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($pembayaran['metode_pembayaran']) ?>
                                    </td>

                                    <td>
                                        Rp<?= number_format((float) $pembayaran['jumlah_bayar'], 0, ',', '.') ?>
                                    </td>

                                    <td>
                                        Rp<?= number_format((float) $pembayaran['total_harga'], 0, ',', '.') ?>
                                    </td>

                                    <td>

                                        <span class="status <?= htmlspecialchars($statusPembayaran) ?>">
                                            <?= htmlspecialchars($pembayaran['status_pembayaran']) ?>
                                        </span>

                                    </td>

                                    <td>

                                        <span class="status <?= htmlspecialchars($statusTransaksi) ?>">
                                            <?= htmlspecialchars($pembayaran['status_transaksi']) ?>
                                        </span>

                                    </td>

                                    <td>

                                        <?php if (
                                            $bolehKelolaPembayaran &&
                                            $pembayaran['status_pembayaran'] === 'Menunggu' &&
                                            $pembayaran['status_transaksi'] === 'Menunggu'
                                        ): ?>

                                            <form
                                                method="POST"
                                                class="aksi-form"
                                                onsubmit="return confirm('Yakin ingin memverifikasi pembayaran ini?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="aksi"
                                                    value="verifikasi"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="id_pembayaran"
                                                    value="<?= htmlspecialchars((string) $pembayaran['id_pembayaran']) ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="btn-verifikasi"
                                                >
                                                    Verifikasi
                                                </button>

                                            </form>

                                            <form
                                                method="POST"
                                                class="aksi-form"
                                                onsubmit="return confirm('Yakin ingin menandai pembayaran ini sebagai Gagal?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="aksi"
                                                    value="gagal"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="id_pembayaran"
                                                    value="<?= htmlspecialchars((string) $pembayaran['id_pembayaran']) ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="btn-gagal"
                                                >
                                                    Gagal
                                                </button>

                                            </form>

                                        <?php else: ?>

                                            -

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="10" class="kosong">
                                    Belum ada data pembayaran.
                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </main>

</div>

<script>

    const pilihanTransaksi = document.getElementById('id_transaksi');
    const jumlahBayar = document.getElementById('jumlah_bayar');
    const totalTransaksi = document.getElementById('total_transaksi');

    // JavaScript hanya dijalankan jika form pembayaran tersedia
    if (pilihanTransaksi && jumlahBayar && totalTransaksi) {

        function formatRupiah(nilai) {
            return 'Rp' + Number(nilai).toLocaleString('id-ID');
        }

        function tampilkanTotal() {

            const option = pilihanTransaksi.options[
                pilihanTransaksi.selectedIndex
            ];

            if (!option || !option.value) {

                totalTransaksi.textContent = 'Rp0';
                jumlahBayar.value = '';

                return;
            }

            const total = Number(option.dataset.total);

            totalTransaksi.textContent = formatRupiah(total);
            jumlahBayar.value = total;
        }

        pilihanTransaksi.addEventListener('change', tampilkanTotal);

        tampilkanTotal();
    }

</script>

</body>
</html>
