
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

// Tolak POST dari role yang tidak berwenang
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    !$bolehKelolaTiket
) {
    http_response_code(403);
    exit('403 - Kamu tidak memiliki izin untuk mengelola tiket.');
}

// Inisialisasi pesan
$pesan = '';
$jenisPesan = '';

/*
|--------------------------------------------------------------------------
| PROSES TAMBAH TIKET
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $namaTiket = trim($_POST['nama_tiket'] ?? '');
    $jenisTiket = $_POST['jenis_tiket'] ?? '';
    $hargaDasar = $_POST['harga_dasar'] ?? '';
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $fasilitas = trim($_POST['fasilitas'] ?? '');
    $benefitKhusus = trim($_POST['benefit_khusus'] ?? '');

    $jenisValid = ['Reguler', 'VIP', 'VVIP'];

    // Validasi data
    if (
        $namaTiket === '' ||
        !in_array($jenisTiket, $jenisValid, true) ||
        $hargaDasar === '' ||
        !preg_match('/^[0-9]+$/', $hargaDasar) ||
        (int) $hargaDasar <= 0
    ) {

        $pesan = 'Periksa kembali nama, jenis, dan harga tiket.';
        $jenisPesan = 'error';

    } elseif ($fasilitas === '') {

        $pesan = 'Fasilitas wajib diisi.';
        $jenisPesan = 'error';

    } elseif (
        $jenisTiket === 'VVIP' &&
        $benefitKhusus === ''
    ) {

        $pesan = 'Benefit khusus wajib diisi untuk tiket VVIP.';
        $jenisPesan = 'error';

    } else {

        try {

            $pdo->beginTransaction();

            // Simpan data utama tiket
            $stmt = $pdo->prepare("
                INSERT INTO tiket
                    (nama_tiket, harga_dasar, deskripsi)
                VALUES
                    (:nama, :harga, :deskripsi)
                RETURNING id_tiket
            ");

            $stmt->execute([
                'nama' => $namaTiket,
                'harga' => $hargaDasar,
                'deskripsi' => $deskripsi !== '' ? $deskripsi : null
            ]);

            $idTiket = $stmt->fetchColumn();

            // Simpan berdasarkan jenis tiket
            if ($jenisTiket === 'Reguler') {

                $stmt = $pdo->prepare("
                    INSERT INTO tiket_reguler
                        (id_tiket, fasilitas)
                    VALUES
                        (:id, :fasilitas)
                ");

                $stmt->execute([
                    'id' => $idTiket,
                    'fasilitas' => $fasilitas
                ]);

            } elseif ($jenisTiket === 'VIP') {

                $stmt = $pdo->prepare("
                    INSERT INTO tiket_vip
                        (id_tiket, fasilitas)
                    VALUES
                        (:id, :fasilitas)
                ");

                $stmt->execute([
                    'id' => $idTiket,
                    'fasilitas' => $fasilitas
                ]);

            } else {

                $stmt = $pdo->prepare("
                    INSERT INTO tiket_vvip
                        (id_tiket, fasilitas, benefit_khusus)
                    VALUES
                        (:id, :fasilitas, :benefit)
                ");

                $stmt->execute([
                    'id' => $idTiket,
                    'fasilitas' => $fasilitas,
                    'benefit' => $benefitKhusus
                ]);
            }

            $pdo->commit();

            header('Location: tiket.php?status=tambah_berhasil');
            exit;

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Gagal menambahkan tiket: ' . $e->getMessage());

            $pesan = 'Terjadi kesalahan saat menambahkan tiket.';
            $jenisPesan = 'error';
        }
    }
}

/*
|--------------------------------------------------------------------------
| PESAN STATUS
|--------------------------------------------------------------------------
*/

if (isset($_GET['status'])) {

    if ($_GET['status'] === 'tambah_berhasil') {

        $pesan = 'Data tiket berhasil ditambahkan.';
        $jenisPesan = 'success';

    } elseif ($_GET['status'] === 'edit_berhasil') {

        $pesan = 'Data tiket berhasil diperbarui.';
        $jenisPesan = 'success';

    } elseif ($_GET['status'] === 'hapus_berhasil') {

        $pesan = 'Data tiket berhasil dihapus.';
        $jenisPesan = 'success';

    } elseif ($_GET['status'] === 'tiket_memiliki_batch') {

        $pesan = 'Tiket tidak dapat dihapus karena sudah memiliki batch.';
        $jenisPesan = 'error';

    } elseif ($_GET['status'] === 'tiket_digunakan') {

        $pesan = 'Tiket tidak dapat dihapus karena masih digunakan oleh data lain.';
        $jenisPesan = 'error';

    } elseif ($_GET['status'] === 'tiket_tidak_ditemukan') {

        $pesan = 'Data tiket tidak ditemukan.';
        $jenisPesan = 'error';

    } elseif ($_GET['status'] === 'hapus_gagal') {

        $pesan = 'Terjadi kesalahan saat menghapus tiket.';
        $jenisPesan = 'error';
    }
}

