
<?php
require_once __DIR__ . '/../includes/auth.php';

cekAkses('Tiket Terbit');

require_once __DIR__ . '/../config/database.php';

// Mengambil ID tiket
$idTiket = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$idTiket || $idTiket <= 0) {
    http_response_code(400);
    die('ID tiket tidak valid.');
}

// Mengambil informasi tiket
$sql = "
    SELECT
        tt.id_tiket_terbit,
        tt.no_tiket,
        tt.status_tiket,
        tt.waktu_terbit,
        tp.id_transaksi,
        tp.status_transaksi,
        p.nama_pembeli,
        p.email,
        p.no_telepon,
        bt.nama_batch,
        bt.tanggal_mulai,
        bt.tanggal_selesai,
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
    WHERE tt.id_tiket_terbit = :id
";

$stmt = $pdo->prepare($sql);
$stmt->execute(['id' => $idTiket]);

$tiket = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$tiket) {
    http_response_code(404);
    die('Data tiket tidak ditemukan.');
}

// Memastikan transaksi sudah dibayar
if ($tiket['status_transaksi'] !== 'Dibayar') {
    http_response_code(403);
    die('Tiket tidak dapat dicetak karena transaksi belum dibayar atau telah dibatalkan.');
}

// Format tanggal
function formatTanggal($tanggal)
{
    if (!$tanggal) {
        return '-';
    }

    return date('d-m-Y', strtotime($tanggal));
}

