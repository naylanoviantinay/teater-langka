
<?php

require_once __DIR__ . '/../includes/auth.php';

cekAkses('Data Petugas');

require_once __DIR__ . '/../config/database.php';

$pesan = '';

/*
|--------------------------------------------------------------------------
| TOKEN CSRF
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token'])
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

/*
|--------------------------------------------------------------------------
| NOTIFIKASI HASIL PENGHAPUSAN PETUGAS
|--------------------------------------------------------------------------
*/

$status = $_GET['status'] ?? '';

$notifikasiHapus = [
    'hapus_akun_sendiri' => 'Akun yang sedang digunakan tidak dapat dihapus.',
    'hapus_berhasil' => 'Data petugas berhasil dihapus!',
    'petugas_digunakan' => 'Petugas tidak dapat dihapus karena masih memiliki riwayat transaksi.',
    'hapus_gagal' => 'Gagal menghapus data petugas. Silakan coba kembali.'
];

if (
    is_string($status) &&
    isset($notifikasiHapus[$status])
) {
    $pesan = $notifikasiHapus[$status];
}

/*
|--------------------------------------------------------------------------
| PROSES TAMBAH PETUGAS
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($csrfToken, $token)
    ) {

        $pesan = 'Permintaan tidak valid. Silakan muat ulang halaman.';

    } else {

        $nama = $_POST['nama_petugas'] ?? null;
        $jabatan = $_POST['jabatan'] ?? null;
        $telepon = $_POST['no_telepon'] ?? null;
        $username = $_POST['username'] ?? null;
        $password = $_POST['password'] ?? null;

        if (
            !is_string($nama) ||
            !is_string($jabatan) ||
            !is_string($telepon) ||
            !is_string($username) ||
            !is_string($password)
        ) {

            $pesan = 'Format data yang dikirim tidak valid.';

        } else {

            $nama = trim($nama);
            $jabatan = trim($jabatan);
            $telepon = trim($telepon);
            $username = trim($username);

            $jabatanValid = [
                'Admin',
                'Supervisor',
                'Kasir',
                'Customer Service'
            ];

            if (
                $nama === '' ||
                $jabatan === '' ||
                $telepon === '' ||
                $username === '' ||
                $password === ''
            ) {

                $pesan = 'Semua kolom wajib diisi.';

            } elseif (!in_array($jabatan, $jabatanValid, true)) {

                $pesan = 'Jabatan yang dipilih tidak valid.';

            } elseif (strlen($nama) > 150) {

                $pesan = 'Nama petugas maksimal 150 karakter.';

            } elseif (strlen($telepon) > 30) {

                $pesan = 'Nomor telepon maksimal 30 karakter.';

            } elseif (strlen($username) > 100) {

                $pesan = 'Username maksimal 100 karakter.';

            } elseif (
                strlen($password) < 8 ||
                strlen($password) > 4096
            ) {

                $pesan = 'Password harus terdiri dari 8 sampai 4096 karakter.';

            } else {

                try {

                    /*
                    |--------------------------------------------------------------------------
                    | HASH PASSWORD
                    |--------------------------------------------------------------------------
                    */

                    $passwordHash = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    /*
                    |--------------------------------------------------------------------------
                    | INSERT DATA PETUGAS
                    |--------------------------------------------------------------------------
                    */

                    $stmt = $pdo->prepare("
                        INSERT INTO petugas (
                            nama_petugas,
                            jabatan,
                            no_telepon,
                            username,
                            password_hash
                        )
                        VALUES (
                            :nama,
                            :jabatan,
                            :telepon,
                            :username,
                            :password_hash
                        )
                    ");

                    $stmt->execute([
                        'nama' => $nama,
                        'jabatan' => $jabatan,
                        'telepon' => $telepon,
                        'username' => $username,
                        'password_hash' => $passwordHash
                    ]);

                    $pesan = 'Petugas berhasil ditambahkan!';

                    // Perbarui token setelah proses berhasil
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    $csrfToken = $_SESSION['csrf_token'];

                } catch (PDOException $e) {

                    if ($e->getCode() === '23505') {

                        $pesan = 'Username sudah digunakan. Gunakan username lain.';

                    } else {

                        error_log(
                            'Tambah petugas gagal: ' . $e->getMessage()
                        );

                        $pesan = 'Gagal menambahkan petugas. Silakan coba kembali.';
                    }
                }
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| AMBIL DAFTAR PETUGAS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        id_petugas,
        nama_petugas,
        jabatan,
        no_telepon,
        username
    FROM petugas
    ORDER BY id_petugas ASC
");

