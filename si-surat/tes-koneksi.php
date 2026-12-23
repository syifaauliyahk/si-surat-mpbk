<?php
require __DIR__ . '/config/database.php';

echo '<h2>Tes Koneksi SI-Surat</h2>';
echo '<p style="color:green"><b>Koneksi ke database berhasil.</b></p>';

$tabel = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
echo '<p>Tabel ditemukan (' . count($tabel) . '): ' . implode(', ', $tabel) . '</p>';

echo '<p>Bagian: ';
foreach ($pdo->query('SELECT nama_bagian FROM bagian') as $b) {
    echo $b['nama_bagian'] . ' ';
}
echo '</p>';

$p = $pdo->query('SELECT * FROM penomoran')->fetch();
echo '<p>Nomor terakhir tahun ' . $p['tahun'] . ': ' . $p['no_terakhir']
   . ' (surat berikutnya: ' . ($p['no_terakhir'] + 1) . ')</p>';