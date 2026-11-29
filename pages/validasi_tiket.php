
<?php
require_once __DIR__ . '/../includes/auth.php';

cekAkses('Tiket Terbit');

require_once __DIR__ . '/../config/database.php';

$pesan = '';
$jenisPesan = '';
$tiket = null;

// Proses validasi tiket
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'konfirmasi') {

        $idTiket = filter_input(
            INPUT_POST,
            'id_tiket_terbit',
            FILTER_VALIDATE_INT
        );

        if (!$idTiket) {
            $pesan = 'ID tiket tidak valid.';
            $jenisPesan = 'error';

        } else {
            try {
                $pdo->beginTransaction();

                // Mengunci tiket agar tidak digunakan dua kali
                $stmt = $pdo->prepare("
                    SELECT
                        tt.status_tiket,
                        tp.status_transaksi
                    FROM tiket_terbit tt
                    JOIN transaksi_penjualan tp
                        ON tt.id_transaksi = tp.id_transaksi
                    WHERE tt.id_tiket_terbit = :id
                    FOR UPDATE OF tt, tp
                ");

                $stmt->execute(['id' => $idTiket]);

                $dataTiket = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$dataTiket) {
                    throw new Exception('Tiket tidak ditemukan.');

                } elseif ($dataTiket['status_tiket'] !== 'Aktif') {
                    throw new Exception(
                        'Tiket tidak dapat digunakan karena statusnya ' .
                        $dataTiket['status_tiket'] . '.'
                    );

                } elseif ($dataTiket['status_transaksi'] !== 'Dibayar') {
                    throw new Exception(
                        'Tiket tidak dapat digunakan karena transaksi belum dibayar.'
                    );
                }

                // Mengubah status tiket
                $stmtUpdate = $pdo->prepare("
                    UPDATE tiket_terbit
                    SET status_tiket = 'Terpakai'
                    WHERE id_tiket_terbit = :id
                      AND status_tiket = 'Aktif'
                ");

                $stmtUpdate->execute(['id' => $idTiket]);

                if ($stmtUpdate->rowCount() !== 1) {
                    throw new Exception(
                        'Tiket gagal divalidasi. Silakan periksa kembali.'
                    );
                }

                $pdo->commit();

                header('Location: validasi_tiket.php?status=berhasil');
                exit;

            } catch (Exception $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $pesan = $e->getMessage();
                $jenisPesan = 'error';
            }
        }
    }
}

// Pesan notifikasi
if (isset($_GET['status']) && $_GET['status'] === 'berhasil') {
    $pesan = 'Tiket berhasil divalidasi. Pengunjung dapat memasuki area pertunjukan.';
    $jenisPesan = 'success';
}

// Pencarian nomor tiket
$keyword = trim($_GET['cari'] ?? '');

