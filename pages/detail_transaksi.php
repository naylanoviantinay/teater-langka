
<?php
require_once __DIR__ . '/../includes/auth.php';

cekAkses('Transaksi Penjualan');

require_once __DIR__ . '/../config/database.php';
// Halaman detail transaksi bersifat read-only.
// Semua role yang memiliki akses menu Transaksi Penjualan
// diperbolehkan melihat detail transaksi.
$bolehLihatDetail = in_array(
    $_SESSION['jabatan'] ?? '',
    ['Admin', 'Supervisor', 'Kasir', 'Customer Service'],
    true
);

if (!$bolehLihatDetail) {
    http_response_code(403);
    exit('403 - Kamu tidak memiliki izin untuk melihat detail transaksi.');
}
// Ambil ID transaksi dari URL
$idTransaksi = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$idTransaksi || $idTransaksi <= 0) {
    header('Location: transaksi_penjualan.php');
    exit;
}

// Ambil informasi utama transaksi
$stmtTransaksi = $pdo->prepare("
    SELECT
        tp.id_transaksi,
        TO_CHAR(tp.tanggal_transaksi, 'DD-MM-YYYY HH24:MI:SS') AS tanggal_transaksi,
        tp.total_harga,
        tp.status_transaksi,
        p.nama_pembeli,
        p.email,
        p.no_telepon AS telepon_pembeli,
        pt.nama_petugas
    FROM transaksi_penjualan tp
    JOIN pembeli p
        ON tp.id_pembeli = p.id_pembeli
    JOIN petugas pt
        ON tp.id_petugas = pt.id_petugas
    WHERE tp.id_transaksi = :id_transaksi
");

$stmtTransaksi->execute([
    'id_transaksi' => $idTransaksi
]);

$transaksi = $stmtTransaksi->fetch(PDO::FETCH_ASSOC);

if (!$transaksi) {
    header('Location: transaksi_penjualan.php?status=data_tidak_valid');
    exit;
}

// Ambil rincian tiket transaksi
$stmtDetail = $pdo->prepare("
    SELECT
        t.nama_tiket,
        b.nama_batch,
        b.harga_jual,
        d.jumlah_tiket,
        d.subtotal
    FROM detail_penjualan d
    JOIN batch_tiket b
        ON d.id_batch = b.id_batch
    JOIN tiket t
        ON b.id_tiket = t.id_tiket
    WHERE d.id_transaksi = :id_transaksi
    ORDER BY t.nama_tiket ASC
");

$stmtDetail->execute([
    'id_transaksi' => $idTransaksi
]);

$dataDetail = $stmtDetail->fetchAll(PDO::FETCH_ASSOC);

// Ambil informasi promo yang digunakan
$stmtPromo = $pdo->prepare("
    SELECT
        p.nama_promo,
        p.jenis_diskon,
        p.nilai_diskon,
        pp.nilai_potongan
    FROM penggunaan_promo pp
    JOIN promo p
        ON pp.id_promo = p.id_promo
    WHERE pp.id_transaksi = :id_transaksi
");

$stmtPromo->execute([
    'id_transaksi' => $idTransaksi
]);

$promoTransaksi = $stmtPromo->fetch(PDO::FETCH_ASSOC);

// Hitung subtotal seluruh tiket
$subtotalTransaksi = 0;

foreach ($dataDetail as $detail) {
    $subtotalTransaksi += (float) $detail['subtotal'];
}

// Hitung potongan promo
$potonganPromo = $promoTransaksi
    ? (float) $promoTransaksi['nilai_potongan']
    : 0;

$statusClass = strtolower($transaksi['status_transaksi']);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Detail Transaksi - Teater Langka</title>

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

        /* INFORMASI TRANSAKSI */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
        }

        .info-item {
            margin-bottom: 15px;
        }

        .info-item label {
            display: block;
            font-size: 13px;
            color: #806D78;
            margin-bottom: 7px;
        }

        .info-item strong {
            font-size: 15px;
        }

        /* STATUS */
        .status {
            display: inline-block;
            padding: 6px 12px;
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

        /* TABEL */
        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 600px;
        }

        th, td {
            padding: 13px 12px;
            border-bottom: 1px solid #E5E5D0;
            text-align: left;
            font-size: 14px;
        }

        th {
            background: #700143;
            color: #FFFEEE;
        }

        tr:hover {
            background: #F9F6BD;
        }

        .total {
            margin-top: 20px;
            text-align: right;
            font-size: 20px;
            font-weight: bold;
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
            text-decoration: none;
        }

        .btn:hover {
            background: #8A155C;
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

            .info-grid {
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

            <a href="<?= htmlspecialchars($link) ?>"
               class="<?= $menu === 'Transaksi Penjualan' ? 'active' : '' ?>">
                <?= htmlspecialchars($menu) ?>
            </a>

        <?php endforeach; ?>

    </aside>

    <main class="main-content">

        <h1>Detail Transaksi</h1>

        <p class="deskripsi">
            Informasi lengkap transaksi penjualan tiket Teater Langka.
        </p>

        <!-- INFORMASI TRANSAKSI -->
        <div class="card">

            <h2>Informasi Transaksi</h2>

            <div class="info-grid">

                <div>
                    <div class="info-item">
                        <label>ID Transaksi</label>
                        <strong>
                            #<?= htmlspecialchars((string) $transaksi['id_transaksi']) ?>
                        </strong>
                    </div>

                    <div class="info-item">
                        <label>Tanggal Transaksi</label>
                        <strong>
                            <?= htmlspecialchars($transaksi['tanggal_transaksi']) ?>
                        </strong>
                    </div>

                    <div class="info-item">
                        <label>Status Transaksi</label>
                        <span class="status <?= htmlspecialchars($statusClass) ?>">
                            <?= htmlspecialchars($transaksi['status_transaksi']) ?>
                        </span>
                    </div>

                </div>

                <div>
                    <div class="info-item">
                        <label>Nama Pembeli</label>
                        <strong>
                            <?= htmlspecialchars($transaksi['nama_pembeli']) ?>
                        </strong>
                    </div>

                    <div class="info-item">
                        <label>Email Pembeli</label>
                        <strong>
                            <?= htmlspecialchars($transaksi['email'] ?? '-') ?>
                        </strong>
                    </div>

                    <div class="info-item">
                        <label>Nomor Telepon</label>
                        <strong>
                            <?= htmlspecialchars($transaksi['telepon_pembeli'] ?? '-') ?>
                        </strong>
                    </div>

                    <div class="info-item">
                        <label>Petugas</label>
                        <strong>
                            <?= htmlspecialchars($transaksi['nama_petugas']) ?>
                        </strong>
                    </div>
                </div>

            </div>

        </div>

        <!-- RINCIAN TIKET -->
        <div class="card">

            <h2>Rincian Tiket</h2>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Nama Tiket</th>
                            <th>Batch</th>
                            <th>Harga Satuan</th>
                            <th>Jumlah</th>
                            <th>Subtotal</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (count($dataDetail) > 0): ?>

                            <?php foreach ($dataDetail as $index => $detail): ?>

                                <tr>
                                    <td><?= $index + 1 ?></td>

                                    <td>
                                        <?= htmlspecialchars($detail['nama_tiket']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($detail['nama_batch']) ?>
                                    </td>

                                    <td>
                                        Rp <?= number_format((float) $detail['harga_jual'], 0, ',', '.') ?>
                                    </td>

                                    <td>
                                        <?= (int) $detail['jumlah_tiket'] ?>
                                    </td>

                                    <td>
                                        Rp <?= number_format((float) $detail['subtotal'], 0, ',', '.') ?>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="6" style="text-align:center;">
                                    Tidak ada rincian tiket.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <div class="total" style="font-size: 15px; line-height: 2.2;">

                <div>
                    Subtotal Tiket:
                    Rp <?= number_format($subtotalTransaksi, 0, ',', '.') ?>
                </div>

                <div>
                    Promo:
                    <?php if ($promoTransaksi): ?>
                        <?= htmlspecialchars($promoTransaksi['nama_promo']) ?>
                        <?php if ($promoTransaksi['jenis_diskon'] === 'Persentase'): ?>
                            (<?= number_format((float) $promoTransaksi['nilai_diskon'], 0) ?>%)
                        <?php else: ?>
                            (Nominal)
                        <?php endif; ?>
                    <?php else: ?>
                        Tanpa Promo
                    <?php endif; ?>
                </div>

                <div>
                    Potongan Promo:
                    <span style="color: #28652D;">
                        - Rp <?= number_format($potonganPromo, 0, ',', '.') ?>
                    </span>
                </div>

    <div style="border-top: 1px solid #E5E5D0; padding-top: 12px; margin-top: 10px; font-size: 20px;">
        Total Transaksi:
        Rp <?= number_format((float) $transaksi['total_harga'], 0, ',', '.') ?>
    </div>

</div>

        </div>

        <a href="transaksi_penjualan.php" class="btn">
            Kembali ke Transaksi
        </a>

    </main>

</div>

</body>
</html>
