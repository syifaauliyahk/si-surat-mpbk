<?php
require __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/penomoran.php';
wajib_login();
$u = user_login();

$hari_ini = date('Y-m-d');
$tahun    = (int) date('Y');

$bagian = $pdo->query('SELECT id, nama_bagian, kode_nomor, warna_badge FROM bagian ORDER BY id')->fetchAll();

// Nilai awal form
$f = [
    'jenis'      => 'satu',
    'tanggal'    => $hari_ini,
    'bagian'     => (string) $u['bagian_id'],
    'mode'       => 'baru',
    'induk'      => '',
    'gaya'       => 'huruf',
    'keterangan' => '',
    'awalan'     => '',
    'daftar'     => '',
];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['jenis', 'tanggal', 'bagian', 'mode', 'induk', 'gaya'] as $k) {
        $f[$k] = trim((string) ($_POST[$k] ?? ''));
    }
    $f['keterangan'] = trim((string) ($_POST['keterangan'] ?? ''));
    $f['awalan']     = trim((string) ($_POST['awalan'] ?? ''));
    $f['daftar']     = (string) ($_POST['daftar'] ?? '');

    if (!csrf_valid()) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    } else {
        // Satu baris pada kolom "banyak" = satu surat; awalan ditempel di depan tiap baris
        $daftar = [];
        if ($f['jenis'] === 'banyak') {
            foreach (preg_split('/\R/u', $f['daftar']) as $baris) {
                $baris = trim($baris);
                if ($baris !== '') {
                    $daftar[] = trim($f['awalan'] . ' ' . $baris);
                }
            }
        } elseif ($f['keterangan'] !== '') {
            $daftar[] = $f['keterangan'];
        }

        try {
            $hasil = ambil_nomor($pdo, [
                'tanggal'    => $f['tanggal'],
                'bagian'     => $f['bagian'],
                'mode'       => $f['mode'],
                'induk'      => $f['induk'],
                'gaya'       => $f['gaya'],
                'keterangan' => $daftar,
            ], (int) $u['id']);

            $_SESSION['hasil_ambil'] = $hasil;
            flash('sukses', count($hasil) === 1
                ? 'Nomor surat berhasil diambil.'
                : count($hasil) . ' nomor surat berhasil diambil.');
            redirect('ambil-surat.php');
        } catch (NomorException $ex) {
            $error = $ex->getMessage();
        }
    }
}

// Hasil pengambilan sebelumnya (ditampilkan sekali)
$hasil_tampil = $_SESSION['hasil_ambil'] ?? null;
unset($_SESSION['hasil_ambil']);

// ---------- Data untuk pratinjau nomor di browser ----------
$st = $pdo->prepare('SELECT no_terakhir FROM penomoran WHERE tahun = ?');
$st->execute([$tahun]);
$no_terakhir = (int) ($st->fetchColumn() ?: 0);

$st = $pdo->prepare("SELECT nomor_urut, tanggal_surat FROM surat_keluar WHERE tahun = ? AND suffix = '' ORDER BY nomor_urut DESC LIMIT 1");
$st->execute([$tahun]);
$akhir = $st->fetch();

$st = $pdo->prepare(
    "SELECT s.id, s.nomor_surat, s.nomor_urut, s.tanggal_surat, b.nama_bagian, LEFT(s.keterangan, 60) AS ket
       FROM surat_keluar s JOIN bagian b ON b.id = s.bagian_id
      WHERE s.tahun = ? AND s.suffix = '' AND s.status_surat = 'aktif'
      ORDER BY s.nomor_urut DESC"
);
$st->execute([$tahun]);
$calon_induk = $st->fetchAll();

$st = $pdo->prepare("SELECT nomor_urut, suffix FROM surat_keluar WHERE tahun = ? AND suffix <> ''");
$st->execute([$tahun]);
$suffix_terpakai = [];
foreach ($st->fetchAll() as $r) {
    $suffix_terpakai[(int) $r['nomor_urut']][] = $r['suffix'];
}