function formatWaktu($tanggal)
{
    if (!$tanggal) {
        return '-';
    }

    return date('d-m-Y H:i', strtotime($tanggal));
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Cetak Tiket - Teater Langka</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 25px;
            font-family: Arial, sans-serif;
            background: #F9F6BD;
            color: #700143;
        }

        .container {
            width: 100%;
            max-width: 750px;
            margin: auto;
        }

        .tiket {
            display: flex;
            width: 100%;
            aspect-ratio: 20 / 9;
            background: #FFFEEE;
            border: 2px solid #700143;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(112, 1, 67, .12);
        }

        .bagian-utama {
            flex: 1;
            min-width: 0;
            padding: 22px;
        }

        .bagian-samping {
            width: 185px;
            flex-shrink: 0;
            padding: 20px;
            background: #700143;
            color: #FFFEEE;
            display: flex;
            flex-direction: column;
            justify-content: center;
            text-align: center;
            border-left: 2px dashed #CFD78C;
        }

        .brand {
            color: #700143;
            font-size: 12px;
            font-weight: bold;
            letter-spacing: 3px;
            margin-bottom: 7px;
        }

        .judul {
            font-size: 25px;
            font-weight: bold;
            margin: 0 0 6px;
        }

        .subjudul {
            font-size: 11px;
            color: #806D78;
            margin-bottom: 17px;
        }

        .detail {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 13px 18px;
        }

        .label {
            color: #806D78;
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 5px;
        }

        .nilai {
            font-size: 12px;
            font-weight: bold;
            overflow-wrap: anywhere;
        }

        .item {
            min-width: 0;
        }

        .garis {
            border: none;
            border-top: 1px solid #E5E5D0;
            margin: 13px 0;
        }

        .nomor-label {
            font-size: 10px;
            color: #CFD78C;
            letter-spacing: 2px;
            margin-bottom: 12px;
        }

        .nomor-tiket {
            font-size: 22px;
            font-weight: bold;
            overflow-wrap: anywhere;
            line-height: 1.4;
        }

        .status {
            display: inline-block;
            background: #E4F4DD;
            color: #28652D;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            margin-top: 17px;
        }

        .catatan {
            font-size: 10px;
            line-height: 1.5;
            color: #806D78;
            margin-top: 12px;
        }

        .footer {
            text-align: center;
            font-size: 11px;
            color: #806D78;
            margin-top: 15px;
        }

        .tombol {
            display: inline-block;
            padding: 12px 22px;
            border-radius: 8px;
            border: none;
            background: #700143;
            color: #FFFEEE;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
            margin-bottom: 20px;
        }

        .tombol:hover {
            background: #8A155C;
        }

        @media (max-width: 600px) {
            body {
                padding: 15px;
            }

            .tiket {
                flex-direction: column;
                aspect-ratio: auto;
            }

            .bagian-samping {
                width: 100%;
                border-left: none;
                border-top: 2px dashed #CFD78C;
            }
        }

        @media print {
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            @page {
                size: 200mm 90mm;
                margin: 0;
            }

            html,
            body {
                width: 200mm;
                height: 90mm;
                margin: 0 !important;
                padding: 0 !important;
                background: white;
            }

            .container {
                width: 200mm;
                max-width: none;
                margin: 0;
            }

            .tiket {
                width: 200mm;
                height: 90mm;
                min-height: 90mm;
                aspect-ratio: auto;
                display: flex;
                flex-direction: row;
                border: 1.5px solid #700143;
                border-radius: 0;
                box-shadow: none;
                overflow: hidden;
                break-inside: avoid;
                page-break-inside: avoid;
            }

            .bagian-utama {
                flex: 1;
                padding: 6mm;
            }

            .bagian-samping {
                width: 50mm;
                flex-shrink: 0;
                padding: 5mm;
                border-left: 1.5px dashed #CFD78C;
                border-top: none;
            }

            .tombol,
            .footer {
                display: none !important;
            }

            .brand {
                font-size: 10pt;
            }

            .judul {
                font-size: 19pt;
            }

            .subjudul {
                font-size: 8pt;
                margin-bottom: 4mm;
            }

            .detail {
                gap: 3mm 5mm;
            }

            .label {
                font-size: 7pt;
            }

            .nilai {
                font-size: 9pt;
            }

            .catatan {
                font-size: 7.5pt;
            }

            .nomor-tiket {
                font-size: 18pt;
            }

            .status {
                font-size: 8pt;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <button class="tombol" onclick="window.print()">
        Cetak Tiket
    </button>

    <div class="tiket">

        <div class="bagian-utama">

            <div class="brand">
                TEATER LANGKA
            </div>

            <h1 class="judul">
                TIKET PERTUNJUKAN
            </h1>

            <p class="subjudul">
                Bukti tiket resmi pertunjukan Teater Langka.
            </p>

            <div class="detail">

                <div class="item">
                    <div class="label">Nama Pembeli</div>
                    <div class="nilai">
                        <?= htmlspecialchars($tiket['nama_pembeli']) ?>
                    </div>
                </div>

                <div class="item">
                    <div class="label">Nama Pertunjukan</div>
                    <div class="nilai">
                        <?= htmlspecialchars($tiket['nama_tiket']) ?>
                    </div>
                </div>

                <div class="item">
                    <div class="label">Kategori / Batch</div>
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
                    <div class="label">Tanggal Batch Mulai</div>
                    <div class="nilai">
                        <?= formatTanggal($tiket['tanggal_mulai']) ?>
                    </div>
                </div>

                <div class="item">
                    <div class="label">Tanggal Batch Selesai</div>
                    <div class="nilai">
                        <?= formatTanggal($tiket['tanggal_selesai']) ?>
                    </div>
                </div>

            </div>

            <hr class="garis">

            <div class="label">Waktu Penerbitan</div>

            <div class="nilai">
                <?= formatWaktu($tiket['waktu_terbit']) ?>
            </div>

            <p class="catatan">
                Tiket ini berlaku untuk satu orang.
                Simpan tiket dan tunjukkan kepada petugas
                saat memasuki area pertunjukan.
            </p>

        </div>

        <div class="bagian-samping">

            <div class="nomor-label">
                NOMOR TIKET
            </div>

            <div class="nomor-tiket">
                <?= htmlspecialchars($tiket['no_tiket']) ?>
            </div>

            <div class="status">
                <?= htmlspecialchars($tiket['status_tiket']) ?>
            </div>

        </div>

    </div>

    <div class="footer">
        TEATER LANGKA — SISTEM INFORMASI PENJUALAN TIKET
    </div>

</div>

</body>
</html>
