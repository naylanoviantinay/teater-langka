<?php
require_once __DIR__ . '/../includes/auth.php';

cekAkses('Batch Tiket');

require_once __DIR__ . '/../config/database.php';

/*
|--------------------------------------------------------------------------
| HAK AKSES EDIT BATCH
|--------------------------------------------------------------------------
*/

$bolehEditBatch = in_array(
    $_SESSION['jabatan'] ?? '',
    ['Admin', 'Supervisor'],
    true
);

if (!$bolehEditBatch) {
    http_response_code(403);
    exit('403 - Hanya Admin dan Supervisor yang dapat mengedit batch tiket.');
}

$pesan = '';
$jenisPesan = '';

$idBatch = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$idBatch || $idBatch <= 0) {
    header('Location: batch_tiket.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| FUNGSI VALIDASI TANGGAL
|--------------------------------------------------------------------------
*/

function tanggalValid($tanggal)
{
    if (!is_string($tanggal) || $tanggal === '') {
        return false;
    }

    $date = DateTime::createFromFormat('!Y-m-d', $tanggal);

    return $date !== false &&
        $date->format('Y-m-d') === $tanggal;
}

/*
|--------------------------------------------------------------------------
| FORMAT HARGA UNTUK INPUT NUMBER
|--------------------------------------------------------------------------
*/

function formatHargaBatchInput($harga)
{
    if (!is_string($harga) && !is_numeric($harga)) {
        return '';
    }

    $harga = str_replace(',', '.', (string) $harga);

    if (!is_numeric($harga)) {
        return '';
    }

    $nilai = (float) $harga;

    if (
        $nilai <= 0 ||
        floor($nilai) != $nilai ||
        $nilai > PHP_INT_MAX
    ) {
        return '';
    }

    return (string) (int) $nilai;
}

/*
|--------------------------------------------------------------------------
| MENGAMBIL DATA BATCH
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        b.*,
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
    WHERE b.id_batch = :id
");

$stmt->execute([
    'id' => $idBatch
]);

$batch = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$batch) {
    header('Location: batch_tiket.php?status=batch_tidak_ditemukan');
    exit;
}

/*
|--------------------------------------------------------------------------
| FORMAT HARGA DARI DATABASE
|--------------------------------------------------------------------------
*/

$batch['harga_jual'] = formatHargaBatchInput(
    $batch['harga_jual']
);

if ($batch['harga_jual'] === '') {
    http_response_code(500);
    exit('Format harga batch di database tidak valid.');
}

/*
|--------------------------------------------------------------------------
| MENGAMBIL DAFTAR TIKET
|--------------------------------------------------------------------------
*/

$stmtTiket = $pdo->query("
    SELECT
        t.id_tiket,
        t.nama_tiket,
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
| PROSES UPDATE BATCH
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $idTiketInput = $_POST['id_tiket'] ?? '';
    $namaBatchInput = $_POST['nama_batch'] ?? '';
    $hargaJualInput = $_POST['harga_jual'] ?? '';
    $kuotaInput = $_POST['kuota'] ?? '';
    $tanggalMulaiInput = $_POST['tanggal_mulai'] ?? '';
    $tanggalSelesaiInput = $_POST['tanggal_selesai'] ?? '';

    /*
    |--------------------------------------------------------------------------
    | VALIDASI TIPE INPUT
    |--------------------------------------------------------------------------
    */

    if (
        !is_string($idTiketInput) ||
        !is_string($namaBatchInput) ||
        !is_string($hargaJualInput) ||
        !is_string($kuotaInput) ||
        !is_string($tanggalMulaiInput) ||
        !is_string($tanggalSelesaiInput)
    ) {

        $pesan = 'Format data yang dikirim tidak valid.';
        $jenisPesan = 'error';

    } else {

        $idTiket = filter_var(
            $idTiketInput,
            FILTER_VALIDATE_INT
        );

        $namaBatch = trim($namaBatchInput);
        $hargaJual = $hargaJualInput;
        $kuota = $kuotaInput;
        $tanggalMulai = $tanggalMulaiInput;
        $tanggalSelesai = $tanggalSelesaiInput;

        /*
        |--------------------------------------------------------------------------
        | VALIDASI ANGKA
        |--------------------------------------------------------------------------
        */

        $hargaValid =
            preg_match('/^[0-9]+$/', $hargaJual) &&
            filter_var(
                $hargaJual,
                FILTER_VALIDATE_INT
            ) !== false &&
            (int) $hargaJual > 0;

        $kuotaValid =
            preg_match('/^[0-9]+$/', $kuota) &&
            filter_var(
                $kuota,
                FILTER_VALIDATE_INT
            ) !== false &&
            (int) $kuota > 0;

        /*
        |--------------------------------------------------------------------------
        | VALIDASI INPUT UTAMA
        |--------------------------------------------------------------------------
        */

        if (
            !$idTiket ||
            $idTiket <= 0 ||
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
                | ID TIKET LAMA
                |--------------------------------------------------------------------------
                */

                $idTiketLama = (int) $batch['id_tiket'];

                /*
                |--------------------------------------------------------------------------
                | LOCK TIKET INDUK
                |--------------------------------------------------------------------------
                | Urutkan ID untuk mengurangi risiko deadlock ketika
                | dua tiket induk perlu dikunci.
                */

                $daftarIdTiket = array_unique([
                    $idTiketLama,
                    (int) $idTiket
                ]);

                sort($daftarIdTiket, SORT_NUMERIC);

                foreach ($daftarIdTiket as $id) {

                    $stmtLockTiket = $pdo->prepare("
                        SELECT id_tiket
                        FROM tiket
                        WHERE id_tiket = :id
                        FOR UPDATE
                    ");

                    $stmtLockTiket->execute([
                        'id' => $id
                    ]);

                    if (!$stmtLockTiket->fetch(PDO::FETCH_ASSOC)) {
                        throw new RuntimeException(
                            'Tiket yang dipilih tidak ditemukan.'
                        );
                    }
                }

                /*
                |--------------------------------------------------------------------------
                | LOCK BATCH
                |--------------------------------------------------------------------------
                */

                $stmtLockBatch = $pdo->prepare("
                    SELECT
                        id_batch,
                        id_tiket
                    FROM batch_tiket
                    WHERE id_batch = :id
                    FOR UPDATE
                ");

                $stmtLockBatch->execute([
                    'id' => $idBatch
                ]);

                $batchTerkunci = $stmtLockBatch->fetch(PDO::FETCH_ASSOC);

                if (!$batchTerkunci) {
                    throw new RuntimeException(
                        'Batch tiket tidak ditemukan.'
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | MEMASTIKAN DATA BATCH TIDAK BERUBAH
                |--------------------------------------------------------------------------
                */

                if (
                    (int) $batchTerkunci['id_tiket'] !== $idTiketLama
                ) {
                    throw new RuntimeException(
                        'Data batch telah berubah. Silakan muat ulang halaman.'
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | MEMERIKSA RIWAYAT PENJUALAN
                |--------------------------------------------------------------------------
                */

                $stmtRiwayat = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM detail_penjualan
                    WHERE id_batch = :id_batch
                ");

                $stmtRiwayat->execute([
                    'id_batch' => $idBatch
                ]);

                $jumlahRiwayat = (int) $stmtRiwayat->fetchColumn();

                if (
                    $jumlahRiwayat > 0 &&
                    $idTiket !== $idTiketLama
                ) {
                    throw new RuntimeException(
                        'Batch tidak dapat dipindahkan ke tiket lain karena sudah memiliki riwayat transaksi.'
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | MEMERIKSA JUMLAH TIKET TERJUAL
                |--------------------------------------------------------------------------
                */

                $stmtTerjual = $pdo->prepare("
                    SELECT COALESCE(SUM(d.jumlah_tiket), 0)
                    FROM detail_penjualan d
                    INNER JOIN transaksi_penjualan tp
                        ON d.id_transaksi = tp.id_transaksi
                    WHERE d.id_batch = :id_batch
                      AND tp.status_transaksi <> 'Dibatalkan'
                ");

                $stmtTerjual->execute([
                    'id_batch' => $idBatch
                ]);

                $jumlahTerjual = (int) $stmtTerjual->fetchColumn();

                if ((int) $kuota < $jumlahTerjual) {
                    throw new RuntimeException(
                        'Kuota baru tidak boleh lebih kecil dari jumlah tiket yang sudah terjual.'
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | UPDATE DATA BATCH
                |--------------------------------------------------------------------------
                */

                $stmtUpdate = $pdo->prepare("
                    UPDATE batch_tiket
                    SET
                        id_tiket = :id_tiket,
                        nama_batch = :nama_batch,
                        harga_jual = :harga_jual,
                        kuota = :kuota,
                        tanggal_mulai = :tanggal_mulai,
                        tanggal_selesai = :tanggal_selesai
                    WHERE id_batch = :id_batch
                ");

                $stmtUpdate->execute([
                    'id_tiket' => $idTiket,
                    'nama_batch' => $namaBatch,
                    'harga_jual' => $hargaJual,
                    'kuota' => $kuota,
                    'tanggal_mulai' => $tanggalMulai,
                    'tanggal_selesai' => $tanggalSelesai,
                    'id_batch' => $idBatch
                ]);

                $pdo->commit();

                header('Location: batch_tiket.php?status=edit_berhasil');
                exit;

            } catch (RuntimeException $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $pesan = $e->getMessage();
                $jenisPesan = 'error';

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log(
                    'Edit batch tiket error: ' . $e->getMessage()
                );

                $pesan = 'Batch gagal diperbarui. Terjadi kesalahan pada database.';
                $jenisPesan = 'error';
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | MEMPERTAHANKAN INPUT JIKA GAGAL
    |--------------------------------------------------------------------------
    */

    if (
        isset($namaBatchInput) &&
        is_string($namaBatchInput)
    ) {
        $batch['nama_batch'] = trim($namaBatchInput);
    }

    if (
        isset($hargaJualInput) &&
        is_string($hargaJualInput)
    ) {
        $batch['harga_jual'] = $hargaJualInput;
    }

    if (
        isset($kuotaInput) &&
        is_string($kuotaInput)
    ) {
        $batch['kuota'] = $kuotaInput;
    }

    if (
        isset($tanggalMulaiInput) &&
        is_string($tanggalMulaiInput)
    ) {
        $batch['tanggal_mulai'] = $tanggalMulaiInput;
    }

    if (
        isset($tanggalSelesaiInput) &&
        is_string($tanggalSelesaiInput)
    ) {
        $batch['tanggal_selesai'] = $tanggalSelesaiInput;
    }

    // Hanya pertahankan ID tiket jika input valid.
    if (
        isset($idTiket) &&
        $idTiket !== false &&
        $idTiket > 0
    ) {
        $batch['id_tiket'] = $idTiket;
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Batch Tiket - Teater Langka</title>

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

        .card {
            background: #FFFEEE;
            padding: 25px;
            border-radius: 14px;
            margin-bottom: 25px;
        }

        h1 {
            margin-top: 0;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0 20px;
        }

        .form-group {
            min-width: 0;
        }

        label {
            display: block;
            font-weight: bold;
            margin-bottom: 7px;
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

        .kembali {
            display: inline-block;
            margin-left: 12px;
            color: #700143;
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
                href="<?= htmlspecialchars($link, ENT_QUOTES, 'UTF-8') ?>"
                class="<?= $menu === 'Batch Tiket' ? 'active' : '' ?>"
            >
                <?= htmlspecialchars($menu, ENT_QUOTES, 'UTF-8') ?>
            </a>

        <?php endforeach; ?>

    </aside>

    <main class="main-content">

        <h1>Edit Batch Tiket</h1>

        <p>Ubah informasi batch penjualan tiket.</p>

        <?php if ($pesan !== ''): ?>

            <div class="pesan <?= htmlspecialchars($jenisPesan, ENT_QUOTES, 'UTF-8') ?>">
                <?= htmlspecialchars($pesan, ENT_QUOTES, 'UTF-8') ?>
            </div>

        <?php endif; ?>

        <div class="card">

            <h2>Form Edit Batch</h2>

            <form
                method="POST"
                action="edit_batch_tiket.php?id=<?= (int) $idBatch ?>"
            >

                <div class="form-grid">

                    <div class="form-group">

                        <label>Pilih Tiket</label>

                        <select name="id_tiket" required>

                            <option value="">
                                -- Pilih Tiket --
                            </option>

                            <?php foreach ($daftarTiket as $tiket): ?>

                                <option
                                    value="<?= (int) $tiket['id_tiket'] ?>"
                                    <?= (string) $batch['id_tiket'] === (string) $tiket['id_tiket'] ? 'selected' : '' ?>
                                >

                                    <?= htmlspecialchars(
                                        $tiket['nama_tiket'] . ' - ' . $tiket['jenis_tiket'],
                                        ENT_QUOTES,
                                        'UTF-8'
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
                            value="<?= htmlspecialchars($batch['nama_batch'], ENT_QUOTES, 'UTF-8') ?>"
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
                            value="<?= htmlspecialchars($batch['harga_jual'], ENT_QUOTES, 'UTF-8') ?>"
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
                            value="<?= htmlspecialchars((string) $batch['kuota']) ?>"
                            required
                        >

                    </div>

                    <div class="form-group">

                        <label>Tanggal Mulai</label>

                        <input
                            type="date"
                            name="tanggal_mulai"
                            value="<?= htmlspecialchars($batch['tanggal_mulai'], ENT_QUOTES, 'UTF-8') ?>"
                            required
                        >

                    </div>

                    <div class="form-group">

                        <label>Tanggal Selesai</label>

                        <input
                            type="date"
                            name="tanggal_selesai"
                            value="<?= htmlspecialchars($batch['tanggal_selesai'], ENT_QUOTES, 'UTF-8') ?>"
                            required
                        >

                    </div>

                </div>

                <button type="submit" class="btn">
                    Simpan Perubahan
                </button>

                <a href="batch_tiket.php" class="kembali">
                    Batal
                </a>

            </form>

        </div>

    </main>

</div>

</body>
</html>