$data_js = [
    'tahun'      => $tahun,
    'hariIni'    => $hari_ini,
    'noTerakhir' => $no_terakhir,
    'akhir'      => $akhir ? ['urut' => (int) $akhir['nomor_urut'], 'tanggal' => $akhir['tanggal_surat']] : null,
    'maks'       => MAKS_SEKALI_AMBIL,
    'bagian'     => [],
    'induk'      => [],
];
foreach ($bagian as $b) {
    $data_js['bagian'][(string) $b['id']] = ['kode' => $b['kode_nomor']];
}
foreach ($calon_induk as $c) {
    $data_js['induk'][] = [
        'id'      => (int) $c['id'],
        'nomor'   => $c['nomor_surat'],
        'urut'    => (int) $c['nomor_urut'],
        'tanggal' => $c['tanggal_surat'],
        'bagian'  => $c['nama_bagian'],
        'ket'     => $c['ket'],
        'sfx'     => $suffix_terpakai[(int) $c['nomor_urut']] ?? [],
    ];
}

// Pilihan nomor induk awal (tanpa JavaScript): yang tanggalnya paling dekat
$tanggal_ref = strtotime($f['tanggal']) ?: strtotime($hari_ini);
usort($calon_induk, function ($a, $b) use ($tanggal_ref) {
    $da = abs(strtotime($a['tanggal_surat']) - $tanggal_ref);
    $db = abs(strtotime($b['tanggal_surat']) - $tanggal_ref);
    return $da === $db ? $b['nomor_urut'] <=> $a['nomor_urut'] : $da <=> $db;
});
$opsi_induk = array_slice($calon_induk, 0, 40);

$judul = 'Ambil No. Surat';
$menu  = 'ambil';
require __DIR__ . '/includes/header.php';
?>
<div class="ambil-wrap">

