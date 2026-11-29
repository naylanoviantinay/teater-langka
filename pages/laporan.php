
<?php
require_once __DIR__ . '/../includes/auth.php';

cekAkses('Laporan Penjualan');

require_once __DIR__ . '/../config/database.php';

$pesan = '';

// Filter tanggal
$tanggalMulai = $_GET['tanggal_mulai'] ?? '';
$tanggalSelesai = $_GET['tanggal_selesai'] ?? '';

function tanggalValid($tanggal)
{
    if ($tanggal === '') {
        return true;
    }

    $hasil = DateTime::createFromFormat('!Y-m-d', $tanggal);

    return $hasil && $hasil->format('Y-m-d') === $tanggal;
}

if (
    !tanggalValid($tanggalMulai) ||
    !tanggalValid($tanggalSelesai)
) {
    $pesan = 'Tanggal tidak valid. Silakan pilih tanggal yang benar.';
    $tanggalMulai = '';
    $tanggalSelesai = '';
}

if (
    $tanggalMulai !== '' &&
    $tanggalSelesai !== '' &&
    $tanggalMulai > $tanggalSelesai
) {
    $pesan = 'Tanggal mulai tidak boleh melebihi tanggal selesai.';
    $tanggalMulai = '';
    $tanggalSelesai = '';
}

// Kondisi filter tanggal
$whereTanggal = '';
$params = [];

if ($tanggalMulai !== '') {
    $whereTanggal .= " AND tp.tanggal_transaksi >= :tanggal_mulai";
    $params['tanggal_mulai'] = $tanggalMulai;
}

if ($tanggalSelesai !== '') {
    $whereTanggal .= " AND tp.tanggal_transaksi < (:tanggal_selesai::date + INTERVAL '1 day')";
    $params['tanggal_selesai'] = $tanggalSelesai;
}

/*
|--------------------------------------------------------------------------
| RINGKASAN LAPORAN
|--------------------------------------------------------------------------
*/

$sqlRingkasan = "
    SELECT
        COUNT(*) AS total_transaksi,
        COUNT(*) FILTER (
            WHERE tp.status_transaksi = 'Dibayar'
        ) AS transaksi_dibayar,
        COUNT(*) FILTER (
            WHERE tp.status_transaksi = 'Menunggu'
        ) AS transaksi_menunggu,
        COUNT(*) FILTER (
            WHERE tp.status_transaksi = 'Dibatalkan'
        ) AS transaksi_dibatalkan,
        COALESCE(
            SUM(tp.total_harga) FILTER (
                WHERE tp.status_transaksi = 'Dibayar'
            ), 0
        ) AS total_pendapatan
    FROM transaksi_penjualan tp
    WHERE 1=1
    $whereTanggal
";

