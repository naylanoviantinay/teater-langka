
<?php
require_once __DIR__ . '/../includes/auth.php';

cekAkses('Data Promo');

require_once __DIR__ . '/../config/database.php';

/*
|--------------------------------------------------------------------------
| HAK AKSES PENGELOLAAN PROMO
|--------------------------------------------------------------------------
*/

// Hanya Admin dan Supervisor yang boleh mengelola promo
$bolehKelolaPromo = in_array(
    $_SESSION['jabatan'] ?? '',
    ['Admin', 'Supervisor'],
    true
);

$pesan = '';
$jenisPesan = '';

/*
|--------------------------------------------------------------------------
| PROSES TAMBAH PROMO
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Customer Service hanya boleh melihat data promo
    if (!$bolehKelolaPromo) {
        http_response_code(403);
        exit('403 - Kamu tidak memiliki izin untuk mengelola promo.');
    }

    $namaPromo = trim($_POST['nama_promo'] ?? '');
    $jenisDiskon = $_POST['jenis_diskon'] ?? '';
    $nilaiDiskon = trim($_POST['nilai_diskon'] ?? '');
    $tanggalMulai = $_POST['tanggal_mulai'] ?? '';
    $tanggalSelesai = $_POST['tanggal_selesai'] ?? '';

    if (
        $namaPromo === '' ||
        !in_array($jenisDiskon, ['Persentase', 'Nominal'], true) ||
        !is_numeric($nilaiDiskon) ||
        (float) $nilaiDiskon <= 0 ||
        $tanggalMulai === '' ||
        $tanggalSelesai === ''
    ) {
        $pesan = 'Semua data promo wajib diisi dengan benar.';
        $jenisPesan = 'error';

    } elseif (
        $jenisDiskon === 'Persentase' &&
        (float) $nilaiDiskon > 100
    ) {
        $pesan = 'Diskon persentase maksimal 100%.';
        $jenisPesan = 'error';

    } elseif ($tanggalSelesai < $tanggalMulai) {
        $pesan = 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.';
        $jenisPesan = 'error';

    } else {

        try {

            $stmt = $pdo->prepare("
                INSERT INTO promo (
                    nama_promo,
                    jenis_diskon,
                    nilai_diskon,
                    tanggal_mulai,
                    tanggal_selesai
                )
                VALUES (
                    :nama_promo,
                    :jenis_diskon,
                    :nilai_diskon,
                    :tanggal_mulai,
                    :tanggal_selesai
                )
            ");

            $stmt->execute([
                ':nama_promo' => $namaPromo,
                ':jenis_diskon' => $jenisDiskon,
                ':nilai_diskon' => $nilaiDiskon,
                ':tanggal_mulai' => $tanggalMulai,
                ':tanggal_selesai' => $tanggalSelesai
            ]);

            header('Location: promo.php?status=tambah_berhasil');
            exit;

        } catch (PDOException $e) {

            error_log($e->getMessage());

            $pesan = 'Promo gagal ditambahkan. Periksa kembali data yang dimasukkan.';
            $jenisPesan = 'error';
        }
    }
}

/*
|--------------------------------------------------------------------------
| NOTIFIKASI
|--------------------------------------------------------------------------
*/

if (isset($_GET['status'])) {

    if ($_GET['status'] === 'tambah_berhasil') {
        $pesan = 'Promo berhasil ditambahkan.';
        $jenisPesan = 'success';

    } elseif ($_GET['status'] === 'edit_berhasil') {
        $pesan = 'Promo berhasil diperbarui.';
        $jenisPesan = 'success';

    } elseif ($_GET['status'] === 'hapus_berhasil') {
        $pesan = 'Promo berhasil dihapus.';
        $jenisPesan = 'success';

    } elseif ($_GET['status'] === 'data_tidak_ditemukan') {
        $pesan = 'Data promo tidak ditemukan.';
        $jenisPesan = 'error';
    }
}

/*
|--------------------------------------------------------------------------
| MENGAMBIL SELURUH DATA PROMO
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        p.id_promo,
        p.nama_promo,
        p.jenis_diskon,
        p.nilai_diskon,
        p.tanggal_mulai,
        p.tanggal_selesai,
        COUNT(pp.id_promo) AS jumlah_penggunaan
    FROM promo p
    LEFT JOIN penggunaan_promo pp
        ON p.id_promo = pp.id_promo
    GROUP BY
        p.id_promo,
        p.nama_promo,
        p.jenis_diskon,
        p.nilai_diskon,
        p.tanggal_mulai,
        p.tanggal_selesai
    ORDER BY p.id_promo ASC
");

$dataPromo = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| FORMAT DISKON
|--------------------------------------------------------------------------
*/

