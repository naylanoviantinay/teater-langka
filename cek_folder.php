
<?php

$folder = __DIR__ . '/pages';

echo "<h3>Pengecekan folder pages</h3>";

echo "Lokasi folder: " . realpath($folder);

echo "<h3>Isi folder:</h3>";

echo "<pre>";
print_r(scandir($folder));
echo "</pre>";

echo "<h3>Lokasi petugas.php:</h3>";

var_dump(realpath($folder . '/petugas.php'));

echo '<br><a href="pages/petugas.php">BUKA HALAMAN PETUGAS</a>';