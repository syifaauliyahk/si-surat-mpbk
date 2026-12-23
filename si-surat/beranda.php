<?php
require __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/penomoran.php';
wajib_login();
$u = user_login();

$tahun      = (int) date('Y');
$bulan_ini  = (int) date('n');
$nama_bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

// Bulan yang ditampilkan: dari ?bulan=YYYY-MM (hanya bulan di tahun berjalan, sampai bulan ini)
$bulan = $bulan_ini;
$pilih = (isset($_GET['bulan']) && is_string($_GET['bulan'])) ? $_GET['bulan'] : '';
if (preg_match('/^(\d{4})-(\d{2})$/', $pilih, $m)
    && (int) $m[1] === $tahun && (int) $m[2] >= 1 && (int) $m[2] <= $bulan_ini) {
    $bulan = (int) $m[2];
}

// Total surat aktif & dibatalkan pada bulan terpilih (berdasarkan tanggal surat)
$st = $pdo->prepare(
    "SELECT SUM(status_surat = 'aktif'), SUM(status_surat = 'dibatalkan') FROM surat_keluar
      WHERE YEAR(tanggal_surat) = ? AND MONTH(tanggal_surat) = ?"
);
$st->execute([$tahun, $bulan]);
[$total_bulan, $batal_bulan] = array_map('intval', $st->fetch(PDO::FETCH_NUM));

// Total surat aktif sepanjang tahun ini
$st = $pdo->prepare("SELECT COUNT(*) FROM surat_keluar WHERE status_surat = 'aktif' AND YEAR(tanggal_surat) = ?");
$st->execute([$tahun]);
$total_tahun = (int) $st->fetchColumn();

// Nomor yang terakhir diterbitkan
$terakhir = $pdo->query(
    'SELECT s.nomor_surat, s.tanggal_surat, b.nama_bagian
       FROM surat_keluar s JOIN bagian b ON b.id = s.bagian_id
      ORDER BY s.id DESC LIMIT 1'
)->fetch();

// Jumlah surat per bagian pada bulan terpilih
$st = $pdo->prepare(
    "SELECT b.id, b.nama_bagian, b.warna_badge, COUNT(s.id) AS jumlah
       FROM bagian b
       LEFT JOIN surat_keluar s
              ON s.bagian_id = b.id AND s.status_surat = 'aktif'
             AND YEAR(s.tanggal_surat) = ? AND MONTH(s.tanggal_surat) = ?
      GROUP BY b.id, b.nama_bagian, b.warna_badge
      ORDER BY b.id"
);
$st->execute([$tahun, $bulan]);
$per_bagian = $st->fetchAll();

// Lima surat terbaru
$terbaru = $pdo->query(
    'SELECT s.nomor_surat, s.tanggal_surat, s.keterangan, s.status_surat,
            b.nama_bagian, b.warna_badge, u.nama_lengkap
       FROM surat_keluar s
       JOIN bagian b ON b.id = s.bagian_id
       JOIN users  u ON u.id = s.dibuat_oleh
      ORDER BY s.id DESC LIMIT 5'
)->fetchAll();

$judul = 'Beranda';
$menu  = 'beranda';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h2>Selamat datang, <?= e($u['nama_lengkap']) ?></h2>
    <p>Ringkasan pencatatan surat keluar MPBK.</p>
  </div>
  <a class="btn btn-primary" href="ambil-surat.php"><?= ikon('plus', 18) ?>Ambil Nomor Surat Baru</a>
</div>


<?php if ($u['role'] === 'admin' && $menunggu > 0): ?>
  <div class="alert alert-info" role="status">
    <?= ikon('alert-circle', 18) ?>
    <span><strong><?= $menunggu ?> akun</strong> menunggu persetujuan Anda.
      <a href="manajemen-user.php?status=menunggu">Tinjau sekarang</a></span>
  </div>
<?php endif; ?>


