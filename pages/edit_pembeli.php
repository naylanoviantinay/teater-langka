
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

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

/*
|--------------------------------------------------------------------------
| VALIDASI ID PEMBELI
|--------------------------------------------------------------------------
*/

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header('Location: pembeli.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| AMBIL DATA PEMBELI
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        id_pembeli,
        nama_pembeli,
        email,
        no_telepon
    FROM pembeli
    WHERE id_pembeli = :id
");

$stmt->execute([
    'id' => $id
]);

$pembeli = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$pembeli) {
    header('Location: pembeli.php?status=edit_gagal');
    exit;
}

$pesan = '';
$jenisPesan = '';

/*
|--------------------------------------------------------------------------
| PROSES EDIT PEMBELI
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

    } elseif (!hash_equals($csrfToken, $token)) {

        $pesan = 'Permintaan tidak valid. Silakan muat ulang halaman.';

    } else {

        $nama = trim($nama);
        $email = trim($email);
        $noTelepon = trim($noTelepon);

        /*
        |--------------------------------------------------------------------------
        | VALIDASI DATA
        |--------------------------------------------------------------------------
        */

        if ($nama === '' || $email === '' || $noTelepon === '') {

            $pesan = 'Semua kolom wajib diisi.';

        } elseif (mb_strlen($nama, 'UTF-8') > 100) {

            $pesan = 'Nama pembeli maksimal 100 karakter.';

        } elseif (mb_strlen($email, 'UTF-8') > 100) {

            $pesan = 'Email maksimal 100 karakter.';

        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $pesan = 'Format email tidak valid.';

        } elseif (strlen($noTelepon) > 15) {

            $pesan = 'Nomor telepon maksimal 15 karakter.';

        } else {

            /*
            |--------------------------------------------------------------------------
            | UPDATE DATABASE
            |--------------------------------------------------------------------------
            */

            try {

                $pdo->beginTransaction();

                /*
                |--------------------------------------------------------------------------
                | KUNCI DATA PEMBELI
                |--------------------------------------------------------------------------
                */

                $stmt = $pdo->prepare("
                    SELECT id_pembeli
                    FROM pembeli
                    WHERE id_pembeli = :id
                    FOR UPDATE
                ");

                $stmt->execute([
                    'id' => $id
                ]);

                if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
                    throw new RuntimeException(
                        'Data pembeli tidak ditemukan.'
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | UPDATE DATA PEMBELI
                |--------------------------------------------------------------------------
                */

                $stmt = $pdo->prepare("
                    UPDATE pembeli
                    SET
                        nama_pembeli = :nama,
                        email = :email,
                        no_telepon = :no_telepon
                    WHERE id_pembeli = :id
                ");

                $stmt->execute([
                    'nama' => $nama,
                    'email' => $email,
                    'no_telepon' => $noTelepon,
                    'id' => $id
                ]);

                $pdo->commit();

                /*
                |--------------------------------------------------------------------------
                | ROTASI CSRF TOKEN
                |--------------------------------------------------------------------------
                */

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header('Location: pembeli.php?status=edit_berhasil');
                exit;

            /*
            |--------------------------------------------------------------------------
            | TANGANI ERROR DATABASE TERLEBIH DAHULU
            |--------------------------------------------------------------------------
            */

            } catch (PDOException $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $sqlState = $e->errorInfo[0] ?? $e->getCode();

                if ($sqlState === '23505') {

                    $pesan = 'Email sudah digunakan oleh pembeli lain.';

                } else {

                    error_log(
                        'Edit pembeli gagal: ' . $e->getMessage()
                    );

                    $pesan = 'Terjadi kesalahan saat mengubah data pembeli.';
                }

            } catch (RuntimeException $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $pesan = $e->getMessage();

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log(
                    'Edit pembeli gagal: ' . $e->getMessage()
                );

                $pesan = 'Terjadi kesalahan saat mengubah data pembeli.';
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | PERTAHANKAN INPUT FORM
    |--------------------------------------------------------------------------
    */

    if (isset($nama) && is_string($nama)) {
        $pembeli['nama_pembeli'] = $nama;
    }

    if (isset($email) && is_string($email)) {
        $pembeli['email'] = $email;
    }

    if (isset($noTelepon) && is_string($noTelepon)) {
        $pembeli['no_telepon'] = $noTelepon;
    }

    if ($pesan !== '') {
        $jenisPesan = 'error';
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Pembeli - Teater Langka</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            background: #F9F6BD;
            color: #700143;
            min-height: 100vh;
            padding: 35px;
        }

        .container {
            max-width: 650px;
            margin: 30px auto;
            background: #FFFEEE;
            border: 1px solid #CFD78C;
            border-radius: 16px;
            padding: 30px;
            box-shadow: 0 8px 28px rgba(112, 1, 67, 0.08);
        }

        h1 {
            color: #700143;
            font-size: 26px;
            margin-bottom: 25px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-bottom: 19px;
        }

        label {
            color: #700143;
            font-size: 13px;
            font-weight: 600;
        }

        input {
            padding: 13px;
            border: 1px solid #CFD78C;
            border-radius: 9px;
            background: #FFFEEE;
            color: #700143;
            font-size: 14px;
            outline: none;
            width: 100%;
        }

        input:focus {
            border-color: #700143;
            box-shadow: 0 0 0 3px rgba(112, 1, 67, 0.12);
        }

        .aksi {
            display: flex;
            gap: 10px;
            margin-top: 25px;
        }

        button,
        .kembali {
            padding: 12px 20px;
            border: none;
            border-radius: 9px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
        }

        button {
            background: #700143;
            color: #F9F6BD;
        }

        button:hover {
            background: #CFD78C;
            color: #700143;
        }

        .kembali {
            background: #CFD78C;
            color: #700143;
        }

        .kembali:hover {
            background: #700143;
            color: #F9F6BD;
        }

        .pesan {
            padding: 13px;
            border-radius: 8px;
            margin-bottom: 18px;
            font-size: 13px;
        }

        .error {
            background: #F8D7DA;
            color: #842029;
        }

        @media (max-width: 600px) {
            body {
                padding: 15px;
            }

            .container {
                padding: 22px;
            }

            .aksi {
                flex-direction: column;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <h1>Edit Data Pembeli</h1>

    <?php if ($pesan !== ''): ?>
        <div class="pesan <?= e($jenisPesan) ?>">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="edit_pembeli.php?id=<?= e($id) ?>">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e($_SESSION['csrf_token']) ?>"
        >

        <div class="form-group">

            <label for="nama_pembeli">Nama Pembeli</label>

            <input
                type="text"
                id="nama_pembeli"
                name="nama_pembeli"
                maxlength="100"
                value="<?= e($pembeli['nama_pembeli']) ?>"
                required
            >

        </div>

        <div class="form-group">

            <label for="email">Email</label>

            <input
                type="email"
                id="email"
                name="email"
                maxlength="100"
                value="<?= e($pembeli['email']) ?>"
                required
            >

        </div>

        <div class="form-group">

            <label for="no_telepon">Nomor Telepon</label>

            <input
                type="text"
                id="no_telepon"
                name="no_telepon"
                maxlength="15"
                value="<?= e($pembeli['no_telepon']) ?>"
                required
            >

        </div>

        <div class="aksi">

            <button type="submit">
                Simpan Perubahan
            </button>

            <a href="pembeli.php" class="kembali">
                Kembali
            </a>

        </div>

    </form>

</div>

</body>
</html>
