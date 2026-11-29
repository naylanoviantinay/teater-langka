
<?php
require_once __DIR__ . '/../includes/auth.php';

cekAkses('Transaksi Penjualan');

require_once __DIR__ . '/../config/database.php';

$pesan = '';
$jenisPesan = '';

/* =====================================================
   HAK AKSES PENGELOLAAN TRANSAKSI
===================================================== */

$bolehKelolaTransaksi = in_array(
    $_SESSION['jabatan'] ?? '',
    ['Admin', 'Supervisor', 'Kasir'],
    true
);

/*
 * Customer Service hanya boleh melihat transaksi.
 * Semua POST pada halaman ini ditolak untuk CS.
 */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    !$bolehKelolaTransaksi
) {
    http_response_code(403);
    exit('403 - Kamu tidak memiliki izin untuk mengelola transaksi.');
}

/* =====================================================
   PROSES TAMBAH TRANSAKSI MULTI-BATCH
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $idPembeli = filter_var(
        $_POST['id_pembeli'] ?? '',
        FILTER_VALIDATE_INT
    );

    $idBatchInput = $_POST['id_batch'] ?? [];
    $jumlahInput = $_POST['jumlah_tiket'] ?? [];

    $idPromoInput = $_POST['id_promo'] ?? '';
    $idPromo = null;

    $barisBatch = [];
    $batchTerpilih = [];

    // Pastikan input berbentuk array
    if (!is_array($idBatchInput) || !is_array($jumlahInput)) {
        $idBatchInput = [];
        $jumlahInput = [];
    }

    // Samakan indeks input
    $idBatchInput = array_values($idBatchInput);
    $jumlahInput = array_values($jumlahInput);

    // Validasi promo
    if ($idPromoInput !== '') {
        $idPromo = filter_var(
            $idPromoInput,
            FILTER_VALIDATE_INT
        );
    }

    // Validasi jumlah baris
    if (count($idBatchInput) !== count($jumlahInput)) {

        $pesan = 'Data batch tidak valid.';
        $jenisPesan = 'error';

    } else {

        // Periksa setiap baris batch
        foreach ($idBatchInput as $i => $idBatchRaw) {

            $jumlahRaw = $jumlahInput[$i] ?? '';

            // Lewati baris kosong
            if ($idBatchRaw === '' && $jumlahRaw === '') {
                continue;
            }

            $idBatch = filter_var(
                $idBatchRaw,
                FILTER_VALIDATE_INT
            );

            $jumlahTiket = filter_var(
                $jumlahRaw,
                FILTER_VALIDATE_INT
            );

            if (
                !$idBatch ||
                $idBatch <= 0 ||
                !$jumlahTiket ||
                $jumlahTiket <= 0
            ) {
                $pesan = 'Periksa kembali pilihan batch dan jumlah tiket.';
                $jenisPesan = 'error';
                break;
            }

            // Cegah batch yang sama dipilih dua kali
            if (in_array($idBatch, $batchTerpilih, true)) {

                $pesan = 'Batch tiket yang sama tidak boleh dipilih lebih dari satu kali.';
                $jenisPesan = 'error';
                break;
            }

            $batchTerpilih[] = $idBatch;

            $barisBatch[] = [
                'id_batch' => $idBatch,
                'jumlah_tiket' => $jumlahTiket
            ];
        }
    }

    // Validasi data utama
    if (
        $pesan === '' &&
        (
            !$idPembeli ||
            $idPembeli <= 0 ||
            count($barisBatch) === 0 ||
            ($idPromoInput !== '' && (!$idPromo || $idPromo <= 0))
        )
    ) {

        $pesan = 'Data transaksi tidak valid. Pilih pembeli dan minimal satu batch tiket.';
        $jenisPesan = 'error';
    }

    if ($pesan === '') {

        try {

            $pdo->beginTransaction();

            /* -----------------------------------------
               VALIDASI PEMBELI
            ----------------------------------------- */

            $stmtPembeli = $pdo->prepare("
                SELECT id_pembeli
                FROM pembeli
                WHERE id_pembeli = :id_pembeli
            ");

            $stmtPembeli->execute([
                'id_pembeli' => $idPembeli
            ]);

            if (!$stmtPembeli->fetch()) {
                throw new Exception('Pembeli tidak ditemukan.');
            }

            /* -----------------------------------------
               KUNCI SEMUA BATCH
            ----------------------------------------- */

            $idBatchUntukDikunci = $batchTerpilih;

            sort($idBatchUntukDikunci);

            $dataBatchTerkunci = [];

            $stmtBatch = $pdo->prepare("
                SELECT
                    id_batch,
                    nama_batch,
                    harga_jual,
                    kuota,
                    tanggal_mulai,
                    tanggal_selesai
                FROM batch_tiket
                WHERE id_batch = :id_batch
                FOR UPDATE
            ");

            foreach ($idBatchUntukDikunci as $idBatch) {

                $stmtBatch->execute([
                    'id_batch' => $idBatch
                ]);

                $batch = $stmtBatch->fetch(PDO::FETCH_ASSOC);

                if (!$batch) {
                    throw new Exception(
                        'Salah satu batch tiket tidak ditemukan.'
                    );
                }

                $dataBatchTerkunci[$idBatch] = $batch;
            }

            /* -----------------------------------------
               VALIDASI KUOTA DAN PERIODE SETIAP BATCH
            ----------------------------------------- */

            $detailTransaksi = [];
            $subtotalKeseluruhan = 0;

            $tanggalSekarang = date('Y-m-d');

            foreach ($barisBatch as $baris) {

                $idBatch = $baris['id_batch'];
                $jumlahTiket = $baris['jumlah_tiket'];

                $batch = $dataBatchTerkunci[$idBatch];

                // Hitung jumlah tiket yang sudah terjual
                $stmtTerjual = $pdo->prepare("
                    SELECT COALESCE(SUM(d.jumlah_tiket), 0)
                    FROM detail_penjualan d
                    JOIN transaksi_penjualan tp
                        ON d.id_transaksi = tp.id_transaksi
                    WHERE d.id_batch = :id_batch
                    AND tp.status_transaksi <> 'Dibatalkan'
                ");

                $stmtTerjual->execute([
                    'id_batch' => $idBatch
                ]);

                $jumlahTerjual = (int) $stmtTerjual->fetchColumn();

                $sisaKuota = (int) $batch['kuota'] - $jumlahTerjual;

                // Validasi kuota
                if ($jumlahTiket > $sisaKuota) {

                    throw new Exception(
                        'Jumlah tiket untuk batch "' .
                        $batch['nama_batch'] .
                        '" melebihi sisa kuota. Sisa kuota: ' .
                        max(0, $sisaKuota)
                    );
                }

                // Validasi periode penjualan
                if (
                    $tanggalSekarang < $batch['tanggal_mulai'] ||
                    $tanggalSekarang > $batch['tanggal_selesai']
                ) {

                    throw new Exception(
                        'Batch "' .
                        $batch['nama_batch'] .
                        '" sedang tidak berada dalam periode penjualan.'
                    );
                }

                // Hitung subtotal batch
                $hargaJual = (float) $batch['harga_jual'];

                $subtotal = round(
                    $hargaJual * $jumlahTiket,
                    2
                );

                $detailTransaksi[] = [
                    'id_batch' => $idBatch,
                    'jumlah_tiket' => $jumlahTiket,
                    'harga_jual' => $hargaJual,
                    'subtotal' => $subtotal
                ];

                $subtotalKeseluruhan += $subtotal;
            }

            $subtotalKeseluruhan = round(
                $subtotalKeseluruhan,
                2
            );

            /* -----------------------------------------
               VALIDASI DAN PERHITUNGAN PROMO
            ----------------------------------------- */

            $nilaiPotongan = 0;

            if ($idPromo !== null) {

                $stmtCekPromo = $pdo->prepare("
                    SELECT
                        id_promo,
                        nama_promo,
                        jenis_diskon,
                        nilai_diskon
                    FROM promo
                    WHERE id_promo = :id_promo
                    AND CURRENT_DATE BETWEEN tanggal_mulai AND tanggal_selesai
                    FOR UPDATE
                ");

                $stmtCekPromo->execute([
                    'id_promo' => $idPromo
                ]);

                $promo = $stmtCekPromo->fetch(PDO::FETCH_ASSOC);

                if (!$promo) {
                    throw new Exception(
                        'Promo tidak ditemukan atau sudah tidak berlaku.'
                    );
                }

                /*
                 * Promo hanya berlaku untuk satu tiket.
                 * Harga tiket yang digunakan adalah harga
                 * tiket pertama dari batch pertama.
                 */

                $hargaTiketPromo = $detailTransaksi[0]['harga_jual'];

                if ($promo['jenis_diskon'] === 'Persentase') {

                    $nilaiPotongan = $hargaTiketPromo *
                        ((float) $promo['nilai_diskon'] / 100);

                } elseif ($promo['jenis_diskon'] === 'Nominal') {

                    $nilaiPotongan = (float) $promo['nilai_diskon'];
                }

                // Maksimal diskon sebesar harga satu tiket
                $nilaiPotongan = min(
                    $hargaTiketPromo,
                    $nilaiPotongan
                );

                $nilaiPotongan = round(
                    $nilaiPotongan,
                    2
                );
            }

            /* -----------------------------------------
               HITUNG TOTAL TRANSAKSI
            ----------------------------------------- */

            $totalHarga = round(
                $subtotalKeseluruhan - $nilaiPotongan,
                2
            );

            /* -----------------------------------------
               SIMPAN TRANSAKSI UTAMA
            ----------------------------------------- */

            $stmtTransaksi = $pdo->prepare("
                INSERT INTO transaksi_penjualan (
                    id_pembeli,
                    id_petugas,
                    total_harga
                )
                VALUES (
                    :id_pembeli,
                    :id_petugas,
                    :total_harga
                )
                RETURNING id_transaksi
            ");

            $stmtTransaksi->execute([
                'id_pembeli' => $idPembeli,
                'id_petugas' => $_SESSION['id_petugas'],
                'total_harga' => $totalHarga
            ]);

            $idTransaksi = $stmtTransaksi->fetchColumn();

            /* -----------------------------------------
               SIMPAN SEMUA DETAIL BATCH
            ----------------------------------------- */

            $stmtDetail = $pdo->prepare("
                INSERT INTO detail_penjualan (
                    id_transaksi,
                    id_batch,
                    jumlah_tiket,
                    subtotal
                )
                VALUES (
                    :id_transaksi,
                    :id_batch,
                    :jumlah_tiket,
                    :subtotal
                )
            ");

            foreach ($detailTransaksi as $detail) {

                $stmtDetail->execute([
                    'id_transaksi' => $idTransaksi,
                    'id_batch' => $detail['id_batch'],
                    'jumlah_tiket' => $detail['jumlah_tiket'],
                    'subtotal' => $detail['subtotal']
                ]);
            }

            /* -----------------------------------------
               SIMPAN PENGGUNAAN PROMO
            ----------------------------------------- */

            if ($idPromo !== null) {

                $stmtPenggunaanPromo = $pdo->prepare("
                    INSERT INTO penggunaan_promo (
                        id_transaksi,
                        id_promo,
                        nilai_potongan
                    )
                    VALUES (
                        :id_transaksi,
                        :id_promo,
                        :nilai_potongan
                    )
                ");

                $stmtPenggunaanPromo->execute([
                    'id_transaksi' => $idTransaksi,
                    'id_promo' => $idPromo,
                    'nilai_potongan' => $nilaiPotongan
                ]);
            }

            // Semua proses berhasil
            $pdo->commit();

            header(
                'Location: transaksi_penjualan.php?status=tambah_berhasil'
            );

            exit;

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());

            $pesan = 'Transaksi gagal disimpan. Periksa kembali data dan aturan database.';
            $jenisPesan = 'error';

        } catch (Exception $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $pesan = $e->getMessage();
            $jenisPesan = 'error';
        }
    }
}

/* =====================================================
   NOTIFIKASI
===================================================== */

if (isset($_GET['status'])) {

    if ($_GET['status'] === 'tambah_berhasil') {

        $pesan = 'Transaksi penjualan berhasil ditambahkan!';
        $jenisPesan = 'success';

    } elseif ($_GET['status'] === 'batalkan_berhasil') {

        $pesan = 'Transaksi berhasil dibatalkan. Kuota tiket telah tersedia kembali.';
        $jenisPesan = 'success';

    } elseif ($_GET['status'] === 'gagal_batal') {

        $pesan = 'Transaksi tidak dapat dibatalkan. Pastikan status transaksi masih Menunggu.';
        $jenisPesan = 'error';

    } elseif ($_GET['status'] === 'data_tidak_valid') {

        $pesan = 'ID transaksi tidak valid.';
        $jenisPesan = 'error';

    } elseif ($_GET['status'] === 'gagal') {

        $pesan = 'Terjadi kesalahan saat membatalkan transaksi.';
        $jenisPesan = 'error';
    }
}

/* =====================================================
   DATA PEMBELI
===================================================== */

$stmtPembeli = $pdo->query("
    SELECT
        id_pembeli,
        nama_pembeli
    FROM pembeli
    ORDER BY nama_pembeli ASC
");

$dataPembeli = $stmtPembeli->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   DATA PROMO AKTIF
===================================================== */

$stmtPromo = $pdo->query("
    SELECT
        id_promo,
        nama_promo,
        jenis_diskon,
        nilai_diskon
    FROM promo
    WHERE CURRENT_DATE BETWEEN tanggal_mulai AND tanggal_selesai
    ORDER BY nama_promo ASC
");

$dataPromo = $stmtPromo->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   DATA BATCH TIKET DAN SISA KUOTA
===================================================== */

$stmtBatch = $pdo->query("
    SELECT
        b.id_batch,
        b.nama_batch,
        b.harga_jual,
        b.kuota,
        b.tanggal_mulai,
        b.tanggal_selesai,
        t.nama_tiket,
        COALESCE(d.jumlah_terjual, 0) AS jumlah_terjual,
        b.kuota - COALESCE(d.jumlah_terjual, 0) AS sisa_kuota
    FROM batch_tiket b
    JOIN tiket t
        ON b.id_tiket = t.id_tiket
    LEFT JOIN (
        SELECT
            dp.id_batch,
            SUM(dp.jumlah_tiket) AS jumlah_terjual
        FROM detail_penjualan dp
        JOIN transaksi_penjualan tp
            ON dp.id_transaksi = tp.id_transaksi
        WHERE tp.status_transaksi <> 'Dibatalkan'
        GROUP BY dp.id_batch
    ) d
        ON b.id_batch = d.id_batch
    ORDER BY b.id_batch ASC
");

$dataBatch = $stmtBatch->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   DAFTAR TRANSAKSI
===================================================== */

$stmtTransaksi = $pdo->query("
    SELECT
        tp.id_transaksi,
        TO_CHAR(
            tp.tanggal_transaksi,
            'DD-MM-YYYY HH24:MI:SS'
        ) AS tanggal_transaksi,
        tp.total_harga,
        tp.status_transaksi,
        p.nama_pembeli,
        pt.nama_petugas,
        COALESCE(SUM(d.jumlah_tiket), 0) AS jumlah_tiket,
        STRING_AGG(
            t.nama_tiket || ' - ' || b.nama_batch,
            ', '
            ORDER BY t.nama_tiket, b.nama_batch
        ) AS daftar_tiket
    FROM transaksi_penjualan tp
    JOIN pembeli p
        ON tp.id_pembeli = p.id_pembeli
    JOIN petugas pt
        ON tp.id_petugas = pt.id_petugas
    LEFT JOIN detail_penjualan d
        ON tp.id_transaksi = d.id_transaksi
    LEFT JOIN batch_tiket b
        ON d.id_batch = b.id_batch
    LEFT JOIN tiket t
        ON b.id_tiket = t.id_tiket
    GROUP BY
        tp.id_transaksi,
        tp.tanggal_transaksi,
        tp.total_harga,
        tp.status_transaksi,
        p.nama_pembeli,
        pt.nama_petugas
    ORDER BY tp.tanggal_transaksi DESC, tp.id_transaksi DESC
");

$dataTransaksi = $stmtTransaksi->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Transaksi Penjualan - Teater Langka</title>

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

        /* MAIN CONTENT */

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

        .card h3 {
            font-size: 17px;
            margin-top: 10px;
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

        /* MULTI BATCH */

        .batch-container {
            display: flex;
            flex-direction: column;
            gap: 15px;
            margin-bottom: 20px;
        }

        .batch-row {
            display: grid;
            grid-template-columns: minmax(0, 2fr) minmax(100px, 1fr) auto;
            gap: 12px;
            align-items: end;
            padding: 17px;
            border: 1px solid #CFD78C;
            border-radius: 10px;
            background: #FFFEEE;
        }

        .batch-row .form-group {
            margin-bottom: 0;
        }

        .batch-info {
            grid-column: 1 / -1;
            font-size: 12px;
            color: #806D78;
            line-height: 1.7;
        }

        .btn-tambah {
            background: #CFD78C;
            color: #700143;
            border: none;
            padding: 11px 16px;
            border-radius: 8px;
            font-weight: bold;
            cursor: pointer;
            margin-bottom: 18px;
        }

        .btn-tambah:hover {
            background: #B9C675;
        }

        .btn-hapus-batch {
            background: #FCE4E4;
            color: #A12626;
            border: 1px solid #E8BABA;
            padding: 11px 13px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: bold;
        }

        .btn-hapus-batch:hover {
            background: #F5CCCC;
        }

        /* INFORMASI HARGA */

        .info-harga {
            background: #F9F6BD;
            padding: 17px;
            border-radius: 9px;
            margin-bottom: 20px;
            line-height: 2;
            font-size: 14px;
        }

        .info-harga strong {
            color: #700143;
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

        .btn-detail {
            display: inline-block;
            background: #CFD78C;
            color: #700143;
            padding: 8px 13px;
            border-radius: 7px;
            text-decoration: none;
            font-size: 12px;
            font-weight: bold;
            margin-right: 5px;
        }

        .btn-detail:hover {
            background: #B9C675;
        }

        .btn-batal {
            background: #FCE4E4;
            color: #A12626;
            border: 1px solid #E8BABA;
            padding: 8px 13px;
            border-radius: 7px;
            cursor: pointer;
            font-weight: bold;
            font-size: 12px;
        }

        .btn-batal:hover {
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
            min-width: 850px;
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

        .dibayar {
            background: #E4F4DD;
            color: #28652D;
        }

        .dibatalkan {
            background: #FCE4E4;
            color: #A12626;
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

            .batch-row {
                grid-template-columns: 1fr;
            }

            .batch-info {
                grid-column: auto;
            }
        }

    </style>

</head>

<body>

<div class="layout">

    <!-- SIDEBAR -->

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
                class="<?= $menu === 'Transaksi Penjualan' ? 'active' : '' ?>"
            >
                <?= htmlspecialchars($menu) ?>
            </a>

        <?php endforeach; ?>

    </aside>

    <!-- MAIN CONTENT -->

    <main class="main-content">

        <h1>Transaksi Penjualan</h1>

        <p class="deskripsi">
            Kelola transaksi penjualan tiket Teater Langka.
        </p>

        <?php if ($pesan !== ''): ?>

            <div class="pesan <?= htmlspecialchars($jenisPesan) ?>">
                <?= htmlspecialchars($pesan) ?>
            </div>

        <?php endif; ?>

        <!-- FORM TRANSAKSI -->
        <!-- Hanya Admin, Supervisor, dan Kasir -->

        <?php if ($bolehKelolaTransaksi): ?>

        <div class="card">

            <h2>Tambah Transaksi Penjualan</h2>

            <form method="POST" id="formTransaksi">

                <div class="form-grid">

                    <!-- PEMBELI -->

                    <div class="form-group">

                        <label>Pembeli</label>

                        <select name="id_pembeli" required>

                            <option value="">
                                -- Pilih Pembeli --
                            </option>

                            <?php foreach ($dataPembeli as $pembeli): ?>

                                <option
                                    value="<?= $pembeli['id_pembeli'] ?>"
                                    <?= (string) ($_POST['id_pembeli'] ?? '') === (string) $pembeli['id_pembeli'] ? 'selected' : '' ?>
                                >
                                    <?= htmlspecialchars($pembeli['nama_pembeli']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <!-- PROMO -->

                    <div class="form-group">

                        <label>Promo (Opsional)</label>

                        <select name="id_promo" id="id_promo">

                            <option value="">
                                -- Tanpa Promo --
                            </option>

                            <?php foreach ($dataPromo as $promo): ?>

                                <option
                                    value="<?= (int) $promo['id_promo'] ?>"
                                    data-jenis="<?= htmlspecialchars($promo['jenis_diskon']) ?>"
                                    data-nilai="<?= htmlspecialchars($promo['nilai_diskon']) ?>"
                                    <?= (string) ($_POST['id_promo'] ?? '') === (string) $promo['id_promo'] ? 'selected' : '' ?>
                                >

                                    <?= htmlspecialchars($promo['nama_promo']) ?>
                                    -

                                    <?php if ($promo['jenis_diskon'] === 'Persentase'): ?>

                                        <?= number_format((float) $promo['nilai_diskon'], 0) ?>%

                                    <?php else: ?>

                                        Rp<?= number_format((float) $promo['nilai_diskon'], 0, ',', '.') ?>

                                    <?php endif; ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                </div>

                <h3>Daftar Batch Tiket</h3>

                <p class="deskripsi">
                    Tambahkan satu atau beberapa batch tiket dalam transaksi yang sama.
                </p>

                <div class="batch-container" id="batchContainer">

                    <?php

                        $batchForm = $_POST['id_batch'] ?? [''];
                        $jumlahForm = $_POST['jumlah_tiket'] ?? ['1'];

                        if (!is_array($batchForm)) {
                            $batchForm = [''];
                        }

                        if (!is_array($jumlahForm)) {
                            $jumlahForm = ['1'];
                        }

                        $batchForm = array_values($batchForm);
                        $jumlahForm = array_values($jumlahForm);

                        if (count($batchForm) === 0) {
                            $batchForm = [''];
                            $jumlahForm = ['1'];
                        }

                        foreach ($batchForm as $i => $idBatchForm):

                            $jumlahBatchForm = $jumlahForm[$i] ?? '1';

                    ?>

                        <div class="batch-row">

                            <div class="form-group">

                                <label>Batch Tiket</label>

                                <select
                                    name="id_batch[]"
                                    class="pilihan-batch"
                                    required
                                >

                                    <option value="">
                                        -- Pilih Batch Tiket --
                                    </option>

                                    <?php foreach ($dataBatch as $batch): ?>

                                        <option
                                            value="<?= $batch['id_batch'] ?>"
                                            data-harga="<?= htmlspecialchars($batch['harga_jual']) ?>"
                                            data-sisa="<?= htmlspecialchars($batch['sisa_kuota']) ?>"
                                            data-mulai="<?= htmlspecialchars($batch['tanggal_mulai']) ?>"
                                            data-selesai="<?= htmlspecialchars($batch['tanggal_selesai']) ?>"
                                            <?= (int) $batch['sisa_kuota'] <= 0 ? 'disabled' : '' ?>
                                            <?= (string) $idBatchForm === (string) $batch['id_batch'] ? 'selected' : '' ?>
                                        >

                                            <?= htmlspecialchars($batch['nama_tiket']) ?>
                                            -
                                            <?= htmlspecialchars($batch['nama_batch']) ?>

                                            (Sisa: <?= (int) $batch['sisa_kuota'] ?>)

                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <div class="form-group">

                                <label>Jumlah Tiket</label>

                                <input
                                    type="number"
                                    name="jumlah_tiket[]"
                                    class="jumlah-batch"
                                    min="1"
                                    value="<?= htmlspecialchars((string) $jumlahBatchForm) ?>"
                                    required
                                >

                            </div>

                            <button
                                type="button"
                                class="btn-hapus-batch"
                                onclick="hapusBatch(this)"
                            >
                                Hapus
                            </button>

                            <div class="batch-info">
                                Pilih batch untuk melihat harga, sisa kuota, dan periode penjualan.
                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

                <!-- TOMBOL TAMBAH BATCH -->

                <button
                    type="button"
                    class="btn-tambah"
                    onclick="tambahBatch()"
                >
                    + Tambah Batch
                </button>

                <!-- TEMPLATE BARIS BARU -->

                <template id="templateBatch">

                    <div class="batch-row">

                        <div class="form-group">

                            <label>Batch Tiket</label>

                            <select
                                name="id_batch[]"
                                class="pilihan-batch"
                                required
                            >

                                <option value="">
                                    -- Pilih Batch Tiket --
                                </option>

                                <?php foreach ($dataBatch as $batch): ?>

                                    <option
                                        value="<?= $batch['id_batch'] ?>"
                                        data-harga="<?= htmlspecialchars($batch['harga_jual']) ?>"
                                        data-sisa="<?= htmlspecialchars($batch['sisa_kuota']) ?>"
                                        data-mulai="<?= htmlspecialchars($batch['tanggal_mulai']) ?>"
                                        data-selesai="<?= htmlspecialchars($batch['tanggal_selesai']) ?>"
                                        <?= (int) $batch['sisa_kuota'] <= 0 ? 'disabled' : '' ?>
                                    >

                                        <?= htmlspecialchars($batch['nama_tiket']) ?>
                                        -
                                        <?= htmlspecialchars($batch['nama_batch']) ?>

                                        (Sisa: <?= (int) $batch['sisa_kuota'] ?>)

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="form-group">

                            <label>Jumlah Tiket</label>

                            <input
                                type="number"
                                name="jumlah_tiket[]"
                                class="jumlah-batch"
                                min="1"
                                value="1"
                                required
                            >

                        </div>

                        <button
                            type="button"
                            class="btn-hapus-batch"
                            onclick="hapusBatch(this)"
                        >
                            Hapus
                        </button>

                        <div class="batch-info">
                            Pilih batch untuk melihat harga, sisa kuota, dan periode penjualan.
                        </div>

                    </div>

                </template>

                <!-- RINGKASAN TRANSAKSI -->

                <div class="info-harga">

                    <div>
                        Total jumlah tiket:
                        <strong id="jumlahKeseluruhan">0 tiket</strong>
                    </div>

                    <div>
                        Subtotal seluruh batch:
                        <strong id="subtotalKeseluruhan">Rp0</strong>
                    </div>

                    <div>
                        Potongan promo:
                        <strong id="potongan">Rp0</strong>
                    </div>

                    <div>
                        Total setelah diskon:
                        <strong id="total">Rp0</strong>
                    </div>

                    <small>
                        Promo hanya berlaku untuk satu tiket pertama pada batch pertama yang dipilih.
                    </small>

                </div>

                <button type="submit" class="btn">
                    Simpan Transaksi
                </button>

            </form>

        </div>

        <?php endif; ?>

        <!-- DAFTAR TRANSAKSI -->

        <div class="card">

            <h2>Daftar Transaksi Penjualan</h2>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>ID</th>
                            <th>Tanggal</th>
                            <th>Pembeli</th>
                            <th>Petugas</th>
                            <th>Detail Tiket</th>
                            <th>Jumlah</th>
                            <th>Total Harga</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (count($dataTransaksi) > 0): ?>

                            <?php foreach ($dataTransaksi as $transaksi): ?>

                                <?php

                                    $statusClass = strtolower(
                                        $transaksi['status_transaksi']
                                    );

                                ?>

                                <tr>

                                    <td>
                                        <?= htmlspecialchars((string) $transaksi['id_transaksi']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($transaksi['tanggal_transaksi']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($transaksi['nama_pembeli']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($transaksi['nama_petugas']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($transaksi['daftar_tiket'] ?? '-') ?>
                                    </td>

                                    <td>
                                        <?= (int) $transaksi['jumlah_tiket'] ?>
                                    </td>

                                    <td>
                                        Rp <?= number_format((float) $transaksi['total_harga'], 0, ',', '.') ?>
                                    </td>

                                    <td>

                                        <span class="status <?= htmlspecialchars($statusClass) ?>">
                                            <?= htmlspecialchars($transaksi['status_transaksi']) ?>
                                        </span>

                                    </td>

                                    <td>

                                        <a
                                            href="detail_transaksi.php?id=<?= urlencode((string) $transaksi['id_transaksi']) ?>"
                                            class="btn-detail"
                                        >
                                            Detail
                                        </a>

                                        <?php if (
                                            $bolehKelolaTransaksi &&
                                            $transaksi['status_transaksi'] === 'Menunggu'
                                        ): ?>

                                            <form
                                                method="POST"
                                                action="batalkan_transaksi.php"
                                                onsubmit="return confirm('Yakin ingin membatalkan transaksi ini?');"
                                                style="display: inline;"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="id_transaksi"
                                                    value="<?= htmlspecialchars((string) $transaksi['id_transaksi']) ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="btn-batal"
                                                >
                                                    Batalkan
                                                </button>

                                            </form>

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="9" class="kosong">
                                    Belum ada transaksi penjualan.
                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </main>

</div>

<!-- =====================================================
     JAVASCRIPT MULTI-BATCH
===================================================== -->

<script>

    /*
     * JavaScript transaksi hanya dijalankan jika form tersedia.
     * Customer Service tidak menampilkan form transaksi.
     */

    const formTransaksi =
        document.getElementById('formTransaksi');

    if (formTransaksi) {

        const batchContainer =
            document.getElementById('batchContainer');

        const templateBatch =
            document.getElementById('templateBatch');

        const pilihanPromo =
            document.getElementById('id_promo');

        const jumlahKeseluruhanTampil =
            document.getElementById('jumlahKeseluruhan');

        const subtotalTampil =
            document.getElementById('subtotalKeseluruhan');

        const potonganTampil =
            document.getElementById('potongan');

        const totalTampil =
            document.getElementById('total');


        // Format angka ke Rupiah
        function formatRupiah(nilai) {

            return 'Rp' + Number(nilai).toLocaleString('id-ID');

        }


        // Tambah baris batch
        function tambahBatch() {

            const barisBaru =
                templateBatch.content.cloneNode(true);

            batchContainer.appendChild(barisBaru);

            pasangEventBatch();

            hitungTotal();

        }


        // Hapus baris batch
        function hapusBatch(tombol) {

            const semuaBaris =
                batchContainer.querySelectorAll('.batch-row');

            if (semuaBaris.length <= 1) {

                alert('Minimal harus ada satu baris batch tiket.');

                return;
            }

            tombol.closest('.batch-row').remove();

            pasangEventBatch();

            hitungTotal();

        }


        // Pasang event input
        function pasangEventBatch() {

            const semuaSelect =
                batchContainer.querySelectorAll('.pilihan-batch');

            const semuaJumlah =
                batchContainer.querySelectorAll('.jumlah-batch');

            semuaSelect.forEach(select => {

                select.removeEventListener('change', hitungTotal);

                select.addEventListener('change', hitungTotal);

            });

            semuaJumlah.forEach(input => {

                input.removeEventListener('input', hitungTotal);

                input.addEventListener('input', hitungTotal);

            });

        }


        // Cegah batch yang sama dipilih dua kali
        function aturPilihanBatch() {

            const semuaSelect = [
                ...batchContainer.querySelectorAll('.pilihan-batch')
            ];

            semuaSelect.forEach(select => {

                const pilihanLain = semuaSelect
                    .filter(item => item !== select)
                    .map(item => item.value)
                    .filter(value => value !== '');

                [...select.options].forEach(option => {

                    if (!option.value) {
                        return;
                    }

                    const sisa = Number(option.dataset.sisa);

                    const sudahDipilih =
                        pilihanLain.includes(option.value);

                    option.disabled =
                        sisa <= 0 || sudahDipilih;

                });

            });

        }


        // Hitung total seluruh batch
        function hitungTotal() {

            aturPilihanBatch();

            const semuaBaris =
                batchContainer.querySelectorAll('.batch-row');

            let subtotalKeseluruhan = 0;

            let jumlahKeseluruhan = 0;

            let hargaTiketPertama = 0;

            let batchPertamaDitemukan = false;


            semuaBaris.forEach(baris => {

                const select =
                    baris.querySelector('.pilihan-batch');

                const inputJumlah =
                    baris.querySelector('.jumlah-batch');

                const info =
                    baris.querySelector('.batch-info');

                const option =
                    select.options[select.selectedIndex];


                if (!option || !option.value) {

                    info.textContent =
                        'Pilih batch untuk melihat harga, sisa kuota, dan periode penjualan.';

                    inputJumlah.removeAttribute('max');

                    return;
                }


                const harga =
                    Number(option.dataset.harga);

                const sisa =
                    Number(option.dataset.sisa);

                const jumlah =
                    Math.max(0, Number(inputJumlah.value) || 0);

                const subtotal =
                    harga * jumlah;


                subtotalKeseluruhan += subtotal;

                jumlahKeseluruhan += jumlah;


                // Harga batch pertama menjadi dasar promo
                if (!batchPertamaDitemukan) {

                    hargaTiketPertama = harga;

                    batchPertamaDitemukan = true;

                }


                inputJumlah.max = sisa;


                info.textContent =
                    'Harga: ' + formatRupiah(harga) +
                    ' | Sisa kuota: ' + sisa +
                    ' tiket | Periode: ' +
                    option.dataset.mulai +
                    ' sampai ' +
                    option.dataset.selesai;

            });


            // Perhitungan promo
            let potongan = 0;

            const optionPromo =
                pilihanPromo.options[pilihanPromo.selectedIndex];


            if (
                batchPertamaDitemukan &&
                optionPromo &&
                optionPromo.value
            ) {

                const jenis =
                    optionPromo.dataset.jenis;

                const nilai =
                    Number(optionPromo.dataset.nilai);


                if (jenis === 'Persentase') {

                    potongan =
                        hargaTiketPertama * nilai / 100;

                } else if (jenis === 'Nominal') {

                    potongan = nilai;

                }


                // Diskon maksimal satu tiket
                potongan = Math.min(
                    hargaTiketPertama,
                    potongan
                );

            }


            const total = Math.max(
                0,
                subtotalKeseluruhan - potongan
            );


            // Tampilkan ringkasan
            jumlahKeseluruhanTampil.textContent =
                jumlahKeseluruhan + ' tiket';

            subtotalTampil.textContent =
                formatRupiah(subtotalKeseluruhan);

            potonganTampil.textContent =
                formatRupiah(potongan);

            totalTampil.textContent =
                formatRupiah(total);

        }


        // Event promo
        pilihanPromo.addEventListener(
            'change',
            hitungTotal
        );


        // Jalankan saat halaman dibuka
        pasangEventBatch();

        hitungTotal();

    }

</script>

</body>
</html>
