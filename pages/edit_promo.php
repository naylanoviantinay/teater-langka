
<?php
require_once __DIR__ . '/../includes/auth.php';

cekAkses('Data Promo');

require_once __DIR__ . '/../config/database.php';

/*
|--------------------------------------------------------------------------
| HAK AKSES EDIT PROMO
|--------------------------------------------------------------------------
*/

$bolehKelolaPromo = in_array(
    $_SESSION['jabatan'] ?? '',
    ['Admin', 'Supervisor'],
    true
);

// Tolak akses langsung untuk role yang tidak berwenang
if (!$bolehKelolaPromo) {
    http_response_code(403);
    exit('403 - Kamu tidak memiliki izin untuk mengedit promo.');
}

$pesan = '';
$jenisPesan = '';

/*
|--------------------------------------------------------------------------
| MENGAMBIL ID PROMO DARI URL
|--------------------------------------------------------------------------
*/

$idPromo = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$idPromo || $idPromo <= 0) {
    header('Location: promo.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| MENGAMBIL DATA PROMO BERDASARKAN ID
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        id_promo,
        nama_promo,
        jenis_diskon,
        nilai_diskon,
        tanggal_mulai,
        tanggal_selesai
    FROM promo
    WHERE id_promo = :id_promo
");

$stmt->execute([
    ':id_promo' => $idPromo
]);

$promo = $stmt->fetch(PDO::FETCH_ASSOC);

// Jika promo tidak ditemukan
if (!$promo) {
    header('Location: promo.php?status=data_tidak_ditemukan');
    exit;
}

/*
|--------------------------------------------------------------------------
| PROSES UPDATE PROMO
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $namaPromo = trim($_POST['nama_promo'] ?? '');
    $jenisDiskon = $_POST['jenis_diskon'] ?? '';
    $nilaiDiskon = trim($_POST['nilai_diskon'] ?? '');
    $tanggalMulai = $_POST['tanggal_mulai'] ?? '';
    $tanggalSelesai = $_POST['tanggal_selesai'] ?? '';

    // Mempertahankan input jika validasi gagal
    $promo['nama_promo'] = $namaPromo;
    $promo['jenis_diskon'] = $jenisDiskon;
    $promo['nilai_diskon'] = $nilaiDiskon;
    $promo['tanggal_mulai'] = $tanggalMulai;
    $promo['tanggal_selesai'] = $tanggalSelesai;

    if (
        $namaPromo === '' ||
        strlen($namaPromo) > 100 ||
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

            // Query memperbarui data promo
            $stmt = $pdo->prepare("
                UPDATE promo
                SET
                    nama_promo = :nama_promo,
                    jenis_diskon = :jenis_diskon,
                    nilai_diskon = :nilai_diskon,
                    tanggal_mulai = :tanggal_mulai,
                    tanggal_selesai = :tanggal_selesai
                WHERE id_promo = :id_promo
            ");

            $stmt->execute([
                ':nama_promo' => $namaPromo,
                ':jenis_diskon' => $jenisDiskon,
                ':nilai_diskon' => $nilaiDiskon,
                ':tanggal_mulai' => $tanggalMulai,
                ':tanggal_selesai' => $tanggalSelesai,
                ':id_promo' => $idPromo
            ]);

            header('Location: promo.php?status=edit_berhasil');
            exit;

        } catch (PDOException $e) {

            error_log($e->getMessage());

            $pesan = 'Promo gagal diperbarui. Periksa kembali data yang dimasukkan.';
            $jenisPesan = 'error';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Promo - Teater Langka</title>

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

        .card {
            background: #FFFEEE;
            padding: 25px;
            border-radius: 14px;
            margin-bottom: 25px;
            box-shadow: 0 3px 10px rgba(112, 1, 67, 0.06);
            max-width: 850px;
        }

        .card h2 {
            color: #700143;
            font-size: 20px;
            margin-top: 0;
            margin-bottom: 22px;
        }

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

        .btn-batal {
            display: inline-block;
            background: #E5E5E5;
            color: #555;
            padding: 12px 22px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: bold;
            font-size: 14px;
            margin-left: 8px;
        }

        .btn-batal:hover {
            background: #D5D5D5;
        }

        .pesan {
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            max-width: 850px;
        }

        .error {
            background: #FCE4E4;
            color: #A12626;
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

        <h1>Edit Promo</h1>

        <p class="deskripsi">
            Perbarui informasi promo Teater Langka.
        </p>

        <?php if ($pesan !== ''): ?>

            <div class="pesan <?= htmlspecialchars($jenisPesan) ?>">
                <?= htmlspecialchars($pesan) ?>
            </div>

        <?php endif; ?>

        <div class="card">

            <h2>Form Edit Promo</h2>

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
                            value="<?= htmlspecialchars($promo['nama_promo']) ?>"
                            required
                        >

                    </div>

                    <div class="form-group">

                        <label>Jenis Diskon</label>

                        <select name="jenis_diskon" required>

                            <option value="">
                                -- Pilih Jenis Diskon --
                            </option>

                            <option
                                value="Persentase"
                                <?= $promo['jenis_diskon'] === 'Persentase' ? 'selected' : '' ?>
                            >
                                Persentase (%)
                            </option>

                            <option
                                value="Nominal"
                                <?= $promo['jenis_diskon'] === 'Nominal' ? 'selected' : '' ?>
                            >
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
                            value="<?= htmlspecialchars((string) $promo['nilai_diskon']) ?>"
                            required
                        >

                    </div>

                    <div class="form-group">

                        <label>Tanggal Mulai</label>

                        <input
                            type="date"
                            name="tanggal_mulai"
                            value="<?= htmlspecialchars($promo['tanggal_mulai']) ?>"
                            required
                        >

                    </div>

                    <div class="form-group">

                        <label>Tanggal Selesai</label>

                        <input
                            type="date"
                            name="tanggal_selesai"
                            value="<?= htmlspecialchars($promo['tanggal_selesai']) ?>"
                            required
                        >

                    </div>

                </div>

                <button type="submit" class="btn">
                    Simpan Perubahan
                </button>

                <a href="promo.php" class="btn-batal">
                    Batal
                </a>

            </form>

        </div>

    </main>

</div>

</body>
</html>
