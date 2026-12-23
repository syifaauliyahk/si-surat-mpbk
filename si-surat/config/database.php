<?php
/*
// Koneksi database (PDO)
$db_host = '127.0.0.1';
$db_port = 4306;        
$db_name = 'si_surat';
$db_user = 'root';
$db_pass = '';         

try {
    $pdo = new PDO(
        "mysql:host=$db_host;port=$db_port;dbname=$db_name;charset=utf8mb4",
        $db_user,
        $db_pass,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    die('Koneksi database gagal: ' . $e->getMessage());
}
*/

<?php
// Koneksi database (PDO).
// Nilai bawaan cocok untuk XAMPP standar. Bila port/kata sandi MySQL Anda berbeda,
// JANGAN ubah berkas ini: salin config/database.local.example.php menjadi
// config/database.local.php lalu ubah nilainya di sana (berkas itu tidak ikut ke GitHub).
$db_host = '127.0.0.1';
$db_port = 3306;
$db_name = 'si_surat';
$db_user = 'root';
$db_pass = '';          // bawaan XAMPP: kosong

if (is_file(__DIR__ . '/database.local.php')) {
    require __DIR__ . '/database.local.php';
}

try {
    $pdo = new PDO(
        "mysql:host=$db_host;port=$db_port;dbname=$db_name;charset=utf8mb4",
        $db_user,
        $db_pass,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    die('Koneksi database gagal: ' . $e->getMessage());
}