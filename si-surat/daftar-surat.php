<?php
require __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/penomoran.php';
require_once __DIR__ . '/includes/filter_surat.php';
wajib_login();
$u     = user_login();
$admin = $u['role'] === 'admin';

const PER_HALAMAN = 20;

$f       = baca_filter_surat($_GET);
$halaman = (isset($_GET['hal']) && is_string($_GET['hal'])) ? max(1, (int) $_GET['hal']) : 1;

$daftar_bagian = $pdo->query('SELECT id, nama_bagian FROM bagian ORDER BY id')->fetchAll();

$st = $pdo->prepare("SELECT COUNT(*) FROM surat_keluar s WHERE {$f['sql']}");
$st->execute($f['param']);
$total = (int) $st->fetchColumn();

$jml_halaman = max(1, (int) ceil($total / PER_HALAMAN));
$halaman     = min($halaman, $jml_halaman);
$offset      = ($halaman - 1) * PER_HALAMAN;

$st = $pdo->prepare(
    "SELECT s.id, s.nomor_surat, s.tanggal_surat, s.keterangan, s.status_surat, s.dibuat_oleh,
            b.nama_bagian, b.warna_badge, u.nama_lengkap
       FROM surat_keluar s
       JOIN bagian b ON b.id = s.bagian_id
       JOIN users  u ON u.id = s.dibuat_oleh
      WHERE {$f['sql']}
      ORDER BY s.tahun DESC, s.nomor_urut DESC, s.suffix ASC
      LIMIT " . PER_HALAMAN . " OFFSET " . $offset
);
$st->execute($f['param']);
$baris = $st->fetchAll();

/** Filter aktif sebagai query string (tanpa nomor halaman). */
function qs_filter(array $f, array $tambah = []): string
{
    $p = array_merge(['q' => $f['q'], 'dari' => $f['dari'], 'sampai' => $f['sampai'],
                      'bagian' => $f['bagian'], 'status' => $f['status']], $tambah);
    $p = array_filter($p, fn($v) => $v !== '' && $v !== 0 && $v !== null);
    return http_build_query($p);
}
function url_daftar(array $f, int $hal): string
{
    $qs = qs_filter($f, $hal > 1 ? ['hal' => $hal] : []);
    return 'daftar-surat.php' . ($qs !== '' ? '?' . $qs : '');
}

$ada_filter = ($f['q'] !== '' || $f['dari'] !== '' || $f['sampai'] !== '' || $f['bagian'] > 0 || $f['status'] !== '');
$mulai = $total ? $offset + 1 : 0;
$akhir = min($offset + PER_HALAMAN, $total);
$qs_sekarang = (string) ($_SERVER['QUERY_STRING'] ?? '');

$judul = 'Daftar Surat';
$menu  = 'daftar';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h2>Daftar Surat Keluar</h2>
    <p>Cari, saring, dan telusuri seluruh nomor surat yang pernah diterbitkan.</p>
  </div>
  <div class="head-actions">
    <a class="btn btn-outline" href="ekspor-surat.php<?= qs_filter($f) !== '' ? '?' . e(qs_filter($f)) : '' ?>"><?= ikon('download', 18) ?>Export ke Excel</a>
    <a class="btn btn-primary" href="ambil-surat.php"><?= ikon('plus', 18) ?>Tambah Surat</a>
  </div>
</div>