<form method="get" action="beranda.php" class="toolbar">
  <label for="bulan">Tampilkan bulan</label>
  <select class="input" id="bulan" name="bulan" onchange="this.form.submit()">
    <?php for ($i = $bulan_ini; $i >= 1; $i--): ?>
      <option value="<?= $tahun ?>-<?= sprintf('%02d', $i) ?>"<?= $i === $bulan ? ' selected' : '' ?>><?= e($nama_bulan[$i]) ?> <?= $tahun ?></option>
    <?php endfor; ?>
  </select>
  <noscript><button type="submit" class="btn btn-navy btn-sm">Tampilkan</button></noscript>
</form>

<div class="stat-grid">
  <div class="card stat">
    <div>
      <div class="stat-label">Total Surat · <?= e($nama_bulan[$bulan]) ?></div>
      <div class="stat-value"><?= $total_bulan ?></div>
      <div class="stat-sub"><?= e($nama_bulan[$bulan]) ?> <?= $tahun ?><?= $batal_bulan > 0 ? ' · ' . $batal_bulan . ' dibatalkan' : '' ?></div>
    </div>
    <div class="stat-icon"><?= ikon('mail', 22) ?></div>
  </div>

  <div class="card stat">
    <div>
      <div class="stat-label">Total Surat Tahun <?= $tahun ?></div>
      <div class="stat-value"><?= $total_tahun ?></div>
      <div class="stat-sub">Seluruh bulan, surat aktif</div>
    </div>
    <div class="stat-icon"><?= ikon('list', 22) ?></div>
  </div>

  <div class="card stat">
    <div>
      <div class="stat-label">Nomor Terakhir Diterbitkan</div>
      <?php if ($terakhir): ?>
        <div class="stat-value mono"><?= e($terakhir['nomor_surat']) ?></div>
        <div class="stat-sub"><?= e(tanggal_indo($terakhir['tanggal_surat'])) ?> · <?= e($terakhir['nama_bagian']) ?></div>
      <?php else: ?>
        <div class="stat-value mono">-</div>
        <div class="stat-sub">Belum ada surat tercatat</div>
      <?php endif; ?>
    </div>
    <div class="stat-icon"><?= ikon('file-plus', 22) ?></div>
  </div>
</div>

<h3 class="section-title">Surat per Bagian · <?= e($nama_bulan[$bulan]) ?></h3>
<div class="bagian-grid">
  <?php foreach ($per_bagian as $b):
      $warna = preg_match('/^#[0-9A-Fa-f]{6}$/', $b['warna_badge']) ? $b['warna_badge'] : '#58637A'; ?>
    <div class="bagian-card" style="background:<?= $warna ?>">
      <div>
        <div class="angka"><?= (int) $b['jumlah'] ?></div>
        <div class="nama"><?= e($b['nama_bagian']) ?></div>
      </div>
      <?= ikon(ikon_bagian($b['nama_bagian']), 44) ?>
    </div>
  <?php endforeach; ?>
</div>

<div class="card">
  <div class="card-head">
    <h2>5 Surat Terakhir</h2>
    <a href="daftar-surat.php" style="font-size:13.5px;font-weight:600">Lihat semua</a>
  </div>
  <?php if (!$terbaru): ?>
    <div class="empty">Belum ada surat. Mulai dengan menekan <strong>Ambil Nomor Surat Baru</strong>.</div>
  <?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr><th>Nomor Surat</th><th>Tanggal</th><th>Bagian</th><th>Keterangan</th><th>Dibuat oleh</th></tr>
      </thead>
      <tbody>
        <?php foreach ($terbaru as $r): ?>
          <tr class="<?= $r['status_surat'] === 'dibatalkan' ? 'row-batal' : '' ?>">
            <td><span class="nomor"><?= e($r['nomor_surat']) ?></span></td>
            <td style="white-space:nowrap"><?= e(tanggal_indo($r['tanggal_surat'])) ?></td>
            <td><?= badge_bagian($r['nama_bagian'], $r['warna_badge']) ?></td>
            <td><div class="ket-clip"><?= e($r['keterangan']) ?></div></td>
            <td style="white-space:nowrap"><?= e($r['nama_lengkap']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>