
<?php
require_once __DIR__ . '/../includes/auth.php';

cekAkses('Data Pembeli');

require_once __DIR__ . '/../config/database.php';

/*
|--------------------------------------------------------------------------
| FUNGSI ESCAPE
|--------------------------------------------------------------------------
*/

function e($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| CSRF TOKEN
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token']) ||
    $_SESSION['csrf_token'] === ''
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$pesan = '';
$jenisPesan = '';

/*
|--------------------------------------------------------------------------
| NILAI AWAL FORM
|--------------------------------------------------------------------------
*/

$namaForm = '';
$emailForm = '';
$noTeleponForm = '';

/*
|--------------------------------------------------------------------------
| PROSES TAMBAH PEMBELI
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nama = $_POST['nama_pembeli'] ?? null;
    $email = $_POST['email'] ?? null;
    $noTelepon = $_POST['no_telepon'] ?? null;
    $token = $_POST['csrf_token'] ?? '';

    /*
    |--------------------------------------------------------------------------
    | VALIDASI TIPE INPUT
    |--------------------------------------------------------------------------
    */

    if (
        !is_string($nama) ||
        !is_string($email) ||
        !is_string($noTelepon) ||
        !is_string($token)
    ) {

        $pesan = 'Data yang dikirim tidak valid.';
        $jenisPesan = 'error';

    } elseif (!hash_equals($csrfToken, $token)) {

        $pesan = 'Permintaan tidak valid. Silakan muat ulang halaman.';
        $jenisPesan = 'error';

    } else {

        /*
        |--------------------------------------------------------------------------
        | BERSIHKAN INPUT
        |--------------------------------------------------------------------------
        */

        $nama = trim($nama);
        $email = trim($email);
        $noTelepon = trim($noTelepon);

        $namaForm = $nama;
        $emailForm = $email;
        $noTeleponForm = $noTelepon;

        /*
        |--------------------------------------------------------------------------
        | VALIDASI DATA
        |--------------------------------------------------------------------------
        */

        if (
            $nama === '' ||
            $email === '' ||
            $noTelepon === ''
        ) {

            $pesan = 'Semua kolom wajib diisi.';
            $jenisPesan = 'error';

        } elseif (mb_strlen($nama, 'UTF-8') > 100) {

            $pesan = 'Nama pembeli maksimal 100 karakter.';
            $jenisPesan = 'error';

        } elseif (mb_strlen($email, 'UTF-8') > 100) {

            $pesan = 'Email maksimal 100 karakter.';
            $jenisPesan = 'error';

        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $pesan = 'Format email tidak valid.';
            $jenisPesan = 'error';

        } elseif (strlen($noTelepon) > 15) {

            $pesan = 'Nomor telepon maksimal 15 karakter.';
            $jenisPesan = 'error';

        } else {

            /*
            |--------------------------------------------------------------------------
            | INSERT DATA PEMBELI
            |--------------------------------------------------------------------------
            */

            try {

                $stmt = $pdo->prepare("
                    INSERT INTO pembeli (
                        nama_pembeli,
                        email,
                        no_telepon
                    )
                    VALUES (
                        :nama,
                        :email,
                        :no_telepon
                    )
                ");

                $stmt->execute([
                    'nama' => $nama,
                    'email' => $email,
                    'no_telepon' => $noTelepon
                ]);

                /*
                |--------------------------------------------------------------------------
                | ROTASI CSRF TOKEN
                |--------------------------------------------------------------------------
                */

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header('Location: pembeli.php?status=tambah_berhasil');
                exit;

            } catch (PDOException $e) {

                $sqlState = $e->errorInfo[0] ?? $e->getCode();

                if ($sqlState === '23505') {

                    $pesan = 'Email sudah digunakan oleh pembeli lain.';

                } else {

                    error_log(
                        'Tambah pembeli gagal: ' . $e->getMessage()
                    );

                    $pesan = 'Terjadi kesalahan saat menambahkan pembeli.';
                }

                $jenisPesan = 'error';

            } catch (Throwable $e) {

                error_log(
                    'Tambah pembeli gagal: ' . $e->getMessage()
                );

                $pesan = 'Terjadi kesalahan saat menambahkan pembeli.';
                $jenisPesan = 'error';
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| PESAN STATUS
|--------------------------------------------------------------------------
*/

$status = $_GET['status'] ?? '';

if ($pesan === '') {

    switch ($status) {

        case 'tambah_berhasil':

            $pesan = 'Data pembeli berhasil ditambahkan.';
            $jenisPesan = 'success';
            break;

        case 'edit_berhasil':

            $pesan = 'Data pembeli berhasil diperbarui.';
            $jenisPesan = 'success';
            break;

        case 'hapus_berhasil':

            $pesan = 'Data pembeli berhasil dihapus.';
            $jenisPesan = 'success';
            break;

        case 'pembeli_digunakan':

            $pesan = 'Data pembeli tidak dapat dihapus karena masih memiliki riwayat transaksi.';
            $jenisPesan = 'error';
            break;

        case 'hapus_gagal':

            $pesan = 'Data pembeli gagal dihapus.';
            $jenisPesan = 'error';
            break;
    }
}

/*
|--------------------------------------------------------------------------
| AMBIL DATA PEMBELI
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->query("
        SELECT
            id_pembeli,
            nama_pembeli,
            email,
            no_telepon
        FROM pembeli
        ORDER BY id_pembeli ASC
    ");

    $dataPembeli = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    error_log(
        'Pengambilan data pembeli gagal: ' . $e->getMessage()
    );

    $dataPembeli = [];

    if ($pesan === '') {
        $pesan = 'Data pembeli gagal dimuat. Silakan coba kembali.';
        $jenisPesan = 'error';
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Data Pembeli - Teater Langka</title>

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Arial, sans-serif;
        }

        body {
            background: #F9F6BD;
            color: #700143;
            min-height: 100vh;
            padding: 35px;
        }

        .container {
            max-width: 1200px;
            margin: auto;
        }

        /* HEADER */

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 30px;
        }

        .header h1 {
            color: #700143;
            font-size: 30px;
            margin: 0;
            letter-spacing: -0.5px;
        }

        .header h1::before {
            content: "✦ ";
            color: #CFD78C;
        }

        .back {
            background: #700143;
            color: #F9F6BD;
            padding: 11px 18px;
            text-decoration: none;
            border-radius: 9px;
            font-size: 13px;
            transition: 0.2s;
            white-space: nowrap;
        }

        .back:hover {
            background: #CFD78C;
            color: #700143;
            transform: translateY(-2px);
        }

        /* CARD FORM DAN TABEL */

        .card {
            background: #FFFEEE;
            border: 1px solid #CFD78C;
            border-radius: 16px;
            padding: 27px;
            margin-bottom: 25px;
            box-shadow: 0 5px 25px rgba(112, 1, 67, 0.07);
        }

        h2 {
            margin-top: 0;
            margin-bottom: 22px;
            color: #700143;
            font-size: 19px;
        }

        h2::after {
            content: "";
            display: block;
            width: 45px;
            height: 3px;
            background: #CFD78C;
            margin-top: 10px;
            border-radius: 5px;
        }

        /* FORM INPUT */

        .form-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .form-group label {
            font-weight: 600;
            color: #700143;
            font-size: 13px;
        }

        input {
            width: 100%;
            padding: 13px 14px;
            border: 1px solid #CFD78C;
            border-radius: 9px;
            background: #FFFEEE;
            color: #700143;
            font-size: 14px;
            outline: none;
            transition: 0.2s;
        }

        input:focus {
            border-color: #700143;
            box-shadow: 0 0 0 3px rgba(112, 1, 67, 0.12);
        }

        /* BUTTON TAMBAH */

        .btn-tambah {
            margin-top: 22px;
            padding: 12px 21px;
            background: #700143;
            color: #F9F6BD;
            border: none;
            border-radius: 9px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: 0.2s;
        }

        .btn-tambah:hover {
            background: #CFD78C;
            color: #700143;
            transform: translateY(-2px);
        }

        /* PESAN */

        .pesan {
            margin-bottom: 18px;
            padding: 13px 16px;
            border-radius: 8px;
            font-size: 14px;
        }

        .success {
            background: #D1E7DD;
            border-left: 4px solid #198754;
            color: #0F5132;
        }

        .error {
            background: #F8D7DA;
            border-left: 4px solid #DC3545;
            color: #842029;
        }

        /* TABEL */

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 700px;
        }

        th {
            background: #700143;
            color: #F9F6BD;
            padding: 15px 14px;
            text-align: left;
            font-size: 13px;
            font-weight: 600;
            white-space: nowrap;
        }

        th:first-child {
            border-radius: 8px 0 0 0;
        }

        th:last-child {
            border-radius: 0 8px 0 0;
        }

        td {
            padding: 15px 14px;
            border-bottom: 1px solid #E9E4A8;
            color: #700143;
            font-size: 13px;
        }

        tbody tr {
            transition: 0.2s;
        }

        tbody tr:hover {
            background: #F9F6BD;
        }

        /* TOMBOL AKSI */

        .aksi {
            display: flex;
            align-items: center;
            gap: 8px;
            white-space: nowrap;
        }

        .aksi form {
            margin: 0;
        }

        .btn-edit,
        .btn-hapus {
            display: inline-block;
            padding: 8px 13px;
            border-radius: 7px;
            text-decoration: none;
            border: none;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: 0.2s;
        }

        .btn-edit {
            background: #CFD78C;
            color: #700143;
        }

        .btn-edit:hover {
            background: #700143;
            color: #F9F6BD;
        }

        .btn-hapus {
            background: #700143;
            color: #F9F6BD;
        }

        .btn-hapus:hover {
            background: #CFD78C;
            color: #700143;
        }

        .kosong {
            text-align: center;
            color: #94899E;
            padding: 25px;
        }

        /* RESPONSIVE */

        @media (max-width: 800px) {

            body {
                padding: 18px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .card {
                padding: 18px;
            }

        }

        @media (max-width: 650px) {

            .header {
                align-items: flex-start;
                flex-direction: column;
            }

            .header h1 {
                font-size: 25px;
            }

        }

    </style>

</head>

<body>

<div class="container">

    <!-- HEADER -->

    <div class="header">

        <h1>Data Pembeli</h1>

        <a href="../index.php" class="back">
            Kembali ke Dashboard
        </a>

    </div>


    <!-- PESAN STATUS -->

    <?php if ($pesan !== ''): ?>

        <div class="pesan <?= e($jenisPesan) ?>">
            <?= e($pesan) ?>
        </div>

    <?php endif; ?>


    <!-- FORM TAMBAH PEMBELI -->

    <div class="card">

        <h2>Tambah Pembeli Baru</h2>

        <form method="POST" action="pembeli.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>"
            >

            <div class="form-grid">

                <div class="form-group">

                    <label for="nama_pembeli">
                        Nama Pembeli
                    </label>

                    <input
                        type="text"
                        id="nama_pembeli"
                        name="nama_pembeli"
                        maxlength="100"
                        required
                        value="<?= e($namaForm) ?>"
                    >

                </div>

                <div class="form-group">

                    <label for="email">
                        Email
                    </label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        maxlength="100"
                        required
                        value="<?= e($emailForm) ?>"
                    >

                </div>

                <div class="form-group">

                    <label for="no_telepon">
                        Nomor Telepon
                    </label>

                    <input
                        type="text"
                        id="no_telepon"
                        name="no_telepon"
                        maxlength="15"
                        required
                        value="<?= e($noTeleponForm) ?>"
                    >

                </div>

            </div>

            <button type="submit" class="btn-tambah">
                + Tambah Pembeli
            </button>

        </form>

    </div>


    <!-- TABEL DAFTAR PEMBELI -->

    <div class="card">

        <h2>Daftar Pembeli</h2>

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>
                        <th>ID</th>
                        <th>Nama Pembeli</th>
                        <th>Email</th>
                        <th>Nomor Telepon</th>
                        <th>Aksi</th>
                    </tr>

                </thead>

                <tbody>

                <?php if (count($dataPembeli) > 0): ?>

                    <?php foreach ($dataPembeli as $pembeli): ?>

                        <tr>

                            <td>
                                <?= e($pembeli['id_pembeli']) ?>
                            </td>

                            <td>
                                <?= e($pembeli['nama_pembeli']) ?>
                            </td>

                            <td>
                                <?= e($pembeli['email']) ?>
                            </td>

                            <td>
                                <?= e($pembeli['no_telepon']) ?>
                            </td>

                            <td>

                                <div class="aksi">

                                    <a
                                        href="edit_pembeli.php?id=<?= (int) $pembeli['id_pembeli'] ?>"
                                        class="btn-edit"
                                    >
                                        Edit
                                    </a>

                                    <form
                                        method="POST"
                                        action="hapus_pembeli.php"
                                        onsubmit="return confirm('Yakin ingin menghapus data pembeli ini?')"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION['csrf_token']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="id_pembeli"
                                            value="<?= (int) $pembeli['id_pembeli'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn-hapus"
                                        >
                                            Hapus
                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="5" class="kosong">
                            Belum ada data pembeli.
                        </td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

</body>
</html>
