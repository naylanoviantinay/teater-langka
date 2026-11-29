
<?php
require_once __DIR__ . '/../includes/auth.php';

cekAkses('Data Tiket');

require_once __DIR__ . '/../config/database.php';

/*
|--------------------------------------------------------------------------
| HAK AKSES EDIT TIKET
|--------------------------------------------------------------------------
*/

$bolehEditTiket = in_array(
    $_SESSION['jabatan'] ?? '',
    ['Admin', 'Supervisor'],
    true
);

if (!$bolehEditTiket) {
    http_response_code(403);
    exit('403 - Kamu tidak memiliki izin untuk mengubah data tiket.');
}

$pesan = '';
$jenisPesan = '';

/*
|--------------------------------------------------------------------------
| VALIDASI ID TIKET
|--------------------------------------------------------------------------
*/

$idTiket = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$idTiket || $idTiket <= 0) {
    header('Location: tiket.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| FUNGSI FORMAT HARGA UNTUK INPUT
|--------------------------------------------------------------------------
*/

function formatHargaInput($harga)
{
    if (!is_numeric($harga)) {
        return '';
    }

    $hargaFloat = (float) $harga;

    if (
        $hargaFloat <= 0 ||
        floor($hargaFloat) != $hargaFloat ||
        $hargaFloat > PHP_INT_MAX
    ) {
        return '';
    }

    return (string) (int) $hargaFloat;
}

/*
|--------------------------------------------------------------------------
| MENGAMBIL DATA TIKET
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        t.id_tiket,
        t.nama_tiket,
        t.harga_dasar,
        t.deskripsi,
        CASE
            WHEN vvip.id_tiket IS NOT NULL THEN 'VVIP'
            WHEN vip.id_tiket IS NOT NULL THEN 'VIP'
            WHEN reguler.id_tiket IS NOT NULL THEN 'Reguler'
            ELSE ''
        END AS jenis_tiket,
        COALESCE(
            vvip.fasilitas,
            vip.fasilitas,
            reguler.fasilitas
        ) AS fasilitas,
        vvip.benefit_khusus
    FROM tiket t
    LEFT JOIN tiket_reguler reguler
        ON t.id_tiket = reguler.id_tiket
    LEFT JOIN tiket_vip vip
        ON t.id_tiket = vip.id_tiket
    LEFT JOIN tiket_vvip vvip
        ON t.id_tiket = vvip.id_tiket
    WHERE t.id_tiket = :id
");

$stmt->execute(['id' => $idTiket]);

$tiket = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$tiket) {
    header('Location: tiket.php?status=tiket_tidak_ditemukan');
    exit;
}

/*
|--------------------------------------------------------------------------
| FORMAT HARGA DARI DATABASE
|--------------------------------------------------------------------------
*/

$tiket['harga_dasar'] = formatHargaInput($tiket['harga_dasar']);

if ($tiket['harga_dasar'] === '') {
    http_response_code(500);
    exit('Format harga tiket di database tidak valid.');
}

/*
|--------------------------------------------------------------------------
| CEK BATCH TIKET
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM batch_tiket
    WHERE id_tiket = :id
");

$stmt->execute(['id' => $idTiket]);

$memilikiBatch = (int) $stmt->fetchColumn() > 0;

/*
|--------------------------------------------------------------------------
| PROSES EDIT TIKET
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $namaTiket = $_POST['nama_tiket'] ?? '';
    $jenisTiket = $_POST['jenis_tiket'] ?? '';
    $hargaDasar = $_POST['harga_dasar'] ?? '';
    $deskripsi = $_POST['deskripsi'] ?? '';
    $fasilitas = $_POST['fasilitas'] ?? '';
    $benefitKhusus = $_POST['benefit_khusus'] ?? '';

    /*
    |--------------------------------------------------------------------------
    | VALIDASI TIPE INPUT
    |--------------------------------------------------------------------------
    */

    if (
        !is_string($namaTiket) ||
        !is_string($jenisTiket) ||
        !is_string($hargaDasar) ||
        !is_string($deskripsi) ||
        !is_string($fasilitas) ||
        !is_string($benefitKhusus)
    ) {

        $pesan = 'Format data yang dikirim tidak valid.';
        $jenisPesan = 'error';

        $namaTiket = '';
        $jenisTiket = '';
        $hargaDasar = '';
        $deskripsi = '';
        $fasilitas = '';
        $benefitKhusus = '';

    } else {

        $namaTiket = trim($namaTiket);
        $jenisTiket = trim($jenisTiket);
        $hargaDasar = trim($hargaDasar);
        $deskripsi = trim($deskripsi);
        $fasilitas = trim($fasilitas);
        $benefitKhusus = trim($benefitKhusus);

        $jenisValid = ['Reguler', 'VIP', 'VVIP'];

        /*
        |--------------------------------------------------------------------------
        | VALIDASI INPUT
        |--------------------------------------------------------------------------
        */

        if (
            $namaTiket === '' ||
            !in_array($jenisTiket, $jenisValid, true) ||
            $hargaDasar === '' ||
            !preg_match('/^[0-9]+$/', $hargaDasar) ||
            (float) $hargaDasar <= 0 ||
            (float) $hargaDasar > PHP_INT_MAX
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

        } elseif (
            $memilikiBatch &&
            $jenisTiket !== $tiket['jenis_tiket']
        ) {

            $pesan = 'Jenis tiket tidak dapat diubah karena tiket sudah memiliki batch.';
            $jenisPesan = 'error';

        } else {

            try {

                $pdo->beginTransaction();

                /*
                |--------------------------------------------------------------------------
                | KUNCI DATA TIKET
                |--------------------------------------------------------------------------
                */

                $stmt = $pdo->prepare("
                    SELECT id_tiket
                    FROM tiket
                    WHERE id_tiket = :id
                    FOR UPDATE
                ");

                $stmt->execute(['id' => $idTiket]);

                if (!$stmt->fetch()) {
                    throw new RuntimeException(
                        'Data tiket tidak ditemukan.'
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | CEK ULANG BATCH DI DALAM TRANSAKSI
                |--------------------------------------------------------------------------
                */

                $stmt = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM batch_tiket
                    WHERE id_tiket = :id
                ");

                $stmt->execute(['id' => $idTiket]);

                $memilikiBatchSekarang = (int) $stmt->fetchColumn() > 0;

                /*
                |--------------------------------------------------------------------------
                | VALIDASI ULANG JENIS TIKET
                |--------------------------------------------------------------------------
                */

                if (
                    $memilikiBatchSekarang &&
                    $jenisTiket !== $tiket['jenis_tiket']
                ) {
                    throw new RuntimeException(
                        'Jenis tiket tidak dapat diubah karena tiket sudah memiliki batch.'
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | PERBARUI DATA UTAMA TIKET
                |--------------------------------------------------------------------------
                */

                $stmt = $pdo->prepare("
                    UPDATE tiket
                    SET
                        nama_tiket = :nama,
                        harga_dasar = :harga,
                        deskripsi = :deskripsi
                    WHERE id_tiket = :id
                ");

                $stmt->execute([
                    'nama' => $namaTiket,
                    'harga' => $hargaDasar,
                    'deskripsi' => $deskripsi !== '' ? $deskripsi : null,
                    'id' => $idTiket
                ]);

                /*
                |--------------------------------------------------------------------------
                | PERBARUI DATA JENIS TIKET
                |--------------------------------------------------------------------------
                */

                if (!$memilikiBatchSekarang) {

                    $stmt = $pdo->prepare("
                        DELETE FROM tiket_reguler
                        WHERE id_tiket = :id
                    ");

                    $stmt->execute(['id' => $idTiket]);

                    $stmt = $pdo->prepare("
                        DELETE FROM tiket_vip
                        WHERE id_tiket = :id
                    ");

                    $stmt->execute(['id' => $idTiket]);

                    $stmt = $pdo->prepare("
                        DELETE FROM tiket_vvip
                        WHERE id_tiket = :id
                    ");

                    $stmt->execute(['id' => $idTiket]);

                    /*
                    |--------------------------------------------------------------------------
                    | SIMPAN SUBTYPE BARU
                    |--------------------------------------------------------------------------
                    */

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

                } else {

                    /*
                    |--------------------------------------------------------------------------
                    | TIKET SUDAH MEMILIKI BATCH
                    | JENIS TIKET TIDAK BOLEH DIUBAH
                    |--------------------------------------------------------------------------
                    */

                    if ($jenisTiket === 'Reguler') {

                        $stmt = $pdo->prepare("
                            UPDATE tiket_reguler
                            SET fasilitas = :fasilitas
                            WHERE id_tiket = :id
                        ");

                        $stmt->execute([
                            'id' => $idTiket,
                            'fasilitas' => $fasilitas
                        ]);

                    } elseif ($jenisTiket === 'VIP') {

                        $stmt = $pdo->prepare("
                            UPDATE tiket_vip
                            SET fasilitas = :fasilitas
                            WHERE id_tiket = :id
                        ");

                        $stmt->execute([
                            'id' => $idTiket,
                            'fasilitas' => $fasilitas
                        ]);

                    } else {

                        $stmt = $pdo->prepare("
                            UPDATE tiket_vvip
                            SET
                                fasilitas = :fasilitas,
                                benefit_khusus = :benefit
                            WHERE id_tiket = :id
                        ");

                        $stmt->execute([
                            'id' => $idTiket,
                            'fasilitas' => $fasilitas,
                            'benefit' => $benefitKhusus
                        ]);
                    }
                }

                /*
                |--------------------------------------------------------------------------
                | SIMPAN PERUBAHAN
                |--------------------------------------------------------------------------
                */

                $pdo->commit();

                header('Location: tiket.php?status=edit_berhasil');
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
                    'Gagal mengubah tiket: ' . $e->getMessage()
                );

                $pesan = 'Terjadi kesalahan saat mengubah data tiket.';
                $jenisPesan = 'error';
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | MEMPERTAHANKAN INPUT JIKA GAGAL
    |--------------------------------------------------------------------------
    */

    $tiket['nama_tiket'] = $namaTiket;
    $tiket['jenis_tiket'] = $jenisTiket;
    $tiket['harga_dasar'] = $hargaDasar;
    $tiket['deskripsi'] = $deskripsi;
    $tiket['fasilitas'] = $fasilitas;
    $tiket['benefit_khusus'] = $benefitKhusus;
}

/*
|--------------------------------------------------------------------------
| MEMPERBARUI STATUS BATCH UNTUK TAMPILAN
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM batch_tiket
    WHERE id_tiket = :id
");

$stmt->execute(['id' => $idTiket]);

$memilikiBatch = (int) $stmt->fetchColumn() > 0;

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Tiket - Teater Langka</title>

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
            padding: 35px;
            min-width: 0;
        }

        .card {
            background: #FFFEEE;
            padding: 25px;
            border-radius: 14px;
            margin-bottom: 25px;
        }

        h1 {
            font-size: 32px;
            margin-top: 0;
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

        button {
            background: #700143;
            color: #FFFEEE;
            border: none;
            padding: 12px 22px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: bold;
        }

        button:hover {
            background: #8A155C;
        }

        .kembali {
            display: inline-block;
            margin-left: 10px;
            color: #700143;
        }

        .pesan {
            padding: 13px 16px;
            border-radius: 8px;
            margin: 20px 0;
            font-size: 14px;
            font-weight: bold;
        }

        .pesan.error {
            background: #F8E2E9;
            color: #700143;
            border: 1px solid #D99AB8;
        }

        .info {
            background: #F9F6BD;
            border: 1px solid #CFD78C;
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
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
                class="<?= $menu === 'Data Tiket' ? 'active' : '' ?>"
            >
                <?= htmlspecialchars($menu, ENT_QUOTES, 'UTF-8') ?>
            </a>

        <?php endforeach; ?>

    </aside>

    <main class="main-content">

        <h1>Edit Data Tiket</h1>

        <p>Ubah informasi tiket Teater Langka.</p>

        <?php if ($pesan !== ''): ?>

            <div class="pesan <?= htmlspecialchars($jenisPesan, ENT_QUOTES, 'UTF-8') ?>">
                <?= htmlspecialchars($pesan, ENT_QUOTES, 'UTF-8') ?>
            </div>

        <?php endif; ?>

        <?php if ($memilikiBatch): ?>

            <div class="info">
                Tiket ini sudah memiliki batch. Jenis tiket tidak dapat diubah,
                tetapi informasi lainnya masih dapat diperbarui.
            </div>

        <?php endif; ?>

        <div class="card">

            <h2>Form Edit Tiket</h2>

            <form
                method="POST"
                action="edit_tiket.php?id=<?= (int) $idTiket ?>"
            >

                <label>Nama Tiket</label>

                <input
                    type="text"
                    name="nama_tiket"
                    value="<?= htmlspecialchars($tiket['nama_tiket'], ENT_QUOTES, 'UTF-8') ?>"
                    required
                >

                <label>Jenis Tiket</label>

                <select
                    name="jenis_tiket"
                    id="jenis_tiket"
                    required
                    <?= $memilikiBatch ? 'disabled' : '' ?>
                >

                    <option value="Reguler"
                        <?= $tiket['jenis_tiket'] === 'Reguler' ? 'selected' : '' ?>>
                        Reguler
                    </option>

                    <option value="VIP"
                        <?= $tiket['jenis_tiket'] === 'VIP' ? 'selected' : '' ?>>
                        VIP
                    </option>

                    <option value="VVIP"
                        <?= $tiket['jenis_tiket'] === 'VVIP' ? 'selected' : '' ?>>
                        VVIP
                    </option>

                </select>

                <?php if ($memilikiBatch): ?>

                    <input
                        type="hidden"
                        name="jenis_tiket"
                        value="<?= htmlspecialchars($tiket['jenis_tiket'], ENT_QUOTES, 'UTF-8') ?>"
                    >

                <?php endif; ?>

                <label>Harga Dasar</label>

                <input
                    type="number"
                    name="harga_dasar"
                    min="1"
                    step="1"
                    value="<?= htmlspecialchars($tiket['harga_dasar'], ENT_QUOTES, 'UTF-8') ?>"
                    required
                >

                <label>Deskripsi</label>

                <textarea
                    name="deskripsi"
                    rows="3"
                ><?= htmlspecialchars($tiket['deskripsi'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>

                <label>Fasilitas</label>

                <input
                    type="text"
                    name="fasilitas"
                    id="fasilitas"
                    value="<?= htmlspecialchars($tiket['fasilitas'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    required
                >

                <div
                    id="benefitKhusus"
                    style="<?= $tiket['jenis_tiket'] === 'VVIP' ? 'display:block;' : 'display:none;' ?>"
                >

                    <label>Benefit Khusus</label>

                    <input
                        type="text"
                        name="benefit_khusus"
                        id="benefit_khusus"
                        value="<?= htmlspecialchars($tiket['benefit_khusus'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    >

                </div>

                <button type="submit">
                    Simpan Perubahan
                </button>

                <a href="tiket.php" class="kembali">
                    Batal
                </a>

            </form>

        </div>

    </main>

</div>

<script>

    const jenisTiket = document.getElementById('jenis_tiket');
    const fasilitas = document.getElementById('fasilitas');
    const benefitKhusus = document.getElementById('benefitKhusus');
    const inputBenefit = document.getElementById('benefit_khusus');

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

        const isVvip = this.value === 'VVIP';

        benefitKhusus.style.display = isVvip ? 'block' : 'none';
        inputBenefit.required = isVvip;

        if (!isVvip) {
            inputBenefit.value = '';
        }

    });

    inputBenefit.required = jenisTiket.value === 'VVIP';

</script>

</body>
</html>
