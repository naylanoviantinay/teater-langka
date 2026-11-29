
<?php
require_once __DIR__ . '/../includes/auth.php';

cekAkses('Data Promo');

require_once __DIR__ . '/../config/database.php';

/*
|--------------------------------------------------------------------------
| HAK AKSES HAPUS PROMO
|--------------------------------------------------------------------------
*/

$bolehKelolaPromo = in_array(
    $_SESSION['jabatan'] ?? '',
    ['Admin', 'Supervisor'],
    true
);

// Tolak akses untuk role yang tidak berwenang
if (!$bolehKelolaPromo) {
    http_response_code(403);
    exit('403 - Kamu tidak memiliki izin untuk menghapus promo.');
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
| MENGAMBIL DATA PROMO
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

if (!$promo) {
    header('Location: promo.php?status=data_tidak_ditemukan');
    exit;
}

/*
|--------------------------------------------------------------------------
| PROSES HAPUS PROMO
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        $pdo->beginTransaction();

        // Mengunci data promo agar tidak berubah saat proses penghapusan
        $stmt = $pdo->prepare("
            SELECT id_promo
            FROM promo
            WHERE id_promo = :id_promo
            FOR UPDATE
        ");

        $stmt->execute([
            ':id_promo' => $idPromo
        ]);

        $promoTerkunci = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$promoTerkunci) {

            $pdo->rollBack();

            header('Location: promo.php?status=data_tidak_ditemukan');
            exit;
        }

        // Memeriksa penggunaan promo
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM penggunaan_promo
            WHERE id_promo = :id_promo
        ");

        $stmt->execute([
            ':id_promo' => $idPromo
        ]);

        $jumlahPenggunaan = (int) $stmt->fetchColumn();

        if ($jumlahPenggunaan > 0) {

            $pdo->rollBack();

            $pesan = 'Promo tidak dapat dihapus karena sudah pernah digunakan dalam transaksi.';
            $jenisPesan = 'error';

        } else {

            // Menghapus promo hanya jika belum pernah digunakan
            $stmt = $pdo->prepare("
                DELETE FROM promo
                WHERE id_promo = :id_promo
            ");

            $stmt->execute([
                ':id_promo' => $idPromo
            ]);

            $pdo->commit();

            header('Location: promo.php?status=hapus_berhasil');
            exit;
        }

    } catch (PDOException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log($e->getMessage());

        $pesan = 'Promo gagal dihapus. Periksa kembali data promo.';
        $jenisPesan = 'error';
    }
}

/*
|--------------------------------------------------------------------------
| MENGHITUNG JUMLAH PENGGUNAAN PROMO
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM penggunaan_promo
    WHERE id_promo = :id_promo
");

$stmt->execute([
    ':id_promo' => $idPromo
]);

$jumlahPenggunaan = (int) $stmt->fetchColumn();

/*
|--------------------------------------------------------------------------
| FORMAT NILAI DISKON
|--------------------------------------------------------------------------
*/

if ($promo['jenis_diskon'] === 'Persentase') {

    $nilaiDiskon = rtrim(
        rtrim(
            number_format(
                (float) $promo['nilai_diskon'],
                2,
                ',',
                '.'
            ),
            '0'
        ),
        ','
    ) . '%';

} else {

    $nilaiDiskon = 'Rp ' . number_format(
        (float) $promo['nilai_diskon'],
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

    <title>Hapus Promo - Teater Langka</title>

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
            padding: 30px;
            border-radius: 14px;
            max-width: 750px;
            box-shadow: 0 3px 10px rgba(112, 1, 67, 0.06);
        }

        .card h2 {
            margin-top: 0;
            font-size: 20px;
            margin-bottom: 15px;
        }

        .peringatan {
            background: #FCE4E4;
            color: #A12626;
            padding: 15px 18px;
            border-radius: 9px;
            margin-bottom: 22px;
            font-size: 14px;
            line-height: 1.6;
        }

        .detail {
            margin-bottom: 25px;
        }

        .detail-item {
            display: flex;
            justify-content: space-between;
            gap: 20px;
            padding: 13px 0;
            border-bottom: 1px solid #E5E5D0;
            font-size: 14px;
        }

        .detail-item strong {
            text-align: right;
        }

        /* BUTTON */
        .aksi {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn {
            display: inline-block;
            border: none;
            padding: 12px 22px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: bold;
            text-decoration: none;
            cursor: pointer;
        }

        .btn-hapus {
            background: #A12626;
            color: #FFFEEE;
        }

        .btn-hapus:hover {
            background: #811D1D;
        }

        .btn-batal {
            background: #CFD78C;
            color: #700143;
        }

        .btn-batal:hover {
            background: #B9C66E;
        }

        .pesan {
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            max-width: 750px;
        }

        .error {
            background: #FCE4E4;
            color: #A12626;
        }

        .tidak-bisa {
            background: #FFF0C2;
            color: #795500;
            padding: 15px;
            border-radius: 9px;
            margin-bottom: 20px;
            font-size: 14px;
            line-height: 1.6;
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

            .detail-item {
                flex-direction: column;
                gap: 5px;
            }

            .detail-item strong {
                text-align: left;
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

        <h1>Hapus Promo</h1>

        <p class="deskripsi">
            Konfirmasi penghapusan data promo Teater Langka.
        </p>

        <?php if ($pesan !== ''): ?>

            <div class="pesan <?= htmlspecialchars($jenisPesan) ?>">
                <?= htmlspecialchars($pesan) ?>
            </div>

        <?php endif; ?>

        <div class="card">

            <h2>Detail Promo</h2>

            <?php if ($jumlahPenggunaan > 0): ?>

                <div class="tidak-bisa">

                    Promo ini sudah digunakan sebanyak

                    <strong>
                        <?= $jumlahPenggunaan ?> kali
                    </strong>

                    dalam transaksi. Data tidak dapat dihapus agar
                    riwayat transaksi tetap terjaga.

                </div>

            <?php else: ?>

                <div class="peringatan">

                    Apakah kamu yakin ingin menghapus promo ini?

                    Data promo yang sudah dihapus tidak dapat dikembalikan.

                </div>

            <?php endif; ?>

            <div class="detail">

                <div class="detail-item">

                    <span>ID Promo</span>

                    <strong>
                        <?= htmlspecialchars((string) $promo['id_promo']) ?>
                    </strong>

                </div>

                <div class="detail-item">

                    <span>Nama Promo</span>

                    <strong>
                        <?= htmlspecialchars($promo['nama_promo']) ?>
                    </strong>

                </div>

                <div class="detail-item">

                    <span>Jenis Diskon</span>

                    <strong>
                        <?= htmlspecialchars($promo['jenis_diskon']) ?>
                    </strong>

                </div>

                <div class="detail-item">

                    <span>Nilai Diskon</span>

                    <strong>
                        <?= htmlspecialchars($nilaiDiskon) ?>
                    </strong>

                </div>

                <div class="detail-item">

                    <span>Tanggal Mulai</span>

                    <strong>
                        <?= date(
                            'd-m-Y',
                            strtotime($promo['tanggal_mulai'])
                        ) ?>
                    </strong>

                </div>

                <div class="detail-item">

                    <span>Tanggal Selesai</span>

                    <strong>
                        <?= date(
                            'd-m-Y',
                            strtotime($promo['tanggal_selesai'])
                        ) ?>
                    </strong>

                </div>

                <div class="detail-item">

                    <span>Jumlah Penggunaan</span>

                    <strong>
                        <?= $jumlahPenggunaan ?> kali
                    </strong>

                </div>

            </div>

            <div class="aksi">

                <?php if ($jumlahPenggunaan === 0): ?>

                    <form
                        method="POST"
                        onsubmit="return confirm('Yakin ingin menghapus promo ini?');"
                    >

                        <button type="submit" class="btn btn-hapus">
                            Ya, Hapus Promo
                        </button>

                    </form>

                <?php endif; ?>

                <a href="promo.php" class="btn btn-batal">
                    Kembali
                </a>

            </div>

        </div>

    </main>

</div>

</body>
</html>
