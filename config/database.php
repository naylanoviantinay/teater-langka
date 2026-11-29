
<?php

/*
|--------------------------------------------------------------------------
| KONFIGURASI DATABASE
|--------------------------------------------------------------------------
| Hosting: menggunakan environment variables.
| Lokal: menggunakan config/database.local.php.
|--------------------------------------------------------------------------
*/

$localConfigPath = __DIR__ . '/database.local.php';

$localConfig = [];

if (is_file($localConfigPath)) {
    $localConfig = require $localConfigPath;

    if (!is_array($localConfig)) {
        $localConfig = [];
    }
}

/*
|--------------------------------------------------------------------------
| AMBIL KONFIGURASI
|--------------------------------------------------------------------------
*/

$host = getenv('DB_HOST') ?: ($localConfig['host'] ?? 'localhost');
$port = getenv('DB_PORT') ?: ($localConfig['port'] ?? '5432');
$dbname = getenv('DB_NAME') ?: ($localConfig['dbname'] ?? 'teater_langka');
$username = getenv('DB_USER') ?: ($localConfig['username'] ?? 'postgres');
$password = getenv('DB_PASSWORD');

if ($password === false) {
    $password = $localConfig['password'] ?? '';
}

/*
|--------------------------------------------------------------------------
| KONEKSI PDO POSTGRESQL
|--------------------------------------------------------------------------
*/

try {

    $pdo = new PDO(
        "pgsql:host=$host;port=$port;dbname=$dbname",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

    $pdo->exec("SET NAMES 'UTF8'");

} catch (PDOException $e) {

    error_log('Database connection error: ' . $e->getMessage());

    http_response_code(500);
    exit('Koneksi database gagal. Silakan hubungi administrator.');

}
