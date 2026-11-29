
<?php
require_once __DIR__ . '/../includes/auth.php';

cekAkses('Batch Tiket');

require_once __DIR__ . '/../config/database.php';

/*
|--------------------------------------------------------------------------
| HAK AKSES PENGELOLAAN BATCH
|--------------------------------------------------------------------------
*/

$bolehKelolaBatch = in_array(
    $_SESSION['jabatan'] ?? '',
    ['Admin', 'Supervisor'],
    true
);

// Tolak POST dari role yang tidak berwenang
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    !$bolehKelolaBatch
) {
    http_response_code(403);
    exit('403 - Kamu tidak memiliki izin untuk mengelola batch tiket.');
}

$pesan = '';
$jenisPesan = '';

/*
|--------------------------------------------------------------------------
| FUNGSI VALIDASI TANGGAL
|--------------------------------------------------------------------------
*/

function tanggalValid($tanggal)
{
    if (!is_string($tanggal)) {
        return false;
    }

    $date = DateTime::createFromFormat('!Y-m-d', $tanggal);

    return $date !== false &&
        $date->format('Y-m-d') === $tanggal;
}

/*
|--------------------------------------------------------------------------
| PROSES TAMBAH BATCH TIKET
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $idTiket = filter_input(
        INPUT_POST,
        'id_tiket',
        FILTER_VALIDATE_INT
    );

    $namaBatch = trim($_POST['nama_batch'] ?? '');
    $hargaJual = $_POST['harga_jual'] ?? '';
    $kuota = $_POST['kuota'] ?? '';
    $tanggalMulai = $_POST['tanggal_mulai'] ?? '';
    $tanggalSelesai = $_POST['tanggal_selesai'] ?? '';

    $hargaValid = is_string($hargaJual)
        && preg_match('/^[0-9]+$/', $hargaJual)
        && filter_var($hargaJual, FILTER_VALIDATE_INT) !== false
        && (int) $hargaJual > 0;

    $kuotaValid = is_string($kuota)
        && preg_match('/^[0-9]+$/', $kuota)
        && filter_var($kuota, FILTER_VALIDATE_INT) !== false
        && (int) $kuota > 0;

    if (
        !$idTiket ||
        $idTiket <= 0 ||
        !is_string($namaBatch) ||
        $namaBatch === '' ||
        mb_strlen($namaBatch) > 150 ||
        !$hargaValid ||
        !$kuotaValid ||
        !tanggalValid($tanggalMulai) ||
        !tanggalValid($tanggalSelesai)
    ) {

        $pesan = 'Periksa kembali seluruh data batch tiket. Pastikan nama batch maksimal 150 karakter dan harga serta kuota berupa angka positif yang valid.';
        $jenisPesan = 'error';

    } elseif ($tanggalSelesai < $tanggalMulai) {

        $pesan = 'Tanggal selesai tidak boleh sebelum tanggal mulai.';
        $jenisPesan = 'error';

    } else {

        try {

            $pdo->beginTransaction();

            /*
            |--------------------------------------------------------------------------
            | KUNCI TIKET INDUK
            |--------------------------------------------------------------------------
            | Mencegah proses tambah batch berjalan bersamaan dengan
            | proses penghapusan tiket induk.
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

            $tiket = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$tiket) {

                $pdo->rollBack();

                $pesan = 'Tiket yang dipilih tidak ditemukan.';
                $jenisPesan = 'error';

            } else {

                /*
                |--------------------------------------------------------------------------
                | TAMBAH BATCH
                |--------------------------------------------------------------------------
                */

                $stmt = $pdo->prepare("
                    INSERT INTO batch_tiket (
                        id_tiket,
                        nama_batch,
                        harga_jual,
                        kuota,
                        tanggal_mulai,
                        tanggal_selesai
                    ) VALUES (
                        :id_tiket,
                        :nama_batch,
                        :harga_jual,
                        :kuota,
                        :tanggal_mulai,
                        :tanggal_selesai
                    )
                ");

                $stmt->execute([
                    'id_tiket' => $idTiket,
                    'nama_batch' => $namaBatch,
                    'harga_jual' => $hargaJual,
                    'kuota' => $kuota,
                    'tanggal_mulai' => $tanggalMulai,
                    'tanggal_selesai' => $tanggalSelesai
                ]);

                $pdo->commit();

                header('Location: batch_tiket.php?status=tambah_berhasil');
                exit;
            }

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Gagal menambahkan batch tiket: ' . $e->getMessage());

            $pesan = 'Terjadi kesalahan saat menambahkan batch tiket.';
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

        $pesan = 'Batch tiket berhasil ditambahkan!';
        $jenisPesan = 'success';

    } elseif ($_GET['status'] === 'edit_berhasil') {

        $pesan = 'Batch tiket berhasil diperbarui!';
        $jenisPesan = 'success';

    } elseif ($_GET['status'] === 'hapus_berhasil') {

        $pesan = 'Batch tiket berhasil dihapus!';
        $jenisPesan = 'success';

    } elseif ($_GET['status'] === 'batch_digunakan') {

        $pesan = 'Batch tidak dapat dihapus karena sudah digunakan dalam transaksi.';
        $jenisPesan = 'error';

    } elseif ($_GET['status'] === 'batch_tidak_ditemukan') {

        $pesan = 'Batch tiket tidak ditemukan.';
        $jenisPesan = 'error';

    } elseif ($_GET['status'] === 'hapus_gagal') {

        $pesan = 'Terjadi kesalahan saat menghapus batch tiket.';
        $jenisPesan = 'error';
    }
}

