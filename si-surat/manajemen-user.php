<?php
// manajemen-user.php - daftar pengguna, setujui pendaftaran, aktifkan / nonaktifkan (khusus Admin)
require __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/penomoran.php';
require_once __DIR__ . '/includes/pengguna.php';
wajib_admin();
$u = user_login();

// ---------- Aksi POST: setujui / tolak / aktifkan / nonaktifkan ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kembali = url_kembali((string) ($_POST['kembali'] ?? ''), 'manajemen-user.php');
    if (!csrf_valid()) {
        flash('danger', 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.');
        redirect($kembali);
    }
    $aksi = (string) ($_POST['aksi'] ?? '');
    $id   = (int) ($_POST['id'] ?? 0);

    if (!in_array($aksi, ['setujui', 'tolak', 'nonaktifkan', 'aktifkan'], true) || $id < 1) {
        flash('danger', 'Permintaan tidak valid.');
        redirect($kembali);
    }
    if ($id === (int) $u['id']) {
        flash('danger', 'Anda tidak dapat mengubah status akun Anda sendiri.');
        redirect($kembali);
    }

    $pdo->beginTransaction();
    try {
        $admin_aktif = admin_aktif_terkunci($pdo);
        $st = $pdo->prepare('SELECT id, nama_lengkap, nip, role, status_akun FROM users WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $t = $st->fetch();
        if (!$t) {
            throw new RuntimeException('Pengguna tidak ditemukan.');
        }

        if ($aksi === 'setujui' || $aksi === 'tolak') {
            if ($t['status_akun'] !== 'menunggu') {
                throw new RuntimeException('Akun ini tidak sedang menunggu persetujuan.');
            }
            $baru  = $aksi === 'setujui' ? 'aktif' : 'nonaktif';
            $log   = ($aksi === 'setujui' ? 'Setujui' : 'Tolak') . ' pendaftaran ' . $t['nip'];
            $pesan = 'Pendaftaran ' . $t['nama_lengkap'] . ($aksi === 'setujui' ? ' disetujui.' : ' ditolak.');
        } else {
            if ($aksi === 'nonaktifkan' && $t['role'] === 'admin' && $t['status_akun'] === 'aktif' && count($admin_aktif) <= 1) {
                throw new RuntimeException('Tidak bisa: ini satu-satunya Admin aktif.');
            }
            $baru  = $aksi === 'nonaktifkan' ? 'nonaktif' : 'aktif';
            $log   = ($aksi === 'nonaktifkan' ? 'Nonaktifkan' : 'Aktifkan') . ' pengguna ' . $t['nip'];
            $pesan = 'Akun ' . $t['nama_lengkap'] . ($aksi === 'nonaktifkan' ? ' dinonaktifkan.' : ' diaktifkan kembali.');
        }
        $pdo->prepare('UPDATE users SET status_akun = ? WHERE id = ?')->execute([$baru, $id]);
        catat_log($pdo, (int) $u['id'], null, $log);
        $pdo->commit();
        flash('sukses', $pesan);
    } catch (RuntimeException $e) {
        $pdo->rollBack();
        flash('danger', $e->getMessage());
    }
    redirect($kembali);
}

// ---------- Filter ----------
$ambil = fn(string $k): string => (isset($_GET[$k]) && is_string($_GET[$k])) ? trim($_GET[$k]) : '';
$q         = mb_substr($ambil('q'), 0, 100);
$bagian_id = (int) $ambil('bagian');
$peran     = in_array($ambil('peran'), ['admin', 'staf'], true) ? $ambil('peran') : '';
$status    = in_array($ambil('status'), ['aktif', 'nonaktif', 'menunggu'], true) ? $ambil('status') : '';

$where = ['1 = 1'];
$param = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(u.nama_lengkap LIKE ? OR u.nip LIKE ? OR u.email LIKE ?)';
    array_push($param, $like, $like, $like);
}
if ($bagian_id > 0) { $where[] = 'u.bagian_id = ?';   $param[] = $bagian_id; }
if ($peran !== '')  { $where[] = 'u.role = ?';        $param[] = $peran; }
if ($status !== '') { $where[] = 'u.status_akun = ?'; $param[] = $status; }

$st = $pdo->prepare(
    "SELECT u.id, u.nama_lengkap, u.nip, u.email, u.role, u.status_akun, b.nama_bagian, b.warna_badge
       FROM users u JOIN bagian b ON b.id = u.bagian_id
      WHERE " . implode(' AND ', $where) . "
      ORDER BY FIELD(u.status_akun, 'menunggu', 'aktif', 'nonaktif'), u.role ASC, u.nama_lengkap ASC
      LIMIT 500"
);
$st->execute($param);
$daftar = $st->fetchAll();

$ringkas = $pdo->query(
    "SELECT COUNT(*), SUM(role = 'admin'), SUM(status_akun = 'aktif'), SUM(status_akun = 'menunggu') FROM users"
)->fetch(PDO::FETCH_NUM);
$bagian = daftar_bagian($pdo);
$ada_filter = ($q !== '' || $bagian_id > 0 || $peran !== '' || $status !== '');
$qs_sekarang = (string) ($_SERVER['QUERY_STRING'] ?? '');

$judul = 'Manajemen User';
$menu  = 'user';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h2>Manajemen Pengguna</h2>
    <p><?= (int) $ringkas[0] ?> pengguna · <?= (int) $ringkas[1] ?> Admin · <?= (int) $ringkas[2] ?> aktif<?= (int) $ringkas[3] > 0 ? ' · ' . (int) $ringkas[3] . ' menunggu persetujuan' : '' ?></p>
  </div>
  <a class="btn btn-primary" href="user-form.php"><?= ikon('plus', 18) ?>Tambah User</a>
</div>

