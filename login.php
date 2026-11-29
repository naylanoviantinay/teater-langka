
<?php

/*
|--------------------------------------------------------------------------
| PENGATURAN ERROR
|--------------------------------------------------------------------------
*/

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');

error_reporting(E_ALL);

/*
|--------------------------------------------------------------------------
| SESSION
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {

    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');

    session_start();
}

/*
|--------------------------------------------------------------------------
| DATABASE
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/config/database.php';

/*
|--------------------------------------------------------------------------
| VARIABEL
|--------------------------------------------------------------------------
*/

$error = '';
$usernameInput = '';

/*
|--------------------------------------------------------------------------
| TOKEN CSRF
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/*
|--------------------------------------------------------------------------
| PROSES LOGIN
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($username) ||
        !is_string($password) ||
        !is_string($csrfToken)
    ) {

        $error = 'Username atau password salah.';

    } elseif (
        !hash_equals($_SESSION['csrf_token'], $csrfToken)
    ) {

        $error = 'Permintaan tidak valid. Silakan muat ulang halaman.';

    } else {

        $username = trim($username);
        $usernameInput = $username;

        /*
        |--------------------------------------------------------------------------
        | VALIDASI INPUT
        |--------------------------------------------------------------------------
        */

        if (
            $username === '' ||
            $password === '' ||
            strlen($username) > 100 ||
            strlen($password) > 4096
        ) {

            $error = 'Username atau password salah.';

        } else {

            try {

                /*
                |--------------------------------------------------------------------------
                | MENGAMBIL DATA PETUGAS
                |--------------------------------------------------------------------------
                */

                $sql = "
                    SELECT
                        id_petugas,
                        nama_petugas,
                        jabatan,
                        username,
                        password_hash
                    FROM petugas
                    WHERE username = :username
                    LIMIT 1
                ";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    'username' => $username
                ]);

                $petugas = $stmt->fetch(PDO::FETCH_ASSOC);

                /*
                |--------------------------------------------------------------------------
                | VERIFIKASI PASSWORD
                |--------------------------------------------------------------------------
                */

                if (
                    $petugas &&
                    !empty($petugas['password_hash']) &&
                    password_verify(
                        $password,
                        $petugas['password_hash']
                    )
                ) {

                    /*
                    |--------------------------------------------------------------------------
                    | REGENERASI SESSION
                    |--------------------------------------------------------------------------
                    */

                    if (!session_regenerate_id(true)) {

                        throw new RuntimeException(
                            'Gagal memperbarui session login.'
                        );
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | MENYIMPAN SESSION PETUGAS
                    |--------------------------------------------------------------------------
                    */

                    $_SESSION['id_petugas'] = (int) $petugas['id_petugas'];

                    $_SESSION['nama_petugas'] = $petugas['nama_petugas'];

                    $_SESSION['jabatan'] = $petugas['jabatan'];

                    // Memperbarui token CSRF
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    /*
                    |--------------------------------------------------------------------------
                    | REDIRECT DASHBOARD
                    |--------------------------------------------------------------------------
                    */

                    header('Location: index.php');
                    exit;

                } else {

                    $error = 'Username atau password salah.';
                }

            } catch (Throwable $e) {

                error_log(
                    'Kesalahan proses login: ' . $e->getMessage()
                );

                $error = 'Terjadi kesalahan sistem. Silakan coba kembali.';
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

    <title>Login | Teater Langka</title>

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            font-family: Arial, sans-serif;
            background: #F9F6BD;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 30px;
            color: #700143;
        }

        .login-container {
            width: 100%;
            max-width: 1050px;
            min-height: 620px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            background: #FFFEEE;
            border-radius: 22px;
            overflow: hidden;
            box-shadow: 0 20px 60px rgba(112, 1, 67, 0.15);
        }

        /* PANEL KIRI */

        .brand-panel {
            background: #700143;
            color: #FFFEEE;
            padding: 65px 55px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
            overflow: hidden;
        }

        .brand-panel::before {
            content: "";
            position: absolute;
            width: 330px;
            height: 330px;
            border: 1px solid rgba(249, 246, 189, 0.2);
            border-radius: 50%;
            right: -120px;
            top: 80px;
        }

        .brand-panel::after {
            content: "";
            position: absolute;
            width: 230px;
            height: 230px;
            border: 1px solid rgba(249, 246, 189, 0.2);
            border-radius: 50%;
            right: -70px;
            top: 130px;
        }

        .brand-content {
            position: relative;
            z-index: 1;
        }

        .brand-label {
            display: inline-block;
            color: #CFD78C;
            font-size: 12px;
            font-weight: bold;
            letter-spacing: 3px;
            margin-bottom: 25px;
        }

        .brand-title {
            font-size: 43px;
            line-height: 1.15;
            letter-spacing: 1px;
            margin-bottom: 20px;
        }

        .brand-title span {
            color: #CFD78C;
        }

        .brand-description {
            font-size: 15px;
            line-height: 1.8;
            color: #E9DDE5;
            max-width: 340px;
        }

        .brand-decoration {
            margin-top: 65px;
            width: 75px;
            height: 5px;
            background: #CFD78C;
            border-radius: 10px;
        }

        .brand-footer {
            position: relative;
            z-index: 1;
            font-size: 12px;
            color: #D8C3D0;
            line-height: 1.7;
        }

        /* PANEL KANAN */

        .form-panel {
            padding: 65px 60px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .form-heading {
            margin-bottom: 35px;
        }

        .form-heading .eyebrow {
            color: #9A6481;
            font-size: 12px;
            font-weight: bold;
            letter-spacing: 2px;
            margin-bottom: 13px;
        }

        .form-heading h2 {
            font-size: 30px;
            margin-bottom: 12px;
        }

        .form-heading p {
            color: #806D78;
            font-size: 14px;
            line-height: 1.6;
        }

        .form-group {
            margin-bottom: 22px;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: bold;
            margin-bottom: 9px;
        }

        .form-group input {
            width: 100%;
            padding: 15px 16px;
            border: 1px solid #D9D9B7;
            border-radius: 9px;
            background: #FFFEEE;
            color: #700143;
            font-size: 14px;
            outline: none;
            transition: 0.2s;
        }

        .form-group input:focus {
            border-color: #700143;
            box-shadow: 0 0 0 3px rgba(112, 1, 67, 0.08);
        }

        .form-group input::placeholder {
            color: #B5A5AE;
        }

        .error-message {
            background: #FCE4E4;
            color: #A12626;
            padding: 13px 15px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 22px;
            border-left: 4px solid #A12626;
        }

        .login-button {
            width: 100%;
            padding: 15px;
            background: #700143;
            color: #FFFEEE;
            border: none;
            border-radius: 9px;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.25s;
            margin-top: 8px;
        }

        .login-button:hover {
            background: #8A155C;
            transform: translateY(-2px);
            box-shadow: 0 7px 18px rgba(112, 1, 67, 0.18);
        }

        .form-note {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #EAE9D6;
            color: #9A8791;
            font-size: 12px;
            line-height: 1.7;
            text-align: center;
        }

        @media (max-width: 768px) {

            body {
                padding: 15px;
            }

            .login-container {
                grid-template-columns: 1fr;
                max-width: 450px;
            }

            .brand-panel {
                padding: 40px 35px;
                min-height: 270px;
            }

            .brand-title {
                font-size: 34px;
            }

            .brand-description {
                font-size: 13px;
            }

            .brand-decoration {
                margin-top: 25px;
            }

            .brand-footer {
                margin-top: 30px;
            }

            .form-panel {
                padding: 40px 30px;
            }
        }

    </style>

</head>

<body>

    <div class="login-container">

        <!-- PANEL KIRI -->

        <div class="brand-panel">

            <div class="brand-content">

                <div class="brand-label">
                    THEATER MANAGEMENT SYSTEM
                </div>

                <h1 class="brand-title">
                    TEATER<br>
                    <span>LANGKA.</span>
                </h1>

                <p class="brand-description">
                    Setiap cerita memiliki panggungnya.
                    Setiap pertunjukan memiliki kisahnya.
                    Kelola pengalaman teater dalam satu tempat.
                </p>

                <div class="brand-decoration"></div>

            </div>

            <div class="brand-footer">

                © <?= date('Y') ?> Teater Langka.<br>
                All rights reserved.

            </div>

        </div>

        <!-- PANEL KANAN -->

        <div class="form-panel">

            <div class="form-heading">

                <div class="eyebrow">
                    WELCOME BACK
                </div>

                <h2>Login Petugas</h2>

                <p>
                    Silakan masuk menggunakan akun petugas
                    untuk mengakses sistem Teater Langka.
                </p>

            </div>

            <!-- PESAN ERROR -->

            <?php if ($error !== ''): ?>

                <div class="error-message">
                    <?= htmlspecialchars(
                        $error,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </div>

            <?php endif; ?>

            <!-- FORM LOGIN -->

            <form method="POST" action="">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars(
                        $_SESSION['csrf_token'],
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                >

                <div class="form-group">

                    <label for="username">
                        Username
                    </label>

                    <input
                        type="text"
                        id="username"
                        name="username"
                        placeholder="Masukkan username"
                        autocomplete="username"
                        maxlength="100"
                        value="<?= htmlspecialchars(
                            $usernameInput,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>"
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
                        placeholder="Masukkan password"
                        autocomplete="current-password"
                        maxlength="4096"
                        required
                    >

                </div>

                <button
                    type="submit"
                    class="login-button"
                >
                    Masuk ke Dashboard
                </button>

            </form>

            <div class="form-note">

                Halaman ini hanya dapat diakses oleh petugas
                yang memiliki akun Teater Langka.

            </div>

        </div>

    </div>

</body>

</html>
