
<?php

/*
|--------------------------------------------------------------------------
| DAFTAR HAK AKSES BERDASARKAN JABATAN
|--------------------------------------------------------------------------
*/

$hakAkses = [

    'Admin' => [
        'Dashboard',
        'Data Pembeli',
        'Data Petugas',
        'Data Tiket',
        'Batch Tiket',
        'Transaksi Penjualan',
        'Pembayaran',
        'Data Promo',
        'Tiket Terbit',
        'Laporan Penjualan'
    ],

    'Supervisor' => [
        'Dashboard',
        'Data Pembeli',
        'Data Tiket',
        'Batch Tiket',
        'Transaksi Penjualan',
        'Pembayaran',
        'Data Promo',
        'Tiket Terbit',
        'Laporan Penjualan'
    ],

    'Kasir' => [
        'Dashboard',
        'Data Pembeli',
        'Transaksi Penjualan',
        'Pembayaran',
        'Tiket Terbit'
    ],

    'Customer Service' => [
        'Dashboard',
        'Data Pembeli',
        'Data Tiket',
        'Batch Tiket',
        'Transaksi Penjualan',
        'Pembayaran',
        'Data Promo',
        'Tiket Terbit'
    ]

];

/*
|--------------------------------------------------------------------------
| MENGAMBIL JABATAN AKTIF
|--------------------------------------------------------------------------
*/

$jabatanAktif = $_SESSION['jabatan'] ?? '';

/*
|--------------------------------------------------------------------------
| VALIDASI JABATAN DAN MENENTUKAN MENU
|--------------------------------------------------------------------------
*/

if (
    !is_string($jabatanAktif) ||
    !array_key_exists($jabatanAktif, $hakAkses)
) {

    $menuDiizinkan = [];

} else {

    $menuDiizinkan = $hakAkses[$jabatanAktif];
}
