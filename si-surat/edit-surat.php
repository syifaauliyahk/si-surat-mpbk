<?php
// edit-surat.php - ubah keterangan surat (pembuat surat atau Admin)
require __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/penomoran.php';
require_once __DIR__ . '/includes/pengguna.php';
wajib_login();
$u = user_login();

$id = (int) ($_GET['id'] ?? 0);
$st = $pdo->prepare(
    'SELECT s.id, s.nomor_surat, s.tanggal_surat, s.keterangan, s.status_surat, s.dibuat_oleh,
            b.nama_bagian, b.warna_badge, u.nama_lengkap
       FROM surat_keluar s
       JOIN bagian b ON b.id = s.bagian_id
       JOIN users  u ON u.id = s.dibuat_oleh
      WHERE s.id = ?'
);
$st->execute([$id]);
$s = $st->fetch();

if (!$s) {
    flash('danger', 'Surat tidak ditemukan.');
    redirect('daftar-surat.php');
}
if ($s['status_surat'] !== 'aktif') {
    flash('danger', 'Surat yang sudah dibatalkan tidak bisa diubah.');
    redirect('daftar-surat.php');
}
if ($u['role'] !== 'admin' && (int) $s['dibuat_oleh'] !== (int) $u['id']) {
    flash('danger', 'Anda hanya dapat mengubah surat yang Anda buat sendiri.');
    redirect('daftar-surat.php');
}

$ket   = $s['keterangan'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ket = trim((string) ($_POST['keterangan'] ?? ''));
    if (!csrf_valid()) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    } elseif ($ket === '') {
        $error = 'Keterangan wajib diisi.';
    } elseif (mb_strlen($ket) > 500) {
        $error = 'Keterangan terlalu panjang (maksimal 500 karakter).';
    } else {
        $pdo->prepare("UPDATE surat_keluar SET keterangan = ? WHERE id = ? AND status_surat = 'aktif'")->execute([$ket, $id]);
        catat_log($pdo, (int) $u['id'], $id, 'Ubah keterangan surat ' . $s['nomor_surat']);
        flash('sukses', 'Keterangan surat ' . $s['nomor_surat'] . ' diperbarui.');
        redirect('daftar-surat.php?q=' . rawurlencode($s['nomor_surat']));
    }
}

$judul = 'Edit Keterangan';
$menu  = 'daftar';
require __DIR__ . '/includes/header.php';
?>
<div class="form-wrap">
  <div class="card pad">
    <h2 style="margin-bottom:4px">Edit Keterangan Surat</h2>
    <p class="muted" style="margin-bottom:20px">Hanya keterangan yang dapat diubah. Nomor, tanggal, dan bagian tidak bisa diubah agar penomoran tetap konsisten.</p>

    <?php if ($error !== ''): ?>
      <div class="alert alert-danger" role="alert"><?= ikon('alert-circle', 18) ?><span><?= e($error) ?></span></div>
    <?php endif; ?>

    <div class="info-grid">
      <div><div class="kecil">Nomor surat</div><div class="nomor" style="font-size:15px"><?= e($s['nomor_surat']) ?></div></div>
      <div><div class="kecil">Tanggal</div><div><?= e(tanggal_indo($s['tanggal_surat'])) ?></div></div>
      <div><div class="kecil">Bagian</div><div><?= badge_bagian($s['nama_bagian'], $s['warna_badge']) ?></div></div>
      <div><div class="kecil">Dibuat oleh</div><div><?= e($s['nama_lengkap']) ?></div></div>
    </div>

    <form method="post" action="edit-surat.php?id=<?= (int) $id ?>" novalidate>
      <?= csrf_field() ?>
      <div class="field">
        <label class="label" for="keterangan">Keterangan</label>
        <textarea class="input" id="keterangan" name="keterangan" maxlength="500" style="min-height:130px"><?= e($ket) ?></textarea>
      </div>
      <div style="display:flex;gap:10px">
        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
        <a class="btn btn-outline" href="daftar-surat.php">Batal</a>
      </div>
    </form>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>