<div class="card">
  <form method="get" class="filter-bar" action="daftar-surat.php">
    <div class="field cari">
      <label class="label" for="q">Pencarian</label>
      <div class="input-icon">
        <?= ikon('search', 18) ?>
        <input class="input" type="search" id="q" name="q" value="<?= e($f['q']) ?>" placeholder="Nomor / keterangan">
      </div>
    </div>
    <div class="field">
      <label class="label" for="dari">Dari tanggal</label>
      <input class="input" type="date" id="dari" name="dari" value="<?= e($f['dari']) ?>">
    </div>
    <div class="field">
      <label class="label" for="sampai">Sampai tanggal</label>
      <input class="input" type="date" id="sampai" name="sampai" value="<?= e($f['sampai']) ?>">
    </div>
    <div class="field">
      <label class="label" for="bagian">Bagian / Subdit</label>
      <select class="input" id="bagian" name="bagian">
        <option value="">Semua bagian</option>
        <?php foreach ($daftar_bagian as $b): ?>
          <option value="<?= (int) $b['id'] ?>"<?= (int) $b['id'] === $f['bagian'] ? ' selected' : '' ?>><?= e($b['nama_bagian']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label class="label" for="status">Status</label>
      <select class="input" id="status" name="status">
        <option value="">Semua status</option>
        <option value="aktif"<?= $f['status'] === 'aktif' ? ' selected' : '' ?>>Aktif</option>
        <option value="dibatalkan"<?= $f['status'] === 'dibatalkan' ? ' selected' : '' ?>>Dibatalkan</option>
      </select>
    </div>
    <div class="field" style="display:flex;gap:8px">
      <button type="submit" class="btn btn-navy">Terapkan</button>
      <?php if ($ada_filter): ?><a class="btn btn-outline" href="daftar-surat.php">Reset</a><?php endif; ?>
    </div>
  </form>

  <?php if (!$baris): ?>
    <div class="empty">
      <?= $ada_filter ? 'Tidak ada surat yang cocok dengan filter.' : 'Belum ada surat tercatat.' ?>
    </div>
  <?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th>Tanggal</th><th>Nomor Surat</th><th>Bagian / Subdit</th>
          <th>Keterangan</th><th>Dibuat oleh</th><th>Status</th><th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($baris as $r):
            $aktif     = $r['status_surat'] === 'aktif';
            $bisa_edit = $aktif && ($admin || (int) $r['dibuat_oleh'] === (int) $u['id']); ?>
          <tr class="<?= $aktif ? '' : 'row-batal' ?>">
            <td style="white-space:nowrap"><?= e(tanggal_indo($r['tanggal_surat'])) ?></td>
            <td><span class="nomor"><?= e($r['nomor_surat']) ?></span></td>
            <td><?= badge_bagian($r['nama_bagian'], $r['warna_badge']) ?></td>
            <td><div class="ket-clip"><?= e($r['keterangan']) ?></div></td>
            <td style="white-space:nowrap"><?= e($r['nama_lengkap']) ?></td>
            <td><?= $aktif ? '<span class="badge badge-ok">Aktif</span>' : '<span class="badge badge-bad">Dibatalkan</span>' ?></td>
            <td>
              <div class="aksi">
                <?php if ($bisa_edit): ?>
                  <a class="icon-btn" href="edit-surat.php?id=<?= (int) $r['id'] ?>" title="Edit keterangan" aria-label="Edit keterangan"><?= ikon('edit', 16) ?></a>
                <?php endif; ?>
                <?php if ($admin && $aktif): ?>
                  <button type="button" class="icon-btn icon-btn-danger" title="Batalkan surat" aria-label="Batalkan surat"
                          data-batal="<?= (int) $r['id'] ?>" data-nomor="<?= e($r['nomor_surat']) ?>"><?= ikon('ban', 16) ?></button>
                <?php elseif ($admin): ?>
                  <form method="post" action="surat-aksi.php" onsubmit="return confirm('Pulihkan nomor surat ini?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="pulihkan">
                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <input type="hidden" name="kembali" value="<?= e($qs_sekarang) ?>">
                    <button type="submit" class="icon-btn icon-btn-ok" title="Pulihkan surat" aria-label="Pulihkan surat"><?= ikon('check-circle', 16) ?></button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="pager">
    <div>Menampilkan <?= $mulai ?>-<?= $akhir ?> dari <?= $total ?> surat</div>
    <?php if ($jml_halaman > 1): ?>
    <div class="pager-links">
      <?php if ($halaman > 1): ?><a href="<?= e(url_daftar($f, $halaman - 1)) ?>">&lsaquo;</a><?php endif; ?>
      <?php
        $tampil = array_unique(array_filter(
            array_merge([1, $jml_halaman], range($halaman - 2, $halaman + 2)),
            fn($h) => $h >= 1 && $h <= $jml_halaman
        ));
        sort($tampil);
        $sebelum = 0;
        foreach ($tampil as $h):
            if ($sebelum && $h - $sebelum > 1): ?><span class="gap">&hellip;</span><?php endif;
            if ($h === $halaman): ?><span class="cur"><?= $h ?></span>
            <?php else: ?><a href="<?= e(url_daftar($f, $h)) ?>"><?= $h ?></a><?php endif;
            $sebelum = $h;
        endforeach; ?>
      <?php if ($halaman < $jml_halaman): ?><a href="<?= e(url_daftar($f, $halaman + 1)) ?>">&rsaquo;</a><?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<?php if ($admin): ?>
<dialog class="dlg" id="dlgBatal">
  <form method="post" action="surat-aksi.php">
    <?= csrf_field() ?>
    <input type="hidden" name="aksi" value="batalkan">
    <input type="hidden" name="id" value="">
    <input type="hidden" name="kembali" value="<?= e($qs_sekarang) ?>">
    <div class="dlg-body">
      <h3>Batalkan nomor surat?</h3>
      <p class="muted" style="margin-bottom:16px">Nomor <strong class="nomor dlg-nomor"></strong> ditandai dibatalkan dan <strong>tidak akan dipakai ulang</strong>. Admin bisa memulihkannya kembali.</p>
      <label class="label" for="alasan">Alasan pembatalan</label>
      <textarea class="input" id="alasan" name="alasan" maxlength="200" required style="min-height:90px"
                placeholder="Contoh: salah tanggal / surat batal dikirim"></textarea>
    </div>
    <div class="dlg-foot">
      <button type="button" class="btn btn-outline" data-tutup>Kembali</button>
      <button type="submit" class="btn btn-danger">Batalkan Surat</button>
    </div>
  </form>
</dialog>
<script src="assets/js/daftar-surat.js"></script>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>