$daftarPetugas = $stmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Data Petugas - Teater Langka</title>

    <style>

        * {
            box-sizing: border-box;
            font-family: 'Segoe UI', Arial, sans-serif;
        }

        body {
            background: #F9F6BD;
            margin: 0;
            padding: 35px;
            color: #700143;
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
        }

        .back:hover {
            background: #CFD78C;
            color: #700143;
            transform: translateY(-2px);
        }

        /* FORM DAN TABEL */

        .form-container,
        .table-container {
            background: #FFFEEE;
            padding: 27px;
            border-radius: 16px;
            margin-bottom: 25px;
            box-shadow: 0 5px 25px rgba(112, 1, 67, 0.07);
            border: 1px solid #CFD78C;
        }

        .form-container h3,
        .table-container h3 {
            margin-top: 0;
            margin-bottom: 22px;
            color: #700143;
            font-size: 19px;
        }

        .form-container h3::after,
        .table-container h3::after {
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
            grid-template-columns: repeat(2, 1fr);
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

        .form-group input,
        .form-group select {
            padding: 13px 14px;
            border: 1px solid #CFD78C;
            border-radius: 9px;
            background: #FFFEEE;
            color: #700143;
            font-size: 14px;
            outline: none;
            transition: 0.2s;
        }

        .form-group input:focus,
        .form-group select:focus {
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
            background: #F9F6BD;
            border-left: 4px solid #700143;
            border-radius: 8px;
            color: #700143;
            font-size: 14px;
        }

        /* TABEL */

        .table-container {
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

        td:last-child {
            white-space: nowrap;
        }

        td:last-child a {
            display: inline-block;
            background: #CFD78C;
            color: #700143;
            padding: 8px 13px;
            border-radius: 7px;
            text-decoration: none;
            font-size: 12px;
            font-weight: 600;
            transition: 0.2s;
        }

        td:last-child a:hover {
            background: #700143;
            color: #F9F6BD;
        }

        td:last-child form {
            display: inline-block;
            margin-left: 5px;
        }

        td:last-child button {
            background: #700143;
            color: #F9F6BD;
            padding: 8px 13px;
            border: none;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: 0.2s;
        }

        td:last-child button:hover {
            background: #CFD78C;
            color: #700143;
        }

        .empty {
            text-align: center;
            color: #94899E;
            padding: 25px;
        }

        /* RESPONSIVE */

        @media (max-width: 650px) {

            body {
                padding: 18px;
            }

            .header {
                align-items: flex-start;
                flex-direction: column;
            }

            .header h1 {
                font-size: 25px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-container,
            .table-container {
                padding: 18px;
            }

        }

    </style>

</head>

<body>

<div class="container">

    <!-- HEADER -->

    <div class="header">

        <h1>Data Petugas</h1>

        <a href="../index.php" class="back">
            Kembali ke Dashboard
        </a>

    </div>


    <!-- FORM TAMBAH PETUGAS -->

    <div class="form-container">

        <h3>Tambah Petugas Baru</h3>

        <?php if ($pesan !== ''): ?>

            <div class="pesan">
                <?= htmlspecialchars($pesan, ENT_QUOTES, 'UTF-8') ?>
            </div>

        <?php endif; ?>


        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
            >

            <div class="form-grid">

                <div class="form-group">

                    <label for="nama_petugas">
                        Nama Petugas
                    </label>

                    <input
                        type="text"
                        id="nama_petugas"
                        name="nama_petugas"
                        maxlength="150"
                        required
                    >

                </div>


                <div class="form-group">

                    <label for="jabatan">
                        Jabatan
                    </label>

                    <select
                        id="jabatan"
                        name="jabatan"
                        required
                    >

                        <option value="">Pilih Jabatan</option>

                        <option value="Admin">Admin</option>

                        <option value="Supervisor">Supervisor</option>

                        <option value="Kasir">Kasir</option>

                        <option value="Customer Service">
                            Customer Service
                        </option>

                    </select>

                </div>


                <div class="form-group">

                    <label for="no_telepon">
                        Nomor Telepon
                    </label>

                    <input
                        type="text"
                        id="no_telepon"
                        name="no_telepon"
                        maxlength="30"
                        required
                    >

                </div>


                <div class="form-group">

                    <label for="username">
                        Username
                    </label>

                    <input
                        type="text"
                        id="username"
                        name="username"
                        maxlength="100"
                        required
                    >

                </div>


                <div class="form-group">

                    <label for="password">
                        Password
                    </label>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        minlength="8"
                        maxlength="4096"
                        autocomplete="new-password"
                        required
                    >

                </div>

            </div>


            <button type="submit" class="btn-tambah">
                + Tambah Petugas
            </button>

        </form>

    </div>


    <!-- TABEL DAFTAR PETUGAS -->

    <div class="table-container">

        <h3>Daftar Petugas Teater Langka</h3>

        <table>

            <thead>

                <tr>
                    <th>ID</th>
                    <th>Nama Petugas</th>
                    <th>Jabatan</th>
                    <th>No. Telepon</th>
                    <th>Username</th>
                    <th>Aksi</th>
                </tr>

            </thead>


            <tbody>

                <?php if (count($daftarPetugas) > 0): ?>

                    <?php foreach ($daftarPetugas as $petugas): ?>

                        <tr>

                            <td>
                                <?= htmlspecialchars((string) $petugas['id_petugas'], ENT_QUOTES, 'UTF-8') ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($petugas['nama_petugas'], ENT_QUOTES, 'UTF-8') ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($petugas['jabatan'], ENT_QUOTES, 'UTF-8') ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($petugas['no_telepon'], ENT_QUOTES, 'UTF-8') ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($petugas['username'] ?? '-', ENT_QUOTES, 'UTF-8') ?>
                            </td>

                            <td>

                                <a href="edit_petugas.php?id=<?= (int) $petugas['id_petugas'] ?>">
                                    Edit
                                </a>

                                <form
                                    method="POST"
                                    action="hapus_petugas.php"
                                    class="form-hapus"
                                    onsubmit="return confirm('Yakin ingin menghapus petugas ini?');"
                                    style="display:inline;"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="id_petugas"
                                        value="<?= (int) $petugas['id_petugas'] ?>"
                                    >

                                    <button type="submit" class="btn-hapus">
                                        Hapus
                                    </button>

                                </form>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="6" class="empty">
                            Belum ada data petugas.
                        </td>

                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

</body>
</html>
