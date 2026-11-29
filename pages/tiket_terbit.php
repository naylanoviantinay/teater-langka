
<?php
require_once __DIR__ . '/../includes/auth.php';

cekAkses('Tiket Terbit');

require_once __DIR__ . '/../config/database.php';

// Pencarian tiket
$keyword = trim($_GET['cari'] ?? '');

// Mengambil data tiket terbit
$sql = "
    SELECT
        tt.id_tiket_terbit,
        tt.id_transaksi,
        tt.id_batch,
        tt.no_tiket,
        tt.qr_code,
        tt.status_tiket,
        tt.waktu_terbit,
        p.nama_pembeli,
        p.email,
        bt.nama_batch,
        tk.nama_tiket,
        tp.status_transaksi
    FROM tiket_terbit tt
    JOIN transaksi_penjualan tp
        ON tt.id_transaksi = tp.id_transaksi
    JOIN pembeli p
        ON tp.id_pembeli = p.id_pembeli
    JOIN batch_tiket bt
        ON tt.id_batch = bt.id_batch
    JOIN tiket tk
        ON bt.id_tiket = tk.id_tiket
    WHERE (
        tt.no_tiket ILIKE :keyword
        OR p.nama_pembeli ILIKE :keyword
        OR p.email ILIKE :keyword
        OR bt.nama_batch ILIKE :keyword
    )
    ORDER BY tt.waktu_terbit DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute([
    ':keyword' => '%' . $keyword . '%'
]);

$dataTiket = $stmt->fetchAll(PDO::FETCH_ASSOC);

function tanggalTerbit($tanggal)
{
    return date('d-m-Y H:i', strtotime($tanggal));
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tiket Terbit - Teater Langka</title>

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

        .search-form {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .search-form input {
            flex: 1;
            min-width: 200px;
            padding: 11px 13px;
            border: 1px solid #CFD78C;
            border-radius: 8px;
            font-size: 14px;
            background: #FFFEEE;
            color: #700143;
        }

        .search-form input:focus {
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

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 1250px;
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

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .aktif {
            background: #E4F4DD;
            color: #28652D;
        }

        .nonaktif {
            background: #FCE4E4;
            color: #A12626;
        }

        .kode {
            color: #700143;
            font-family: monospace;
            font-size: 13px;
        }

        .kosong {
            text-align: center;
            padding: 25px;
            color: #806D78;
        }

        .jumlah-data {
            color: #806D78;
            font-size: 13px;
            margin-bottom: 15px;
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

            <a href="<?= htmlspecialchars($link) ?>"
               class="<?= $menu === 'Tiket Terbit' ? 'active' : '' ?>">
                <?= htmlspecialchars($menu) ?>
            </a>

        <?php endforeach; ?>

    </aside>

    <main class="main-content">

        <h1>Tiket Terbit</h1>

        <p class="deskripsi">
            Daftar tiket yang telah diterbitkan dari transaksi penjualan Teater Langka.
        </p>

                <div style="margin-bottom: 20px;">
            <a href="validasi_tiket.php" class="btn">
                Validasi Nomor Tiket
            </a>
        </div>

        <div class="card">

            <h2>Pencarian Tiket</h2>

            <form method="GET" class="search-form">

                <input
                    type="text"
                    name="cari"
                    placeholder="Cari nomor tiket, nama pembeli, email, atau batch..."
                    value="<?= htmlspecialchars($keyword) ?>"
                >

                <button type="submit" class="btn">
                    Cari
                </button>

                <a href="tiket_terbit.php" class="btn btn-reset">
                    Reset
                </a>

            </form>

        </div>

        <div class="card">

            <h2>Daftar Tiket</h2>

            <p class="jumlah-data">
                Menampilkan <?= count($dataTiket) ?> tiket
            </p>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>No. Tiket</th>
                            <th>Nama Pembeli</th>
                            <th>Email</th>
                            <th>Nama Pertunjukan</th>
                            <th>Batch</th>
                            <th>ID Transaksi</th>
                            <th>Aksi</th>
                            <th>Status Transaksi</th>
                            <th>Status Tiket</th>
                            <th>Waktu Terbit</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($dataTiket) > 0): ?>

                        <?php $no = 1; ?>

                        <?php foreach ($dataTiket as $tiket): ?>

                            <tr>
                                <td><?= $no++ ?></td>

                                <td>
                                    <strong>
                                        <?= htmlspecialchars($tiket['no_tiket']) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= htmlspecialchars($tiket['nama_pembeli']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($tiket['email']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($tiket['nama_tiket']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($tiket['nama_batch']) ?>
                                </td>

                                <td>
                                    #<?= htmlspecialchars((string) $tiket['id_transaksi']) ?>
                                </td>

                                <td>
                                    <a
                                        href="cetak_tiket.php?id=<?= (int) $tiket['id_tiket_terbit'] ?>"
                                        class="btn"
                                        target="_blank"
                                    >
                                        Cetak Tiket
                                    </a>
                                </td>

                                <td>
                                    <?= htmlspecialchars($tiket['status_transaksi']) ?>
                                </td>

                                <td>
                                    <span class="status
                                        <?= $tiket['status_tiket'] === 'Aktif'
                                            ? 'aktif' : 'nonaktif' ?>">
                                        <?= htmlspecialchars($tiket['status_tiket']) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= tanggalTerbit($tiket['waktu_terbit']) ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="11" class="kosong">
                                Belum ada tiket terbit atau data tidak ditemukan.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </main>

</div>

</body>
</html>