<?php if ($hasil_tampil): ?>
  <div class="card pad hasil-card">
    <div class="card-head" style="padding:0 0 14px;border:0">
      <h2><?= count($hasil_tampil) === 1 ? 'Nomor Surat Anda' : count($hasil_tampil) . ' Nomor Surat Anda' ?></h2>
      <div class="hasil-aksi">
        <button type="button" class="btn btn-outline btn-sm" data-salin="nomor"><?= ikon('mail', 16) ?><span>Salin nomor</span></button>
        <button type="button" class="btn btn-outline btn-sm" data-salin="semua"><?= ikon('list', 16) ?><span>Salin nomor + keterangan</span></button>
      </div>
    </div>
    <div class="table-wrap">
      <table class="table" id="tabelHasil">
        <tbody>
          <?php foreach ($hasil_tampil as $h): ?>
            <tr>
              <td style="width:1%"><span class="nomor hasil-nomor"><?= e($h['nomor']) ?></span></td>
              <td class="hasil-ket"><?= e($h['keterangan']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="field-hint" style="margin-top:10px">"Salin nomor + keterangan" bisa langsung ditempel (paste) ke spreadsheet.</p>
  </div>
<?php endif; ?>

  <div class="card pad">
    <h2 style="margin-bottom:18px">Formulir Pengambilan Nomor Surat Keluar</h2>

    <?php if ($error !== ''): ?>
      <div class="alert alert-danger" role="alert"><?= ikon('alert-circle', 18) ?><span><?= e($error) ?></span></div>
    <?php endif; ?>

    <form method="post" id="formAmbil" novalidate>
      <?= csrf_field() ?>

      <div class="seg" role="radiogroup" aria-label="Jumlah surat">
        <label><input type="radio" name="jenis" value="satu"<?= $f['jenis'] !== 'banyak' ? ' checked' : '' ?>><span>Satu nomor</span></label>
        <label><input type="radio" name="jenis" value="banyak"<?= $f['jenis'] === 'banyak' ? ' checked' : '' ?>><span>Banyak nomor (maks. <?= MAKS_SEKALI_AMBIL ?>)</span></label>
      </div>

      <div class="grid-2">
        <div class="field">
          <label class="label" for="tanggal">Tanggal Surat</label>
          <input class="input" type="date" id="tanggal" name="tanggal" value="<?= e($f['tanggal']) ?>"
                 min="<?= $tahun ?>-01-01" max="<?= e($hari_ini) ?>">
          <p class="field-hint">Boleh tanggal sebelumnya (dalam tahun <?= $tahun ?>).</p>
        </div>
        <div class="field">
          <label class="label" for="bagian">Subdit / Bagian</label>
          <select class="input" id="bagian" name="bagian">
            <?php foreach ($bagian as $b): ?>
              <option value="<?= (int) $b['id'] ?>"<?= (string) $b['id'] === $f['bagian'] ? ' selected' : '' ?>><?= e($b['nama_bagian']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="notice" id="infoTanggal" hidden>
        <?= ikon('alert-circle', 18) ?><span></span>
      </div>

      <div class="field">
        <span class="label">Jenis Nomor</span>
        <div class="choice-grid">
          <label class="choice">
            <input type="radio" name="mode" value="baru"<?= $f['mode'] !== 'terkait' ? ' checked' : '' ?>>
            <span class="box"><span class="judul">Nomor baru</span><span class="ket2">Nomor urut berikutnya</span></span>
          </label>
          <label class="choice">
            <input type="radio" name="mode" value="terkait"<?= $f['mode'] === 'terkait' ? ' checked' : '' ?>>
            <span class="box"><span class="judul">Surat terkait (suffix)</span><span class="ket2">Mis. 531.a, 531.b atau 531.1, 531.2</span></span>
          </label>
        </div>
      </div>

      <div id="blokTerkait"<?= $f['mode'] === 'terkait' ? '' : ' hidden' ?>>
        <div class="grid-2">
          <div class="field">
            <label class="label" for="induk">Nomor Induk</label>
            <select class="input" id="induk" name="induk">
              <option value="">Pilih nomor induk</option>
              <?php foreach ($opsi_induk as $c): ?>
                <option value="<?= (int) $c['id'] ?>"<?= (string) $c['id'] === $f['induk'] ? ' selected' : '' ?>>
                  <?= e($c['nomor_surat'] . ' · ' . tanggal_indo($c['tanggal_surat'])) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <p class="field-hint">Diurutkan dari tanggal yang paling dekat dengan tanggal surat.</p>
          </div>
          <div class="field">
            <span class="label">Gaya Suffix</span>
            <div class="choice-grid">
              <label class="choice">
                <input type="radio" name="gaya" value="huruf"<?= $f['gaya'] !== 'angka' ? ' checked' : '' ?>>
                <span class="box"><span class="judul">Huruf</span><span class="ket2">a, b, c</span></span>
              </label>
              <label class="choice">
                <input type="radio" name="gaya" value="angka"<?= $f['gaya'] === 'angka' ? ' checked' : '' ?>>
                <span class="box"><span class="judul">Angka</span><span class="ket2">1, 2, 3</span></span>
              </label>
            </div>
          </div>
        </div>
      </div>

      <div id="blokSatu"<?= $f['jenis'] === 'banyak' ? ' hidden' : '' ?>>
        <div class="field">
          <label class="label" for="keterangan">Keterangan</label>
          <textarea class="input" id="keterangan" name="keterangan" placeholder="Masukkan keterangan surat"><?= e($f['keterangan']) ?></textarea>
        </div>
      </div>

      <div id="blokBanyak"<?= $f['jenis'] === 'banyak' ? '' : ' hidden' ?>>
        <div class="field">
          <label class="label" for="awalan">Awalan Keterangan <span class="muted" style="font-weight:400">(opsional, ditempel di depan setiap baris)</span></label>
          <input class="input" type="text" id="awalan" name="awalan" value="<?= e($f['awalan']) ?>" placeholder="Contoh: SPTJM TA Aceh an">
        </div>
        <div class="field">
          <label class="label" for="daftar">Daftar Keterangan <span class="muted" style="font-weight:400">(satu baris = satu surat)</span></label>
          <textarea class="input" id="daftar" name="daftar" style="min-height:180px"
                    placeholder="Kautsar&#10;Bunyamin&#10;Agus&#10;..."><?= e($f['daftar']) ?></textarea>
          <p class="field-hint" id="hitungBaris">0 baris = 0 nomor</p>
        </div>
      </div>

      <div class="preview" aria-live="polite">
        <div class="kecil">Pratinjau nomor</div>
        <div class="besar" id="pratinjau">-</div>
        <div class="catatan" id="pratinjauCatatan"></div>
      </div>

      <button type="submit" class="btn btn-primary"><?= ikon('file-plus', 18) ?>Simpan &amp; Ambil Nomor</button>
    </form>
  </div>
</div>

<script id="data-ambil" type="application/json"><?= json_encode($data_js, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="assets/js/ambil-surat.js"></script>
<?php require __DIR__ . '/includes/footer.php'; ?>