/*
|--------------------------------------------------------------------------
| MENGAMBIL DAFTAR TIKET UNTUK FORM
|--------------------------------------------------------------------------
*/

$stmtTiket = $pdo->query("
    SELECT
        t.id_tiket,
        t.nama_tiket,
        t.harga_dasar,
        CASE
            WHEN vvip.id_tiket IS NOT NULL THEN 'VVIP'
            WHEN vip.id_tiket IS NOT NULL THEN 'VIP'
            WHEN reguler.id_tiket IS NOT NULL THEN 'Reguler'
            ELSE 'Tidak diketahui'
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

$daftarTiket = $stmtTiket->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| MENGAMBIL SELURUH BATCH TIKET
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        b.id_batch,
        b.id_tiket,
        b.nama_batch,
        b.harga_jual,
        b.kuota,
        b.tanggal_mulai,
        b.tanggal_selesai,
        t.nama_tiket,
        CASE
            WHEN vvip.id_tiket IS NOT NULL THEN 'VVIP'
            WHEN vip.id_tiket IS NOT NULL THEN 'VIP'
            WHEN reguler.id_tiket IS NOT NULL THEN 'Reguler'
            ELSE 'Tidak diketahui'
        END AS jenis_tiket
    FROM batch_tiket b
    INNER JOIN tiket t
        ON b.id_tiket = t.id_tiket
    LEFT JOIN tiket_reguler reguler
        ON t.id_tiket = reguler.id_tiket
    LEFT JOIN tiket_vip vip
        ON t.id_tiket = vip.id_tiket
    LEFT JOIN tiket_vvip vvip
        ON t.id_tiket = vvip.id_tiket
    ORDER BY b.id_batch ASC
");

$daftarBatch = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Batch Tiket - Teater Langka</title>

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

        .main-content {
            flex: 1;
            min-width: 0;
            padding: 35px;
        }

        h1 {
            margin-top: 0;
            font-size: 32px;
        }

        .card {
            background: #FFFEEE;
            padding: 25px;
            border-radius: 14px;
            margin-bottom: 25px;
            box-shadow: 0 3px 10px rgba(112, 1, 67, 0.06);
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0 20px;
        }

        .form-group {
            min-width: 0;
        }

        form label {
            display: block;
            font-weight: bold;
            margin-bottom: 7px;
        }

        form input,
        form select {
            width: 100%;
            padding: 11px 13px;
            border: 1px solid #CFD78C;
            border-radius: 8px;
            font-size: 14px;
            font-family: Arial, sans-serif;
            background: #FFFEEE;
            color: #700143;
            margin-bottom: 18px;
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
            text-decoration: none;
        }

        .btn:hover {
            background: #8A155C;
        }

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

        .table-container {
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

        .kosong {
            text-align: center;
            padding: 25px;
        }

        .aksi {
            display: flex;
            gap: 7px;
            align-items: center;
        }

        .aksi form {
            margin: 0;
        }

        .btn-edit,
        .btn-hapus {
            display: inline-block;
            padding: 8px 12px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 12px;
            font-weight: bold;
            border: none;
            cursor: pointer;
        }

        .btn-edit {
            background: #CFD78C;
            color: #700143;
        }

        .btn-edit:hover {
            background: #BBC66C;
        }

        .btn-hapus {
            background: #700143;
            color: #FFFEEE;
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
                class="<?= $menu === 'Batch Tiket' ? 'active' : '' ?>"
            >
                <?= htmlspecialchars($menu) ?>
            </a>

        <?php endforeach; ?>

    </aside>

    <main class="main-content">

        <h1>Batch Tiket</h1>
        <p>Kelola batch penjualan tiket Teater Langka.</p>

        <?php if ($pesan !== ''): ?>

            <div class="pesan <?= htmlspecialchars($jenisPesan) ?>">
                <?= htmlspecialchars($pesan) ?>
            </div>

        <?php endif; ?>

        <?php if ($bolehKelolaBatch): ?>

            <div class="card">

                <h2>Tambah Batch Tiket</h2>

                <form method="POST" action="batch_tiket.php">

                    <div class="form-grid">

                        <div class="form-group">

                            <label>Pilih Tiket</label>

                            <select name="id_tiket" required>

                                <option value="">-- Pilih Tiket --</option>

                                <?php foreach ($daftarTiket as $tiket): ?>

                                    <option
                                        value="<?= (int) $tiket['id_tiket'] ?>"
                                        <?= (string) ($_POST['id_tiket'] ?? '') === (string) $tiket['id_tiket'] ? 'selected' : '' ?>
                                    >
                                        <?= htmlspecialchars(
                                            $tiket['nama_tiket'] . ' - ' .
                                            $tiket['jenis_tiket']
                                        ) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="form-group">

                            <label>Nama Batch</label>

                            <input
                                type="text"
                                name="nama_batch"
                                maxlength="150"
                                placeholder="Contoh: Early Bird"
                                value="<?= htmlspecialchars($_POST['nama_batch'] ?? '') ?>"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label>Harga Jual (Rp)</label>

                            <input
                                type="number"
                                name="harga_jual"
                                min="1"
                                step="1"
                                placeholder="Contoh: 150000"
                                value="<?= htmlspecialchars($_POST['harga_jual'] ?? '') ?>"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label>Kuota Tiket</label>

                            <input
                                type="number"
                                name="kuota"
                                min="1"
                                step="1"
                                placeholder="Contoh: 100"
                                value="<?= htmlspecialchars($_POST['kuota'] ?? '') ?>"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label>Tanggal Mulai</label>

                            <input
                                type="date"
                                name="tanggal_mulai"
                                value="<?= htmlspecialchars($_POST['tanggal_mulai'] ?? '') ?>"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label>Tanggal Selesai</label>

                            <input
                                type="date"
                                name="tanggal_selesai"
                                value="<?= htmlspecialchars($_POST['tanggal_selesai'] ?? '') ?>"
                                required
                            >

                        </div>

                    </div>

                    <button type="submit" class="btn">
                        Tambah Batch
                    </button>

                </form>

            </div>

        <?php else: ?>

            <div class="info-readonly">
                Kamu memiliki akses untuk melihat daftar batch tiket,
                tetapi tidak memiliki izin untuk menambah, mengubah,
                atau menghapus batch tiket.
            </div>

        <?php endif; ?>

        <div class="card">

            <h2>Daftar Batch Tiket</h2>

            <div class="table-container">

                <table>

                    <thead>

                        <tr>
                            <th>ID</th>
                            <th>Nama Batch</th>
                            <th>Nama Tiket</th>
                            <th>Jenis</th>
                            <th>Harga Jual</th>
                            <th>Kuota</th>
                            <th>Tanggal Mulai</th>
                            <th>Tanggal Selesai</th>
                            <th>Aksi</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (count($daftarBatch) > 0): ?>

                            <?php foreach ($daftarBatch as $batch): ?>

                                <tr>

                                    <td>
                                        <?= (int) $batch['id_batch'] ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($batch['nama_batch']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($batch['nama_tiket']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($batch['jenis_tiket']) ?>
                                    </td>

                                    <td>
                                        Rp <?= number_format((float) $batch['harga_jual'], 0, ',', '.') ?>
                                    </td>

                                    <td>
                                        <?= number_format((int) $batch['kuota'], 0, ',', '.') ?>
                                    </td>

                                    <td>
                                        <?= date('d-m-Y', strtotime($batch['tanggal_mulai'])) ?>
                                    </td>

                                    <td>
                                        <?= date('d-m-Y', strtotime($batch['tanggal_selesai'])) ?>
                                    </td>

                                    <td>

                                        <div class="aksi">

                                            <?php if ($bolehKelolaBatch): ?>

                                                <a
                                                    href="edit_batch_tiket.php?id=<?= (int) $batch['id_batch'] ?>"
                                                    class="btn-edit"
                                                >
                                                    Edit
                                                </a>

                                                <form
                                                    method="POST"
                                                    action="hapus_batch_tiket.php"
                                                    onsubmit="return confirm('Yakin ingin menghapus batch tiket ini?');"
                                                >

                                                    <input
                                                        type="hidden"
                                                        name="id_batch"
                                                        value="<?= (int) $batch['id_batch'] ?>"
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

                        <?php else: ?>

                            <tr>
                                <td colspan="9" class="kosong">
                                    Belum ada batch tiket.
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