$stmtRingkasan = $pdo->prepare($sqlRingkasan);
$stmtRingkasan->execute($params);
$ringkasan = $stmtRingkasan->fetch(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| JUMLAH TIKET TERJUAL
|--------------------------------------------------------------------------
*/

$sqlTiket = "
    SELECT COALESCE(SUM(dp.jumlah_tiket), 0)
    FROM detail_penjualan dp
    JOIN transaksi_penjualan tp
        ON dp.id_transaksi = tp.id_transaksi
    WHERE tp.status_transaksi = 'Dibayar'
    $whereTanggal
";

$stmtTiket = $pdo->prepare($sqlTiket);
$stmtTiket->execute($params);
$totalTiketTerjual = (int) $stmtTiket->fetchColumn();

/*
|--------------------------------------------------------------------------
| DAFTAR TRANSAKSI
|--------------------------------------------------------------------------
*/

$sqlTransaksi = "
    SELECT
        tp.id_transaksi,
        tp.tanggal_transaksi,
        tp.total_harga,
        tp.status_transaksi,
        pb.nama_pembeli,
        pt.nama_petugas,
        COALESCE(SUM(dp.jumlah_tiket), 0) AS jumlah_tiket
    FROM transaksi_penjualan tp
    JOIN pembeli pb
        ON tp.id_pembeli = pb.id_pembeli
    LEFT JOIN petugas pt
        ON tp.id_petugas = pt.id_petugas
    LEFT JOIN detail_penjualan dp
        ON tp.id_transaksi = dp.id_transaksi
    WHERE 1=1
    $whereTanggal
    GROUP BY
        tp.id_transaksi,
        tp.tanggal_transaksi,
        tp.total_harga,
        tp.status_transaksi,
        pb.nama_pembeli,
        pt.nama_petugas
    ORDER BY tp.tanggal_transaksi DESC
";

$stmtTransaksi = $pdo->prepare($sqlTransaksi);
$stmtTransaksi->execute($params);
$dataTransaksi = $stmtTransaksi->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| FORMAT RUPIAH DAN TANGGAL
|--------------------------------------------------------------------------
*/

function rupiah($nilai)
{
    return 'Rp' . number_format((float) $nilai, 0, ',', '.');
}

function tanggalLaporan($tanggal)
{
    return date('d-m-Y H:i', strtotime($tanggal));
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Laporan Penjualan - Teater Langka</title>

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
            font-size: 23px;
        }

        .sidebar p {
            font-size: 13px;
            margin-bottom: 30px;
        }

        .sidebar h4 {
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
            font-size: 32px;
            margin-top: 0;
        }

        .deskripsi {
            color: #806D78;
            font-size: 14px;
            margin-bottom: 25px;
        }

        /* CARD */

        .card {
            background: #FFFEEE;
            padding: 25px;
            border-radius: 14px;
            margin-bottom: 25px;
            box-shadow: 0 4px 15px rgba(112, 1, 67, .06);
        }

        .card h2 {
            font-size: 20px;
            margin-top: 0;
            margin-bottom: 22px;
        }

        /* FILTER */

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
            font-size: 14px;
            margin-bottom: 7px;
        }

        input {
            width: 100%;
            padding: 11px 13px;
            border: 1px solid #CFD78C;
            border-radius: 8px;
            font-size: 14px;
            background: #FFFEEE;
            color: #700143;
        }

        input:focus {
            outline: none;
            border-color: #700143;
        }

        .btn {
            display: inline-block;
            background: #700143;
            color: #FFFEEE;
            padding: 12px 22px;
            border: none;
            border-radius: 8px;
            font-weight: bold;
            font-size: 14px;
            text-decoration: none;
            cursor: pointer;
        }

        .btn:hover {
            background: #8A155C;
        }

        .btn-reset {
            background: #CFD78C;
            color: #700143;
        }

        .btn-reset:hover {
            background: #B9C66E;
        }

        /* RINGKASAN */

        .ringkasan-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 18px;
        }

        .ringkasan-item {
            background: #FFFEEE;
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 3px 10px rgba(112, 1, 67, .05);
            border-left: 5px solid #CFD78C;
            min-width: 0;
        }

        .ringkasan-item.pendapatan {
            border-left-color: #700143;
        }

        .ringkasan-item h3 {
            font-size: 13px;
            color: #806D78;
            margin: 0 0 12px;
        }

        .ringkasan-item p {
            font-size: 23px;
            font-weight: bold;
            margin: 0;
            overflow-wrap: anywhere;
        }

        .ringkasan-item.pendapatan p {
            font-size: 20px;
        }

        /* STATUS */

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .dibayar {
            background: #E4F4DD;
            color: #28652D;
        }

        .menunggu {
            background: #FFF0C2;
            color: #795500;
        }

        .dibatalkan {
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
            min-width: 950px;
            border-collapse: collapse;
        }

        th, td {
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

        .pesan {
            background: #FCE4E4;
            color: #A12626;
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .catatan {
            color: #806D78;
            font-size: 13px;
            margin-top: 0;
            line-height: 1.6;
        }

        /* RESPONSIVE */

        @media (max-width: 1000px) {
            .ringkasan-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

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

            .ringkasan-grid {
                grid-template-columns: 1fr;
            }
        }

        @media print {
            body {
                background: white;
            }

            .sidebar,
            .filter-card,
            .no-print {
                display: none !important;
            }

            .layout {
                display: block;
            }

            .main-content {
                padding: 0;
            }

            .card,
            .ringkasan-item {
                box-shadow: none;
                border: 1px solid #ddd;
            }

            .ringkasan-grid {
                grid-template-columns: repeat(2, 1fr);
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
            if ($menu === 'Dashboard') $link = '../index.php';
            elseif ($menu === 'Data Petugas') $link = 'petugas.php';
            elseif ($menu === 'Data Pembeli') $link = 'pembeli.php';
            elseif ($menu === 'Data Tiket') $link = 'tiket.php';
            elseif ($menu === 'Batch Tiket') $link = 'batch_tiket.php';
            elseif ($menu === 'Transaksi Penjualan') $link = 'transaksi_penjualan.php';
            elseif ($menu === 'Pembayaran') $link = 'pembayaran.php';
            elseif ($menu === 'Data Promo') $link = 'promo.php';
            elseif ($menu === 'Tiket Terbit') $link = 'tiket_terbit.php';
            elseif ($menu === 'Laporan Penjualan') $link = 'laporan.php';
            else $link = '#';
            ?>

            <a
                href="<?= htmlspecialchars($link) ?>"
                class="<?= $menu === 'Laporan Penjualan' ? 'active' : '' ?>"
            >
                <?= htmlspecialchars($menu) ?>
            </a>

        <?php endforeach; ?>

    </aside>

    <main class="main-content">

        <h1>Laporan Penjualan</h1>

        <p class="deskripsi">
            Ringkasan dan riwayat transaksi penjualan tiket Teater Langka.
        </p>

        <?php if ($pesan !== ''): ?>
            <div class="pesan">
                <?= htmlspecialchars($pesan) ?>
            </div>
        <?php endif; ?>

        <!-- FILTER PERIODE -->

        <div class="card filter-card">

            <h2>Filter Periode Laporan</h2>

            <form method="GET">

                <div class="form-grid">

                    <div class="form-group">

                        <label>Tanggal Mulai</label>

                        <input
                            type="date"
                            name="tanggal_mulai"
                            value="<?= htmlspecialchars($tanggalMulai) ?>"
                        >

                    </div>

                    <div class="form-group">

                        <label>Tanggal Selesai</label>

                        <input
                            type="date"
                            name="tanggal_selesai"
                            value="<?= htmlspecialchars($tanggalSelesai) ?>"
                        >

                    </div>

                </div>

                <button type="submit" class="btn">
                    Tampilkan Laporan
                </button>

                <a href="laporan.php" class="btn btn-reset">
                    Reset
                </a>

            </form>

        </div>

        <!-- RINGKASAN -->

        <div class="ringkasan-grid">

            <div class="ringkasan-item">

                <h3>Total Transaksi</h3>

                <p>
                    <?= number_format((int) $ringkasan['total_transaksi'], 0, ',', '.') ?>
                </p>

            </div>

            <div class="ringkasan-item pendapatan">

                <h3>Total Pendapatan</h3>

                <p>
                    <?= rupiah($ringkasan['total_pendapatan']) ?>
                </p>

            </div>

            <div class="ringkasan-item">

                <h3>Tiket Terjual</h3>

                <p>
                    <?= number_format($totalTiketTerjual, 0, ',', '.') ?>
                </p>

            </div>

            <div class="ringkasan-item">

                <h3>Transaksi Dibayar</h3>

                <p>
                    <?= number_format((int) $ringkasan['transaksi_dibayar'], 0, ',', '.') ?>
                </p>

            </div>

        </div>

        <!-- STATUS TRANSAKSI -->

        <div class="card" style="margin-top:25px;">

            <h2>Status Transaksi</h2>

            <div class="ringkasan-grid">

                <div class="ringkasan-item">

                    <h3>Menunggu</h3>

                    <p>
                        <?= number_format((int) $ringkasan['transaksi_menunggu'], 0, ',', '.') ?>
                    </p>

                </div>

                <div class="ringkasan-item">

                    <h3>Dibatalkan</h3>

                    <p>
                        <?= number_format((int) $ringkasan['transaksi_dibatalkan'], 0, ',', '.') ?>
                    </p>

                </div>

            </div>

            <p class="catatan" style="margin-top:15px;">
                Pendapatan dan jumlah tiket terjual hanya menghitung transaksi
                dengan status Dibayar.
            </p>

        </div>

        <!-- RINCIAN TRANSAKSI -->

        <div class="card">

            <h2>Rincian Transaksi</h2>

            <p class="catatan">
                Daftar transaksi berdasarkan periode yang dipilih.
            </p>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>No.</th>
                            <th>ID Transaksi</th>
                            <th>Tanggal</th>
                            <th>Nama Pembeli</th>
                            <th>Petugas</th>
                            <th>Jumlah Tiket</th>
                            <th>Total Harga</th>
                            <th>Status</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (count($dataTransaksi) > 0): ?>

                            <?php $no = 1; ?>

                            <?php foreach ($dataTransaksi as $transaksi): ?>

                                <tr>

                                    <td><?= $no++ ?></td>

                                    <td>
                                        #<?= htmlspecialchars((string) $transaksi['id_transaksi']) ?>
                                    </td>

                                    <td>
                                        <?= tanggalLaporan($transaksi['tanggal_transaksi']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($transaksi['nama_pembeli']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($transaksi['nama_petugas'] ?? '-') ?>
                                    </td>

                                    <td>
                                        <?= number_format((int) $transaksi['jumlah_tiket'], 0, ',', '.') ?>
                                    </td>

                                    <td>
                                        <?= rupiah($transaksi['total_harga']) ?>
                                    </td>

                                    <td>

                                        <?php
                                        $kelasStatus = strtolower(
                                            $transaksi['status_transaksi']
                                        );
                                        ?>

                                        <span class="status <?= htmlspecialchars($kelasStatus) ?>">
                                            <?= htmlspecialchars($transaksi['status_transaksi']) ?>
                                        </span>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="8" class="kosong">
                                    Tidak ada transaksi pada periode ini.
                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

        <div class="no-print" style="margin-bottom:25px;">

            <button
                type="button"
                class="btn"
                onclick="window.print()"
            >
                Cetak Laporan
            </button>

        </div>

    </main>

</div>

</body>
</html>
