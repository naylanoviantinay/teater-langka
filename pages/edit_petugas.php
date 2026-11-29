
<?php

require_once __DIR__ . '/../includes/auth.php';

cekAkses('Data Petugas');

require_once __DIR__ . '/../config/database.php';

$pesan = '';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

/*
|--------------------------------------------------------------------------
| VALIDASI ID PETUGAS
|--------------------------------------------------------------------------
*/

if (!$id || $id < 1) {
    header('Location: petugas.php');
    exit;
}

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
| AMBIL DATA PETUGAS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        id_petugas,
        nama_petugas,
        jabatan,
        no_telepon,
        username
    FROM petugas
    WHERE id_petugas = :id
");

$stmt->execute([
    'id' => $id
]);

$petugas = $stmt->fetch();

if (!$petugas) {
    header('Location: petugas.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| PROSES EDIT PETUGAS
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

            $daftarJabatan = [
                'Admin',
                'Supervisor',
                'Kasir',
                'Customer Service'
            ];

            /*
            |--------------------------------------------------------------------------
            | VALIDASI INPUT
            |--------------------------------------------------------------------------
            */

            if (
                $nama === '' ||
                $jabatan === '' ||
                $telepon === '' ||
                $username === ''
            ) {

                $pesan = 'Nama, jabatan, nomor telepon, dan username wajib diisi.';

            } elseif (!in_array($jabatan, $daftarJabatan, true)) {

                $pesan = 'Jabatan yang dipilih tidak valid.';

            } elseif (strlen($nama) > 150) {

                $pesan = 'Nama petugas maksimal 150 karakter.';

            } elseif (strlen($telepon) > 30) {

                $pesan = 'Nomor telepon maksimal 30 karakter.';

            } elseif (strlen($username) > 100) {

                $pesan = 'Username maksimal 100 karakter.';

            } elseif (
                $password !== '' &&
                (
                    strlen($password) < 8 ||
                    strlen($password) > 4096
                )
            ) {

                $pesan = 'Password baru harus terdiri dari 8 sampai 4096 karakter.';

            } else {

                try {

                    $pdo->beginTransaction();

                    /*
                    |--------------------------------------------------------------------------
                    | KUNCI DATA PETUGAS
                    |--------------------------------------------------------------------------
                    */

                    $stmt = $pdo->prepare("
                        SELECT id_petugas, jabatan
                        FROM petugas
                        WHERE id_petugas = :id
                        FOR UPDATE
                    ");

                    $stmt->execute([
                        'id' => $id
                    ]);

                    $dataLama = $stmt->fetch();

                    if (!$dataLama) {

                        throw new RuntimeException(
                            'Data petugas tidak ditemukan.'
                        );
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | LINDUNGI JABATAN AKUN SENDIRI
                    |--------------------------------------------------------------------------
                    */

                    if (
                        (int) $_SESSION['id_petugas'] === (int) $id &&
                        $jabatan !== $dataLama['jabatan']
                    ) {

                        throw new RuntimeException(
                            'Kamu tidak dapat mengubah jabatan akun sendiri.'
                        );
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | UPDATE DATA PETUGAS
                    |--------------------------------------------------------------------------
                    */

                    if ($password !== '') {

                        $passwordHash = password_hash(
                            $password,
                            PASSWORD_DEFAULT
                        );

                        if ($passwordHash === false) {
                            throw new RuntimeException(
                                'Gagal memproses password baru.'
                            );
                        }

                        $stmt = $pdo->prepare("
                            UPDATE petugas
                            SET
                                nama_petugas = :nama,
                                jabatan = :jabatan,
                                no_telepon = :telepon,
                                username = :username,
                                password_hash = :password_hash
                            WHERE id_petugas = :id
                        ");

                        $parameter = [
                            'nama' => $nama,
                            'jabatan' => $jabatan,
                            'telepon' => $telepon,
                            'username' => $username,
                            'password_hash' => $passwordHash,
                            'id' => $id
                        ];

                    } else {

                        $stmt = $pdo->prepare("
                            UPDATE petugas
                            SET
                                nama_petugas = :nama,
                                jabatan = :jabatan,
                                no_telepon = :telepon,
                                username = :username
                            WHERE id_petugas = :id
                        ");

                        $parameter = [
                            'nama' => $nama,
                            'jabatan' => $jabatan,
                            'telepon' => $telepon,
                            'username' => $username,
                            'id' => $id
                        ];
                    }

                    $stmt->execute($parameter);

                    $pdo->commit();

                    /*
                    |--------------------------------------------------------------------------
                    | PERBARUI SESSION JIKA MENGEDIT AKUN SENDIRI
                    |--------------------------------------------------------------------------
                    */

                    if ((int) $_SESSION['id_petugas'] === (int) $id) {
                        $_SESSION['nama_petugas'] = $nama;
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | PERBARUI TOKEN CSRF
                    |--------------------------------------------------------------------------
                    */

                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    header('Location: petugas.php?status=edit_berhasil');
                    exit;

                } catch (RuntimeException $e) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    $pesan = $e->getMessage();

                } catch (PDOException $e) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    if ($e->getCode() === '23505') {

                        $pesan = 'Username sudah digunakan. Gunakan username lain.';

                    } else {

                        error_log(
                            'Edit petugas gagal: ' . $e->getMessage()
                        );

                        $pesan = 'Gagal mengubah data petugas. Silakan coba kembali.';
                    }

                } catch (Throwable $e) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    error_log(
                        'Edit petugas error: ' . $e->getMessage()
                    );

                    $pesan = 'Terjadi kesalahan. Silakan coba kembali.';
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | PERTAHANKAN INPUT JIKA VALIDASI GAGAL
        |--------------------------------------------------------------------------
        */

        if ($pesan !== '') {

            if (isset($nama) && is_string($nama)) {
                $petugas['nama_petugas'] = $nama;
            }

            if (isset($jabatan) && is_string($jabatan)) {
                $petugas['jabatan'] = $jabatan;
            }

            if (isset($telepon) && is_string($telepon)) {
                $petugas['no_telepon'] = $telepon;
            }

            if (isset($username) && is_string($username)) {
                $petugas['username'] = $username;
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Petugas - Teater Langka</title>

    <style>

        * {
            box-sizing: border-box;
            font-family: 'Segoe UI', Arial, sans-serif;
        }

        body {
            background: #F9F6BD;
            color: #700143;
            margin: 0;
            padding: 30px;
        }

        .container {
            max-width: 650px;
            margin: auto;
            background: #FFFEEE;
            border: 1px solid #CFD78C;
            border-radius: 18px;
            box-shadow: 0 8px 28px rgba(112, 1, 67, 0.08);
            padding: 30px;
        }

        h1 {
            color: #700143;
            font-size: 27px;
            margin-top: 0;
            margin-bottom: 25px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 7px;
            margin-bottom: 16px;
        }

        .form-group label {
            color: #700143;
            font-size: 13px;
            font-weight: 600;
        }

        input,
        select {
            width: 100%;
            background: #FFFEEE;
            border: 1px solid #CFD78C;
            border-radius: 9px;
            color: #700143;
            padding: 13px;
            font-size: 14px;
            outline: none;
            transition: 0.2s;
        }

        input:focus,
        select:focus {
            border-color: #700143;
            box-shadow: 0 0 0 3px rgba(112, 1, 67, 0.12);
        }

        .pesan {
            background: #F9F6BD;
            border-left: 4px solid #700143;
            border-radius: 8px;
            color: #700143;
            padding: 13px;
            margin-bottom: 18px;
            font-size: 13px;
        }

        .aksi {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 22px;
        }

        button,
        .back {
            display: inline-block;
            padding: 12px 20px;
            border: none;
            border-radius: 9px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: 0.2s;
        }

        button {
            background: #700143;
            color: #F9F6BD;
        }

        button:hover {
            background: #CFD78C;
            color: #700143;
        }

        .back {
            background: #CFD78C;
            color: #700143;
        }

        .back:hover {
            background: #700143;
            color: #F9F6BD;
        }

        .keterangan {
            font-size: 11px;
            color: #806D78;
            margin-top: 3px;
        }

        @media (max-width: 600px) {

            body {
                padding: 18px;
            }

            .container {
                padding: 20px;
            }

            h1 {
                font-size: 23px;
            }

        }

    </style>

</head>

<body>

<div class="container">

    <h1>Edit Data Petugas</h1>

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


        <div class="form-group">

            <label for="nama_petugas">
                Nama Petugas
            </label>

            <input
                type="text"
                id="nama_petugas"
                name="nama_petugas"
                maxlength="150"
                value="<?= htmlspecialchars($petugas['nama_petugas'], ENT_QUOTES, 'UTF-8') ?>"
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

                <?php foreach (
                    ['Admin', 'Supervisor', 'Kasir', 'Customer Service']
                    as $opsiJabatan
                ): ?>

                    <option
                        value="<?= htmlspecialchars($opsiJabatan, ENT_QUOTES, 'UTF-8') ?>"
                        <?= $petugas['jabatan'] === $opsiJabatan ? 'selected' : '' ?>
                    >
                        <?= htmlspecialchars($opsiJabatan, ENT_QUOTES, 'UTF-8') ?>
                    </option>

                <?php endforeach; ?>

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
                value="<?= htmlspecialchars($petugas['no_telepon'], ENT_QUOTES, 'UTF-8') ?>"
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
                value="<?= htmlspecialchars($petugas['username'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                required
            >

        </div>


        <div class="form-group">

            <label for="password">
                Password Baru (Opsional)
            </label>

            <input
                type="password"
                id="password"
                name="password"
                minlength="8"
                maxlength="4096"
                autocomplete="new-password"
                placeholder="Kosongkan jika tidak ingin mengganti password"
            >

            <div class="keterangan">
                Password lama tidak akan berubah jika kolom ini dikosongkan.
            </div>

        </div>


        <div class="aksi">

            <button type="submit">
                Simpan Perubahan
            </button>

            <a href="petugas.php" class="back">
                Batal
            </a>

        </div>

    </form>

</div>

</body>
</html>