<?php if ((int) $ringkas[3] > 0 && $status !== 'menunggu'): ?>
  <div class="alert alert-info" role="status">
    <?= ikon('alert-circle', 18) ?>
    <span><strong><?= (int) $ringkas[3] ?> akun</strong> menunggu persetujuan.
      <a href="manajemen-user.php?status=menunggu">Tampilkan hanya yang menunggu</a></span>
  </div>
<?php endif; ?>

<div class="card">
  <form method="get" class="filter-bar users" action="manajemen-user.php">
    <div class="field cari">
      <label class="label" for="q">Pencarian</label>
      <div class="input-icon">
        <?= ikon('search', 18) ?>
        <input class="input" type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama / NIP / email">
      </div>
    </div>
    <div class="field">
      <label class="label" for="bagian">Bagian / Subdit</label>
      <select class="input" id="bagian" name="bagian">
        <option value="">Semua bagian</option>
        <?php foreach ($bagian as $b): ?>
          <option value="<?= (int) $b['id'] ?>"<?= (int) $b['id'] === $bagian_id ? ' selected' : '' ?>><?= e($b['nama_bagian']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label class="label" for="peran">Peran</label>
      <select class="input" id="peran" name="peran">
        <option value="">Semua peran</option>
        <option value="admin"<?= $peran === 'admin' ? ' selected' : '' ?>>Admin</option>
        <option value="staf"<?= $peran === 'staf' ? ' selected' : '' ?>>Staf</option>
      </select>
    </div>
    <div class="field">
      <label class="label" for="status">Status</label>
      <select class="input" id="status" name="status">
        <option value="">Semua status</option>
        <option value="menunggu"<?= $status === 'menunggu' ? ' selected' : '' ?>>Menunggu persetujuan</option>
        <option value="aktif"<?= $status === 'aktif' ? ' selected' : '' ?>>Aktif</option>
        <option value="nonaktif"<?= $status === 'nonaktif' ? ' selected' : '' ?>>Nonaktif</option>
      </select>
    </div>
    <div class="field" style="display:flex;gap:8px">
      <button type="submit" class="btn btn-navy">Terapkan</button>
      <?php if ($ada_filter): ?><a class="btn btn-outline" href="manajemen-user.php">Reset</a><?php endif; ?>
    </div>
  </form>

  <?php if (!$daftar): ?>
    <div class="empty">Tidak ada pengguna yang cocok dengan filter.</div>
  <?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr><th>No</th><th>Nama</th><th>NIP</th><th>Bagian / Subdit</th><th>Peran</th><th>Status</th><th>Aksi</th></tr>
      </thead>
      <tbody>
        <?php foreach ($daftar as $i => $r):
            $diri = (int) $r['id'] === (int) $u['id'];
            $kelas_baris = $r['status_akun'] === 'nonaktif' ? 'row-batal' : ($r['status_akun'] === 'menunggu' ? 'row-wait' : ''); ?>
          <tr class="<?= $kelas_baris ?>">
            <td><?= $i + 1 ?></td>
            <td>
              <div style="font-weight:600"><?= e($r['nama_lengkap']) ?><?php if ($diri): ?><span class="tag-self">Anda</span><?php endif; ?></div>
              <div class="muted" style="font-size:12.5px"><?= e($r['email']) ?></div>
            </td>
            <td><span class="nomor"><?= e($r['nip']) ?></span></td>
            <td><?= badge_bagian($r['nama_bagian'], $r['warna_badge']) ?></td>
            <td><?= badge_peran($r['role']) ?></td>
            <td><?= badge_status_akun($r['status_akun']) ?></td>
            <td>
              <div class="aksi">
                <a class="icon-btn" href="user-form.php?id=<?= (int) $r['id'] ?>" title="Edit pengguna" aria-label="Edit pengguna"><?= ikon('edit', 16) ?></a>
                <?php if (!$diri): ?>
                  <?php if ($r['status_akun'] === 'menunggu'): ?>
                    <form method="post" action="manajemen-user.php" onsubmit="return confirm('Setujui pendaftaran ini?');">
                      <?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="setujui">
                      <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                      <input type="hidden" name="kembali" value="<?= e($qs_sekarang) ?>">
                      <button type="submit" class="icon-btn icon-btn-ok" title="Setujui pendaftaran" aria-label="Setujui pendaftaran"><?= ikon('check-circle', 16) ?></button>
                    </form>
                    <form method="post" action="manajemen-user.php" onsubmit="return confirm('Tolak pendaftaran ini?');">
                      <?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="tolak">
                      <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                      <input type="hidden" name="kembali" value="<?= e($qs_sekarang) ?>">
                      <button type="submit" class="icon-btn icon-btn-danger" title="Tolak pendaftaran" aria-label="Tolak pendaftaran"><?= ikon('ban', 16) ?></button>
                    </form>
                  <?php else: ?>
                    <form method="post" action="manajemen-user.php"
                          onsubmit="return confirm('<?= $r['status_akun'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan kembali' ?> akun ini?');">
                      <?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="<?= $r['status_akun'] === 'aktif' ? 'nonaktifkan' : 'aktifkan' ?>">
                      <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                      <input type="hidden" name="kembali" value="<?= e($qs_sekarang) ?>">
                      <?php if ($r['status_akun'] === 'aktif'): ?>
                        <button type="submit" class="icon-btn icon-btn-danger" title="Nonaktifkan akun" aria-label="Nonaktifkan akun"><?= ikon('ban', 16) ?></button>
                      <?php else: ?>
                        <button type="submit" class="icon-btn icon-btn-ok" title="Aktifkan kembali" aria-label="Aktifkan kembali"><?= ikon('check-circle', 16) ?></button>
                      <?php endif; ?>
                    </form>
                  <?php endif; ?>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>