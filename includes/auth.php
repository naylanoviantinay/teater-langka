
<?php

/*
|--------------------------------------------------------------------------
| SESSION
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {

    // Pengaturan keamanan cookie session
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');

    session_start();
}

/*
|--------------------------------------------------------------------------
| VALIDASI SESSION LOGIN
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION['id_petugas']) ||
    !filter_var(
        $_SESSION['id_petugas'],
        FILTER_VALIDATE_INT
    ) ||
    (int) $_SESSION['id_petugas'] <= 0 ||
    !isset($_SESSION['jabatan']) ||
    !is_string($_SESSION['jabatan'])
) {

    // Hapus seluruh data session
    $_SESSION = [];

    // Hapus cookie session jika tersedia
    if (ini_get('session.use_cookies')) {

        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax'
            ]
        );
    }

    session_destroy();

    // Menentukan lokasi login
    $scriptPath = str_replace(
        '\\',
        '/',
        $_SERVER['SCRIPT_NAME'] ?? ''
    );

    $basePath = (
        strpos($scriptPath, '/pages/') !== false
    ) ? '../' : '';

    header('Location: ' . $basePath . 'login.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| KONFIGURASI HAK AKSES
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/akses.php';

/*
|--------------------------------------------------------------------------
| PEMERIKSAAN HAK AKSES MENU
|--------------------------------------------------------------------------
*/

function cekAkses($namaMenu)
{
    global $menuDiizinkan;

    if (
        !is_string($namaMenu) ||
        !isset($menuDiizinkan) ||
        !is_array($menuDiizinkan) ||
        !in_array($namaMenu, $menuDiizinkan, true)
    ) {

        http_response_code(403);

        exit(
            '403 - Kamu tidak memiliki izin untuk mengakses halaman ini.'
        );
    }
}