/*
|--------------------------------------------------------------------------
| MENGAMBIL DATA TIKET
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        t.id_tiket,
        t.nama_tiket,
        t.harga_dasar,
        t.deskripsi,
        CASE
            WHEN vvip.id_tiket IS NOT NULL THEN 'VVIP'
            WHEN vip.id_tiket IS NOT NULL THEN 'VIP'
            WHEN reguler.id_tiket IS NOT NULL THEN 'Reguler'
            ELSE 'Belum ditentukan'
        END AS jenis_tiket
    FROM tiket t
    LEFT JOIN tiket_reguler reguler
        ON t.id_tiket = reguler.id_tiket
    LEFT JOIN tiket_vip vip
        ON t.id_tiket = vip.id_tiket
    LEFT JOIN tiket_vvip vvip
        ON t.id_tiket = vvip.id_tiket
    ORDER BY t.id_tiket ASC
");

$dataTiket = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Data Tiket - Teater Langka</title>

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

        .sidebar a {
            display: block;
            padding: 12px 15px;
            margin-bottom: 7px;
            color: #FFFEEE;
            text-decoration: none;
            border-radius: 8px;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background: #CFD78C;
            color: #700143;
        }

        /* KONTEN UTAMA */

        .main-content {
            flex: 1;
            padding: 35px;
            min-width: 0;
        }

        .main-content h1 {
            font-size: 32px;
            margin-top: 0;
            margin-bottom: 10px;
        }

        .main-content h2 {
            margin-top: 0;
        }

        /* CARD FORM */

        .card {
            background: #FFFEEE;
            padding: 25px;
            border-radius: 14px;
            margin-bottom: 25px;
        }

        form label {
            display: block;
            font-weight: bold;
            margin-bottom: 7px;
        }

        form input,
        form select,
        form textarea {
            width: 100%;
            max-width: 500px;
            padding: 11px 13px;
            border: 1px solid #CFD78C;
            border-radius: 8px;
            font-size: 14px;
            font-family: Arial, sans-serif;
            background: #FFFEEE;
            color: #700143;
            margin-bottom: 18px;
        }

        form textarea {
            resize: vertical;
        }

        form button {
            background: #700143;
            color: #FFFEEE;
            border: none;
            padding: 12px 22px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: bold;
            transition: 0.2s;
        }

        form button:hover {
            background: #8A155C;
        }

        /* PESAN STATUS */

        .pesan {
            padding: 13px 16px;
            border-radius: 8px;
            margin: 20px 0;
            font-size: 14px;
            font-weight: bold;
        }

        .pesan.success {
            background: #E8F2D5;
            color: #386329;
            border: 1px solid #B9C477;
        }

        .pesan.error {
            background: #F8E2E9;
            color: #700143;
            border: 1px solid #D99AB8;
        }

        /* TABEL DATA TIKET */

        .table-container {
            width: 100%;
            overflow-x: auto;
            background: #FFFEEE;
            border-radius: 12px;
            margin-top: 25px;
        }

        table {
            width: 100%;
            min-width: 750px;
            border-collapse: collapse;
            background: #FFFEEE;
        }

        table th {
            background: #700143;
            color: #FFFEEE;
            padding: 15px;
            text-align: left;
            font-size: 14px;
        }

        table td {
            padding: 13px 15px;
            border-bottom: 1px solid #CFD78C;
            font-size: 14px;
        }

        table tbody tr:hover td {
            background: #F9F6BD;
        }

        /* TOMBOL AKSI */

        .aksi {
            display: flex;
            align-items: center;
            gap: 8px;
            white-space: nowrap;
        }

        .btn-edit,
        .btn-hapus {
            display: inline-block;
            padding: 8px 15px;
            border-radius: 7px;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
            text-align: center;
            transition: 0.2s;
        }

        .btn-edit {
            background: #CFD78C;
            color: #700143;
        }

        .btn-edit:hover {
            background: #B9C477;
        }

        .btn-hapus {
            background: #700143;
            color: #FFFEEE;
            border: none;
            cursor: pointer;
        }

        .btn-hapus:hover {
            background: #8A155C;
        }

        .info-readonly {
            background: #F9F6BD;
            border: 1px solid #CFD78C;
            padding: 14px 16px;
            border-radius: 8px;
            margin-bottom: 25px;
            font-size: 14px;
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

            .main-content h1 {
                font-size: 26px;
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
                class="<?= $menu === 'Data Tiket' ? 'active' : '' ?>"
            >
                <?= htmlspecialchars($menu) ?>
            </a>

        <?php endforeach; ?>

    </aside>

    <!-- KONTEN UTAMA -->

    <main class="main-content">

        <h1>Data Tiket</h1>

        <p>Halaman pengelolaan data tiket Teater Langka.</p>

        <!-- PESAN STATUS -->

        <?php if ($pesan !== ''): ?>

            <div class="pesan <?= htmlspecialchars($jenisPesan) ?>">
                <?= htmlspecialchars($pesan) ?>
            </div>

        <?php endif; ?>

        <?php if ($bolehKelolaTiket): ?>

            <!-- FORM TAMBAH TIKET -->

            <div class="card">

                <h2>Tambah Tiket</h2>

                <form method="POST" action="tiket.php">

                    <label>Nama Tiket</label>

                    <input
                        type="text"
                        name="nama_tiket"
                        placeholder="Contoh: Reguler Mahkota Terakhir"
                        required
                    >

                    <label>Jenis Tiket</label>

                    <select name="jenis_tiket" id="jenis_tiket" required>

                        <option value="">-- Pilih Jenis Tiket --</option>

                        <option value="Reguler">Reguler</option>

                        <option value="VIP">VIP</option>

                        <option value="VVIP">VVIP</option>

                    </select>

                    <label>Harga Dasar</label>

                    <input
                        type="number"
                        name="harga_dasar"
                        min="1"
                        step="1"
                        placeholder="Contoh: 10000"
                        required
                    >

                    <label>Deskripsi</label>

                    <textarea
                        name="deskripsi"
                        rows="3"
                        placeholder="Masukkan deskripsi tiket"
                    ></textarea>

                    <label>Fasilitas</label>

                    <input
                        type="text"
                        name="fasilitas"
                        id="fasilitas"
                        placeholder="Fasilitas akan terisi otomatis"
                        required
                    >

                    <div id="benefitKhusus" style="display: none;">

                        <label>Benefit Khusus</label>

                        <input
                            type="text"
                            name="benefit_khusus"
                            id="inputBenefit"
                            placeholder="Masukkan benefit khusus VVIP"
                        >

                    </div>

                    <button type="submit">
                        Simpan Tiket
                    </button>

                </form>

            </div>

            <!-- JAVASCRIPT FASILITAS OTOMATIS -->

            <script>

                const jenisTiket = document.getElementById('jenis_tiket');
                const fasilitas = document.getElementById('fasilitas');
                const benefitKhusus = document.getElementById('benefitKhusus');
                const inputBenefit = document.getElementById('inputBenefit');

                jenisTiket.addEventListener('change', function () {

                    if (this.value === 'Reguler') {

                        fasilitas.value = 'Akses pertunjukan';

                    } else if (this.value === 'VIP') {

                        fasilitas.value = 'Akses pertunjukan, kursi VIP';

                    } else if (this.value === 'VVIP') {

                        fasilitas.value = 'Akses pertunjukan, kursi VVIP';

                    } else {

                        fasilitas.value = '';

                    }

                    const isVVIP = this.value === 'VVIP';

                    benefitKhusus.style.display = isVVIP ? 'block' : 'none';

                    inputBenefit.required = isVVIP;

                    if (!isVVIP) {
                        inputBenefit.value = '';
                    }

                });

            </script>

        <?php else: ?>

            <div class="info-readonly">
                Kamu memiliki akses untuk melihat data tiket, tetapi tidak memiliki izin untuk menambah, mengubah, atau menghapus tiket.
            </div>

        <?php endif; ?>

        <!-- TABEL DATA TIKET -->

        <div class="table-container">

            <table>

                <thead>

                    <tr>
                        <th>ID</th>
                        <th>Nama Tiket</th>
                        <th>Jenis Tiket</th>
                        <th>Harga Dasar</th>
                        <th>Deskripsi</th>
                        <th>Aksi</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($dataTiket as $tiket): ?>

                        <tr>

                            <td>
                                <?= htmlspecialchars($tiket['id_tiket']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($tiket['nama_tiket']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($tiket['jenis_tiket']) ?>
                            </td>

                            <td>
                                Rp <?= number_format((float) $tiket['harga_dasar'], 0, ',', '.') ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($tiket['deskripsi'] ?? '-') ?>
                            </td>

                            <td>

                                <div class="aksi">

                                    <?php if ($bolehKelolaTiket): ?>

                                        <a
                                            href="edit_tiket.php?id=<?= (int) $tiket['id_tiket'] ?>"
                                            class="btn-edit"
                                        >
                                            Edit
                                        </a>

                                        <form
                                            method="POST"
                                            action="hapus_tiket.php"
                                            onsubmit="return confirm('Yakin ingin menghapus tiket ini?');"
                                            style="margin: 0;"
                                        >

                                            <input
                                                type="hidden"
                                                name="id_tiket"
                                                value="<?= (int) $tiket['id_tiket'] ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="btn-hapus"
                                            >
                                                Hapus
                                            </button>

                                        </form>

                                    <?php else: ?>

                                        -

                                    <?php endif; ?>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php if (count($dataTiket) === 0): ?>

                        <tr>

                            <td colspan="6" style="text-align: center;">
                                Belum ada data tiket.
                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </main>

</div>

</body>
</html>
