
<?php
require_once 'includes/auth.php';

cekAkses('Dashboard');

require_once 'config/database.php';

$nama = $_SESSION['nama_petugas'];
$jabatan = $_SESSION['jabatan'];

/*
|--------------------------------------------------------------------------
| STATISTIK DASHBOARD
|--------------------------------------------------------------------------
*/

// Total pembeli
$stmt = $pdo->query("
    SELECT COUNT(*) 
    FROM pembeli
");
$totalPembeli = (int) $stmt->fetchColumn();

// Total transaksi
$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM transaksi_penjualan
");
$totalTransaksi = (int) $stmt->fetchColumn();

// Total tiket terjual dari transaksi yang sudah dibayar
$stmt = $pdo->query("
    SELECT COALESCE(SUM(dp.jumlah_tiket), 0)
    FROM detail_penjualan dp
    JOIN transaksi_penjualan tp
        ON dp.id_transaksi = tp.id_transaksi
    WHERE tp.status_transaksi = 'Dibayar'
");
$totalTiket = (int) $stmt->fetchColumn();

// Total pendapatan dari transaksi yang sudah dibayar
$stmt = $pdo->query("
    SELECT COALESCE(SUM(total_harga), 0)
    FROM transaksi_penjualan
    WHERE status_transaksi = 'Dibayar'
");
$totalPendapatan = (float) $stmt->fetchColumn();

/*
|--------------------------------------------------------------------------
| DATA GRAFIK PENJUALAN 6 BULAN TERAKHIR
|--------------------------------------------------------------------------
*/

// Tentukan awal bulan untuk rentang 6 bulan
$awalBulan = new DateTime('first day of this month');
$awalBulan->modify('-5 months');


$stmtGrafik = $pdo->prepare("
    SELECT
        TO_CHAR(
            DATE_TRUNC('month', tp.tanggal_transaksi),
            'YYYY-MM'
        ) AS periode,
        COALESCE(SUM(dp.jumlah_tiket), 0) AS total_tiket
    FROM transaksi_penjualan tp
    JOIN detail_penjualan dp
        ON tp.id_transaksi = dp.id_transaksi
    WHERE tp.status_transaksi = 'Dibayar'
      AND tp.tanggal_transaksi >= :awal_bulan
      AND tp.tanggal_transaksi < :batas_akhir
    GROUP BY DATE_TRUNC('month', tp.tanggal_transaksi)
    ORDER BY DATE_TRUNC('month', tp.tanggal_transaksi)
");

$batasAkhir = clone $awalBulan;
$batasAkhir->modify('+6 months');

$stmtGrafik->execute([
    'awal_bulan' => $awalBulan->format('Y-m-d'),
    'batas_akhir' => $batasAkhir->format('Y-m-d')
]);

$dataGrafik = $stmtGrafik->fetchAll(PDO::FETCH_ASSOC);

// Siapkan enam bulan, termasuk bulan tanpa penjualan
$namaBulan = [
    1 => 'Jan', 2 => 'Feb', 3 => 'Mar',
    4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
    7 => 'Jul', 8 => 'Agu', 9 => 'Sep',
    10 => 'Okt', 11 => 'Nov', 12 => 'Des'
];

$penjualanBulanan = [];

$bulanLoop = clone $awalBulan;

for ($i = 0; $i < 6; $i++) {
    $periode = $bulanLoop->format('Y-m');

    $penjualanBulanan[$periode] = [
        'label' => $namaBulan[(int) $bulanLoop->format('n')],
        'total' => 0
    ];

    $bulanLoop->modify('+1 month');
}

// Masukkan hasil query ke data grafik
foreach ($dataGrafik as $data) {
    $periode = $data['periode'];

    if (isset($penjualanBulanan[$periode])) {
        $penjualanBulanan[$periode]['total'] =
            (int) $data['total_tiket'];
    }
}

// Cari nilai penjualan tertinggi untuk skala grafik
$nilaiTertinggi = 0;

foreach ($penjualanBulanan as $data) {
    $nilaiTertinggi = max($nilaiTertinggi, $data['total']);
}

$nilaiTertinggi = max($nilaiTertinggi, 1);

/*
|--------------------------------------------------------------------------
| MENU SIDEBAR
|--------------------------------------------------------------------------
*/

$tautanMenu = [
    'Dashboard' => 'index.php',
    'Data Petugas' => 'pages/petugas.php',
    'Data Pembeli' => 'pages/pembeli.php',
    'Data Tiket' => 'pages/tiket.php',
    'Batch Tiket' => 'pages/batch_tiket.php',
    'Transaksi Penjualan' => 'pages/transaksi_penjualan.php',
    'Pembayaran' => 'pages/pembayaran.php',
    'Data Promo' => 'pages/promo.php',
    'Tiket Terbit' => 'pages/tiket_terbit.php',
    'Laporan Penjualan' => 'pages/laporan.php'
];

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard | Teater Langka</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            min-height: 100vh;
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
            flex-shrink: 0;
            background: #700143;
            color: #FFFEEE;
            padding: 28px 18px;
            display: flex;
            flex-direction: column;
        }

        .brand {
            padding: 0 10px;
            margin-bottom: 38px;
        }

        .brand h2 {
            color: #F9F6BD;
            font-size: 21px;
            letter-spacing: 1px;
            margin-bottom: 8px;
        }

        .brand p {
            color: #E8D5DF;
            font-size: 12px;
            line-height: 1.5;
        }

        .menu-title {
            color: #CFD78C;
            font-size: 11px;
            letter-spacing: 1.5px;
            margin: 0 10px 14px;
        }

        .menu {
            display: block;
            padding: 12px 14px;
            margin-bottom: 7px;
            border-radius: 9px;
            color: #FFFEEE;
            text-decoration: none;
            font-size: 13px;
            transition: 0.2s;
        }

        .menu:hover,
        .menu.active {
            background: #CFD78C;
            color: #700143;
        }

        .sidebar-footer {
            margin-top: auto;
            padding: 20px 10px 0;
            color: #D8C3D0;
            font-size: 11px;
            line-height: 1.7;
        }

        /* MAIN */

        .main {
            flex: 1;
            min-width: 0;
            padding: 35px;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 28px;
            gap: 15px;
        }

        .header h1 {
            font-size: 28px;
            color: #700143;
            margin-bottom: 6px;
        }

        .header p {
            color: #806D78;
            font-size: 13px;
        }

        .logout {
            background: #700143;
            color: #FFFEEE;
            padding: 11px 20px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
            transition: 0.2s;
        }

        .logout:hover {
            background: #8A155C;
        }

        /* WELCOME */

        .welcome {
            background: #700143;
            color: #FFFEEE;
            padding: 30px;
            border-radius: 15px;
            margin-bottom: 28px;
            position: relative;
            overflow: hidden;
            box-shadow: 0 7px 20px rgba(112, 1, 67, 0.12);
        }

        .welcome::after {
            content: "";
            position: absolute;
            width: 190px;
            height: 190px;
            border: 1px solid rgba(249, 246, 189, 0.2);
            border-radius: 50%;
            right: -45px;
            top: -85px;
            box-shadow: 0 0 0 25px rgba(249, 246, 189, 0.04),
                        0 0 0 50px rgba(249, 246, 189, 0.03);
        }

        .welcome-label {
            color: #CFD78C;
            font-size: 11px;
            letter-spacing: 2px;
            font-weight: bold;
            margin-bottom: 12px;
        }

        .welcome h2 {
            font-size: 24px;
            margin-bottom: 10px;
            position: relative;
            z-index: 1;
        }

        .welcome p {
            color: #E8D5DF;
            font-size: 14px;
            line-height: 1.7;
            position: relative;
            z-index: 1;
        }

        .welcome strong {
            color: #CFD78C;
        }

        /* STATISTIK */

        .section-heading {
            margin-bottom: 17px;
        }

        .section-heading h2 {
            font-size: 18px;
            margin-bottom: 6px;
        }

        .section-heading p {
            font-size: 12px;
            color: #806D78;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 17px;
            margin-bottom: 28px;
        }

        .stat-card {
            background: #FFFEEE;
            padding: 21px;
            border: 1px solid #E2E2B9;
            border-radius: 13px;
            box-shadow: 0 5px 15px rgba(112, 1, 67, 0.05);
            transition: 0.2s;
            min-width: 0;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 9px 20px rgba(112, 1, 67, 0.09);
        }

        .stat-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            gap: 8px;
        }

        .stat-icon {
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #F2EED0;
            border-radius: 10px;
            color: #700143;
            font-size: 19px;
        }

        .stat-number {
            font-size: 25px;
            font-weight: bold;
            color: #700143;
            margin-bottom: 7px;
            overflow-wrap: anywhere;
        }

        .stat-name {
            color: #806D78;
            font-size: 12px;
        }

        /* GRAFIK */

        .chart-card {
            background: #FFFEEE;
            border: 1px solid #E2E2B9;
            border-radius: 14px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(112, 1, 67, 0.05);
        }

        .chart-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
            margin-bottom: 25px;
        }

        .chart-header h2 {
            font-size: 17px;
            margin-bottom: 7px;
        }

        .chart-header p {
            color: #806D78;
            font-size: 12px;
        }

        .chart-badge {
            background: #F2EED0;
            color: #700143;
            padding: 8px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            white-space: nowrap;
        }

        .chart {
            height: 245px;
            display: flex;
            align-items: flex-end;
            justify-content: space-around;
            gap: 12px;
            border-bottom: 1px solid #D9D9C5;
            padding: 0 10px;
            background-image: linear-gradient(
                to bottom,
                transparent 24%,
                #EEEEDC 25%,
                transparent 25.5%,
                transparent 49%,
                #EEEEDC 50%,
                transparent 50.5%,
                transparent 74%,
                #EEEEDC 75%,
                transparent 75.5%
            );
        }

        .chart-column {
            flex: 1;
            max-width: 90px;
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            align-items: center;
            gap: 9px;
        }

        .bar-value {
            font-size: 11px;
            font-weight: bold;
            color: #700143;
        }

        .bar {
            width: 48px;
            max-width: 80%;
            min-height: 3px;
            background: #CFD78C;
            border-radius: 7px 7px 0 0;
            transition: 0.2s;
        }

        .bar:hover {
            background: #700143;
        }

        .bar-label {
            font-size: 11px;
            color: #806D78;
            padding-bottom: 10px;
        }

        .chart-note {
            margin-top: 17px;
            color: #806D78;
            font-size: 11px;
        }

        /* RESPONSIVE */

        @media (max-width: 1100px) {
            .stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 700px) {
            .layout {
                flex-direction: column;
            }

            .sidebar {
                width: 100%;
            }

            .sidebar-footer {
                margin-top: 20px;
            }

            .main {
                padding: 22px 17px;
            }

            .header {
                align-items: flex-start;
                flex-direction: column;
            }

            .stats {
                grid-template-columns: 1fr 1fr;
                gap: 11px;
            }

            .stat-card {
                padding: 16px;
            }

            .stat-number {
                font-size: 20px;
            }

            .chart-card {
                padding: 18px 12px;
            }

            .chart {
                gap: 5px;
                padding: 0 3px;
            }

            .bar {
                width: 30px;
            }

            .bar-label {
                font-size: 10px;
            }

            .welcome h2 {
                font-size: 20px;
            }
        }

        @media (max-width: 380px) {
            .stats {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<div class="layout">

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <div class="brand">
            <h2>TEATER LANGKA</h2>
            <p>Sistem Informasi Penjualan Tiket</p>
        </div>

        <h4 class="menu-title">MENU UTAMA</h4>

        <?php foreach ($menuDiizinkan as $menu): ?>

            <?php
            $link = $tautanMenu[$menu] ?? '#';
            ?>

            <a
                href="<?= htmlspecialchars($link) ?>"
                class="menu <?= $menu === 'Dashboard' ? 'active' : '' ?>"
            >
                <?= htmlspecialchars($menu) ?>
            </a>

        <?php endforeach; ?>

        <div class="sidebar-footer">
            TEATER LANGKA<br>
            Theater Management System
        </div>

    </aside>


    <!-- MAIN CONTENT -->
    <main class="main">

        <!-- HEADER -->
        <header class="header">

            <div>
                <h1>Dashboard</h1>
                <p>Ringkasan aktivitas sistem Teater Langka</p>
            </div>

            <a href="logout.php" class="logout">
                Logout
            </a>

        </header>


        <!-- WELCOME -->
        <section class="welcome">

            <div class="welcome-label">
                THEATER MANAGEMENT SYSTEM
            </div>

            <h2>
                Selamat Datang, <?= htmlspecialchars($nama) ?>!
            </h2>

            <p>
                Kamu login sebagai
                <strong><?= htmlspecialchars($jabatan) ?></strong>.
                Selamat bekerja dan semoga aktivitas hari ini berjalan lancar.
            </p>

        </section>


        <!-- STATISTIK -->
        <section>

            <div class="section-heading">
                <h2>Ringkasan Statistik</h2>
                <p>Informasi keseluruhan aktivitas penjualan tiket</p>
            </div>

            <div class="stats">

                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon">♙</div>
                    </div>

                    <div class="stat-number">
                        <?= number_format($totalPembeli, 0, ',', '.') ?>
                    </div>

                    <div class="stat-name">
                        Total Pembeli
                    </div>
                </div>


                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon">▤</div>
                    </div>

                    <div class="stat-number">
                        <?= number_format($totalTransaksi, 0, ',', '.') ?>
                    </div>

                    <div class="stat-name">
                        Total Transaksi
                    </div>
                </div>


                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon">▣</div>
                    </div>

                    <div class="stat-number">
                        <?= number_format($totalTiket, 0, ',', '.') ?>
                    </div>

                    <div class="stat-name">
                        Tiket Terjual
                    </div>
                </div>


                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon">Rp</div>
                    </div>

                    <div class="stat-number" style="font-size: 21px;">
                        Rp <?= number_format($totalPendapatan, 0, ',', '.') ?>
                    </div>

                    <div class="stat-name">
                        Total Pendapatan
                    </div>
                </div>

            </div>

        </section>


        <!-- GRAFIK PENJUALAN -->
        <section class="chart-card">

            <div class="chart-header">

                <div>
                    <h2>Grafik Penjualan Tiket</h2>
                    <p>Jumlah tiket terjual dalam 6 bulan terakhir</p>
                </div>

                <div class="chart-badge">
                    6 Bulan Terakhir
                </div>

            </div>


            <div class="chart">

                <?php foreach ($penjualanBulanan as $data): ?>

                    <?php
                    $tinggi = ($data['total'] / $nilaiTertinggi) * 100;
                    ?>

                    <div class="chart-column">

                        <div class="bar-value">
                            <?= number_format($data['total'], 0, ',', '.') ?>
                        </div>

                        <div
                            class="bar"
                            style="height: <?= $tinggi ?>%;"
                            title="<?= htmlspecialchars($data['label']) ?>: <?= $data['total'] ?> tiket"
                        ></div>

                        <div class="bar-label">
                            <?= htmlspecialchars($data['label']) ?>
                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

            <div class="chart-note">
                * Grafik hanya menghitung tiket dari transaksi yang sudah dibayar.
            </div>

        </section>

    </main>

</div>

</body>
</html>