if ($keyword !== '') {

    $stmt = $pdo->prepare("
        SELECT
            tt.id_tiket_terbit,
            tt.no_tiket,
            tt.status_tiket,
            tt.waktu_terbit,
            tp.id_transaksi,
            tp.status_transaksi,
            p.nama_pembeli,
            p.email,
            bt.nama_batch,
            tk.nama_tiket
        FROM tiket_terbit tt
        JOIN transaksi_penjualan tp
            ON tt.id_transaksi = tp.id_transaksi
        JOIN pembeli p
            ON tp.id_pembeli = p.id_pembeli
        JOIN batch_tiket bt
            ON tt.id_batch = bt.id_batch
        JOIN tiket tk
            ON bt.id_tiket = tk.id_tiket
        WHERE tt.no_tiket = :nomor
        LIMIT 1
    ");

    $stmt->execute(['nomor' => $keyword]);
    $tiket = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Validasi Tiket - Teater Langka</title>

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
            margin-bottom: 20px;
        }

        .form-cari {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        input {
            flex: 1;
            min-width: 200px;
            padding: 12px 14px;
            border: 1px solid #CFD78C;
            border-radius: 8px;
            font-size: 15px;
            color: #700143;
            background: #FFFEEE;
        }

        input:focus {
            outline: none;
            border-color: #700143;
        }

        .btn {
            display: inline-block;
            padding: 12px 22px;
            border: none;
            border-radius: 8px;
            background: #700143;
            color: #FFFEEE;
            font-size: 14px;
            font-weight: bold;
            text-decoration: none;
            cursor: pointer;
        }

        .btn:hover {
            background: #8A155C;
        }

        .btn-masuk {
            background: #28652D;
        }

        .btn-masuk:hover {
            background: #1F5124;
        }

        .pesan {
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .success {
            background: #E4F4DD;
            color: #28652D;
        }

        .error {
            background: #FCE4E4;
            color: #A12626;
        }

        .detail {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
        }

        .item {
            min-width: 0;
        }

        .label {
            color: #806D78;
            font-size: 12px;
            margin-bottom: 7px;
        }

        .nilai {
            font-size: 15px;
            font-weight: bold;
            overflow-wrap: anywhere;
        }

        .status {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .aktif {
            background: #E4F4DD;
            color: #28652D;
        }

        .terpakai {
            background: #FCE4E4;
            color: #A12626;
        }

        .dibatalkan {
            background: #E9E5ED;
            color: #62546B;
        }

        .aksi {
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid #E5E5D0;
        }

        .peringatan {
            margin-top: 15px;
            color: #806D78;
            font-size: 13px;
        }

        .kosong {
            color: #806D78;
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

            .detail {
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

        <h1>Validasi Tiket</h1>

        <p class="deskripsi">
            Periksa nomor tiket sebelum pengunjung memasuki area pertunjukan.
        </p>

        <?php if ($pesan !== ''): ?>
            <div class="pesan <?= htmlspecialchars($jenisPesan) ?>">
                <?= htmlspecialchars($pesan) ?>
            </div>
        <?php endif; ?>

        <div class="card">

            <h2>Cari Nomor Tiket</h2>

            <form method="GET" class="form-cari">

                <input
                    type="text"
                    name="cari"
                    placeholder="Contoh: TL-15-2-001"
                    value="<?= htmlspecialchars($keyword) ?>"
                    required
                >

                <button type="submit" class="btn">
                    Periksa Tiket
                </button>

            </form>

        </div>

        <?php if ($keyword !== ''): ?>

            <div class="card">

                <h2>Hasil Pemeriksaan</h2>

                <?php if ($tiket): ?>

                    <div class="detail">

                        <div class="item">
                            <div class="label">Nomor Tiket</div>
                            <div class="nilai">
                                <?= htmlspecialchars($tiket['no_tiket']) ?>
                            </div>
                        </div>

                        <div class="item">
                            <div class="label">Nama Pembeli</div>
                            <div class="nilai">
                                <?= htmlspecialchars($tiket['nama_pembeli']) ?>
                            </div>
                        </div>

                        <div class="item">
                            <div class="label">Email</div>
                            <div class="nilai">
                                <?= htmlspecialchars($tiket['email']) ?>
                            </div>
                        </div>

                        <div class="item">
                            <div class="label">Pertunjukan</div>
                            <div class="nilai">
                                <?= htmlspecialchars($tiket['nama_tiket']) ?>
                            </div>
                        </div>

                        <div class="item">
                            <div class="label">Batch</div>
                            <div class="nilai">
                                <?= htmlspecialchars($tiket['nama_batch']) ?>
                            </div>
                        </div>

                        <div class="item">
                            <div class="label">ID Transaksi</div>
                            <div class="nilai">
                                #<?= (int) $tiket['id_transaksi'] ?>
                            </div>
                        </div>

                        <div class="item">
                            <div class="label">Status Transaksi</div>
                            <div class="nilai">
                                <?= htmlspecialchars($tiket['status_transaksi']) ?>
                            </div>
                        </div>

                        <div class="item">
                            <div class="label">Status Tiket</div>

                            <div>
                                <span class="status
                                    <?= $tiket['status_tiket'] === 'Aktif'
                                        ? 'aktif'
                                        : ($tiket['status_tiket'] === 'Terpakai'
                                            ? 'terpakai'
                                            : 'dibatalkan') ?>">
                                    <?= htmlspecialchars($tiket['status_tiket']) ?>
                                </span>
                            </div>
                        </div>

                    </div>

                    <?php if (
                        $tiket['status_tiket'] === 'Aktif' &&
                        $tiket['status_transaksi'] === 'Dibayar'
                    ): ?>

                        <div class="aksi">

                            <form method="POST"
                                  onsubmit="return confirm('Apakah pengunjung sudah siap masuk? Status tiket akan berubah menjadi Terpakai.');">

                                <input
                                    type="hidden"
                                    name="aksi"
                                    value="konfirmasi"
                                >

                                <input
                                    type="hidden"
                                    name="id_tiket_terbit"
                                    value="<?= (int) $tiket['id_tiket_terbit'] ?>"
                                >

                                <button type="submit" class="btn btn-masuk">
                                    Konfirmasi Masuk
                                </button>

                            </form>

                        </div>

                    <?php elseif ($tiket['status_tiket'] === 'Terpakai'): ?>

                        <p class="peringatan">
                            Tiket ini sudah pernah digunakan. Pengunjung tidak dapat menggunakan tiket yang sama kembali.
                        </p>

                    <?php elseif ($tiket['status_tiket'] === 'Dibatalkan'): ?>

                        <p class="peringatan">
                            Tiket ini telah dibatalkan dan tidak berlaku.
                        </p>

                    <?php else: ?>

                        <p class="peringatan">
                            Transaksi belum dibayar. Tiket belum dapat digunakan.
                        </p>

                    <?php endif; ?>

                <?php else: ?>

                    <p class="kosong">
                        Nomor tiket tidak ditemukan. Periksa kembali nomor yang dimasukkan.
                    </p>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </main>

</div>

</body>
</html>