function formatDiskon($jenis, $nilai)
{
    if ($jenis === 'Persentase') {
        return rtrim(
            rtrim(
                number_format((float) $nilai, 2, ',', '.'),
                '0'
            ),
            ','
        ) . '%';
    }

    return 'Rp ' . number_format(
        (float) $nilai,
        0,
        ',',
        '.'
    );
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Data Promo - Teater Langka</title>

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

        /* STATUS */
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

        .belum {
            background: #FFF0C2;
            color: #795500;
        }

        .selesai {
            background: #E5E5E5;
            color: #666;
        }

        .kosong {
            text-align: center;
            padding: 25px;
            color: #806D78;
        }

        /* AKSI */
        .aksi {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .btn-aksi {
            display: inline-block;
            padding: 8px 13px;
            border-radius: 7px;
            font-size: 12px;
            font-weight: bold;
            text-decoration: none;
            transition: 0.2s;
        }

        .btn-edit {
            background: #CFD78C;
            color: #700143;
        }

        .btn-edit:hover {
            background: #B9C66E;
        }

        .btn-hapus {
            background: #FCE4E4;
            color: #A12626;
        }

        .btn-hapus:hover {
            background: #F5CACA;
        }

        .catatan {
            color: #806D78;
            font-size: 13px;
            line-height: 1.7;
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
                class="<?= $menu === 'Data Promo' ? 'active' : '' ?>"
            >
                <?= htmlspecialchars($menu) ?>
            </a>

        <?php endforeach; ?>

    </aside>

    <main class="main-content">

        <h1>Data Promo</h1>

        <p class="deskripsi">
            Kelola promo dan potongan harga tiket Teater Langka.
        </p>

        <?php if ($pesan !== ''): ?>

            <div class="pesan <?= htmlspecialchars($jenisPesan) ?>">
                <?= htmlspecialchars($pesan) ?>
            </div>

        <?php endif; ?>

        <!-- FORM TAMBAH PROMO -->

        <?php if ($bolehKelolaPromo): ?>

            <div class="card">

                <h2>Tambah Promo</h2>

                <form method="POST">

                    <div class="form-grid">

                        <div
                            class="form-group"
                            style="grid-column: 1 / -1;"
                        >

                            <label>Nama Promo</label>

                            <input
                                type="text"
                                name="nama_promo"
                                maxlength="100"
                                placeholder="Contoh: Promo Tahun Baru"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label>Jenis Diskon</label>

                            <select name="jenis_diskon" required>

                                <option value="">
                                    -- Pilih Jenis Diskon --
                                </option>

                                <option value="Persentase">
                                    Persentase (%)
                                </option>

                                <option value="Nominal">
                                    Nominal (Rupiah)
                                </option>

                            </select>

                        </div>

                        <div class="form-group">

                            <label>Nilai Diskon</label>

                            <input
                                type="number"
                                name="nilai_diskon"
                                min="0.01"
                                step="0.01"
                                placeholder="Masukkan nilai diskon"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label>Tanggal Mulai</label>

                            <input
                                type="date"
                                name="tanggal_mulai"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label>Tanggal Selesai</label>

                            <input
                                type="date"
                                name="tanggal_selesai"
                                required
                            >

                        </div>

                    </div>

                    <button type="submit" class="btn">
                        + Tambah Promo
                    </button>

                </form>

            </div>

        <?php else: ?>

            <div class="card">

                <h2>Informasi Promo</h2>

                <p class="catatan">
                    Kamu memiliki akses untuk melihat informasi promo,
                    tetapi tidak memiliki izin untuk menambah,
                    mengedit, atau menghapus promo.
                </p>

            </div>

        <?php endif; ?>

        <!-- DAFTAR PROMO -->

        <div class="card">

            <h2>Daftar Promo</h2>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>ID</th>
                            <th>Nama Promo</th>
                            <th>Jenis Diskon</th>
                            <th>Nilai Diskon</th>
                            <th>Tanggal Mulai</th>
                            <th>Tanggal Selesai</th>
                            <th>Penggunaan</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (count($dataPromo) > 0): ?>

                            <?php foreach ($dataPromo as $promo): ?>

                                <?php

                                    $hariIni = date('Y-m-d');

                                    if ($hariIni < $promo['tanggal_mulai']) {

                                        $status = 'Belum Dimulai';
                                        $kelas = 'belum';

                                    } elseif ($hariIni > $promo['tanggal_selesai']) {

                                        $status = 'Selesai';
                                        $kelas = 'selesai';

                                    } else {

                                        $status = 'Aktif';
                                        $kelas = 'aktif';
                                    }

                                ?>

                                <tr>

                                    <td>
                                        <?= htmlspecialchars((string) $promo['id_promo']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($promo['nama_promo']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($promo['jenis_diskon']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars(
                                            formatDiskon(
                                                $promo['jenis_diskon'],
                                                $promo['nilai_diskon']
                                            )
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= date(
                                            'd-m-Y',
                                            strtotime($promo['tanggal_mulai'])
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= date(
                                            'd-m-Y',
                                            strtotime($promo['tanggal_selesai'])
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars(
                                            (string) $promo['jumlah_penggunaan']
                                        ) ?> kali
                                    </td>

                                    <td>

                                        <span class="status <?= $kelas ?>">
                                            <?= htmlspecialchars($status) ?>
                                        </span>

                                    </td>

                                    <td>

                                        <?php if ($bolehKelolaPromo): ?>

                                            <div class="aksi">

                                                <a
                                                    href="edit_promo.php?id=<?= urlencode((string) $promo['id_promo']) ?>"
                                                    class="btn-aksi btn-edit"
                                                >
                                                    Edit
                                                </a>

                                                <a
                                                    href="hapus_promo.php?id=<?= urlencode((string) $promo['id_promo']) ?>"
                                                    class="btn-aksi btn-hapus"
                                                >
                                                    Hapus
                                                </a>

                                            </div>

                                        <?php else: ?>

                                            <span class="catatan">
                                                Hanya lihat
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="9" class="kosong">
                                    Belum ada data promo.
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
