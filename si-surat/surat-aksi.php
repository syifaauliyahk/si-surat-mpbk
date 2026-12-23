<?php
// surat-aksi.php - Batalkan / Pulihkan nomor surat (khusus Admin, hanya lewat POST)
require __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/pengguna.php';
wajib_admin();
$u = user_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('daftar-surat.php');
}
$kembali = url_kembali((string) ($_POST['kembali'] ?? ''));

if (!csrf_valid()) {
    flash('danger', 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.');
    redirect($kembali);
}

$aksi   = (string) ($_POST['aksi'] ?? '');
$id     = (int) ($_POST['id'] ?? 0);
$alasan = trim((string) ($_POST['alasan'] ?? ''));

if ($aksi === 'batalkan' && (mb_strlen($alasan) < 3 || mb_strlen($alasan) > 200)) {
    flash('danger', 'Alasan pembatalan wajib diisi (3-200 karakter).');
    redirect($kembali);
}

$pdo->beginTransaction();
try {
    $st = $pdo->prepare('SELECT id, nomor_surat, status_surat FROM surat_keluar WHERE id = ? FOR UPDATE');
    $st->execute([$id]);
    $s = $st->fetch();
    if (!$s) {
        throw new RuntimeException('Surat tidak ditemukan.');
    }

    if ($aksi === 'batalkan') {
        if ($s['status_surat'] !== 'aktif') {
            throw new RuntimeException('Surat ini sudah dibatalkan.');
        }
        $pdo->prepare("UPDATE surat_keluar SET status_surat = 'dibatalkan' WHERE id = ?")->execute([$id]);
        catat_log($pdo, (int) $u['id'], $id, 'Batalkan surat ' . $s['nomor_surat'] . ' - alasan: ' . $alasan);
        $pesan = 'Nomor ' . $s['nomor_surat'] . ' dibatalkan.';
    } elseif ($aksi === 'pulihkan') {
        if ($s['status_surat'] !== 'dibatalkan') {
            throw new RuntimeException('Surat ini tidak dalam status dibatalkan.');
        }
        $pdo->prepare("UPDATE surat_keluar SET status_surat = 'aktif' WHERE id = ?")->execute([$id]);
        catat_log($pdo, (int) $u['id'], $id, 'Pulihkan surat ' . $s['nomor_surat']);
        $pesan = 'Nomor ' . $s['nomor_surat'] . ' dipulihkan.';
    } else {
        throw new RuntimeException('Aksi tidak dikenal.');
    }

    $pdo->commit();
    flash('sukses', $pesan);
} catch (RuntimeException $e) {
    $pdo->rollBack();
    flash('danger', $e->getMessage());
}
redirect($kembali);