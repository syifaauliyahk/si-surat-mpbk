<?php
// profil.php - data diri sendiri dan ubah kata sandi
require __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/penomoran.php';
require_once __DIR__ . '/includes/pengguna.php';
wajib_login();
$u = user_login();

$st = $pdo->prepare('SELECT password_hash, created_at FROM users WHERE id = ?');
$st->execute([$u['id']]);
$akun = $st->fetch();

$st = $pdo->prepare('SELECT warna_badge FROM bagian WHERE id = ?');
$st->execute([$u['bagian_id']]);
$warna_bagian = (string) $st->fetchColumn();

$st = $pdo->prepare('SELECT COUNT(*) FROM surat_keluar WHERE dibuat_oleh = ?');
$st->execute([$u['id']]);
$jumlah_surat = (int) $st->fetchColumn();

$nama  = $u['nama_lengkap'];
$email = $u['email'];
$err_profil = [];
$err_sandi  = [];
$err_umum   = '';
$buka       = '';          // kartu yang sedang diproses: 'profil' | 'sandi'

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = (string) ($_POST['aksi'] ?? '');
    $buka = $aksi;

    if (!csrf_valid()) {
        $err_umum = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    } elseif ($aksi === 'profil') {
        // Hanya nama & email yang boleh diubah sendiri. NIP, bagian, dan peran diatur Admin.
        $nama  = trim((string) ($_POST['nama'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        if (mb_strlen($nama) < 3 || mb_strlen($nama) > 100) {
            $err_profil['nama'] = 'Nama lengkap wajib diisi (3-100 karakter).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100) {
            $err_profil['email'] = 'Format email tidak valid.';
        }
        if (!$err_profil) {
            $s = $pdo->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
            $s->execute([$email, $u['id']]);
            if ($s->fetch()) {
                $err_profil['email'] = 'Email ini sudah dipakai pengguna lain.';
            }
        }
        if (!$err_profil) {
            try {
                $pdo->prepare('UPDATE users SET nama_lengkap = ?, email = ? WHERE id = ?')->execute([$nama, $email, $u['id']]);
                catat_log($pdo, (int) $u['id'], null, 'Ubah profil sendiri');
                flash('sukses', 'Profil berhasil diperbarui.');
                redirect('profil.php');
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000') {
                    throw $e;
                }
                $err_profil['email'] = 'Email ini sudah dipakai pengguna lain.';
            }
        }
    } elseif ($aksi === 'sandi') {
        $lama = (string) ($_POST['sandi_lama'] ?? '');
        $baru = (string) ($_POST['sandi_baru'] ?? '');
        $konf = (string) ($_POST['konfirmasi'] ?? '');
        if (!password_verify($lama, $akun['password_hash'])) {
            $err_sandi['sandi_lama'] = 'Kata sandi saat ini salah.';
        }
        if (!sandi_valid($baru)) {
            $err_sandi['sandi_baru'] = PESAN_SANDI;
        } elseif ($baru === $lama) {
            $err_sandi['sandi_baru'] = 'Kata sandi baru harus berbeda dari yang lama.';
        } elseif ($baru !== $konf) {
            $err_sandi['konfirmasi'] = 'Konfirmasi kata sandi tidak sama.';
        }
        if (!$err_sandi) {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($baru, PASSWORD_DEFAULT), $u['id']]);
            catat_log($pdo, (int) $u['id'], null, 'Ubah kata sandi sendiri');
            session_regenerate_id(true);
            flash('sukses', 'Kata sandi berhasil diubah.');
            redirect('profil.php');
        }
    }
}

function kls(array $errors, string $k): string { return 'input' . (isset($errors[$k]) ? ' is-invalid' : ''); }
function psn(array $errors, string $k): string { return isset($errors[$k]) ? '<p class="field-error">' . e($errors[$k]) . '</p>' : ''; }

$judul = 'Profil Saya';
$menu  = 'profil';
require __DIR__ . '/includes/header.php';
?>
<div class="profil-head card pad">
  <div class="avatar avatar-lg"><?= e(inisial($u['nama_lengkap'])) ?></div>
  <div style="min-width:0">
    <h2 style="margin-bottom:4px"><?= e($u['nama_lengkap']) ?></h2>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      <?= badge_peran($u['role']) ?>
      <?= badge_bagian($u['nama_bagian'], $warna_bagian) ?>
      <span class="muted" style="font-size:13px">NIP <?= e($u['nip']) ?></span>
    </div>
  </div>
  <div class="mini-stats">
    <div><div class="angka-kecil"><?= $jumlah_surat ?></div><div class="kecil">Surat dibuat</div></div>
    <div><div class="angka-kecil"><?= e(date('d/m/Y', strtotime($akun['created_at']))) ?></div><div class="kecil">Terdaftar</div></div>
  </div>
</div>

<?php if ($err_umum !== ''): ?>
  <div class="alert alert-danger" role="alert"><?= ikon('alert-circle', 18) ?><span><?= e($err_umum) ?></span></div>
<?php endif; ?>

<div class="two-col">
  <div class="card pad">
    <h2 style="margin-bottom:16px">Data Diri</h2>
    <form method="post" action="profil.php" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="profil">
      <div class="grid-2">
        <div class="field">
          <label class="label" for="nama">Nama Lengkap</label>
          <input class="<?= kls($err_profil, 'nama') ?>" type="text" id="nama" name="nama" value="<?= e($nama) ?>">
          <?= psn($err_profil, 'nama') ?>
        </div>
        <div class="field">
          <label class="label" for="nip">NIP</label>
          <input class="input" type="text" id="nip" value="<?= e($u['nip']) ?>" readonly>
        </div>
        <div class="field">
          <label class="label" for="bagian">Bagian / Subdit</label>
          <input class="input" type="text" id="bagian" value="<?= e($u['nama_bagian']) ?>" readonly>
        </div>
        <div class="field">
          <label class="label" for="role">Peran</label>
          <input class="input" type="text" id="role" value="<?= $u['role'] === 'admin' ? 'Admin' : 'Staf' ?>" readonly>
        </div>
      </div>
      <div class="field">
        <label class="label" for="email">Email</label>
        <input class="<?= kls($err_profil, 'email') ?>" type="email" id="email" name="email" value="<?= e($email) ?>">
        <?= psn($err_profil, 'email') ?>
      </div>
      <p class="field-hint" style="margin:-4px 0 16px">NIP, bagian, dan peran hanya dapat diubah oleh Admin.</p>
      <button type="submit" class="btn btn-navy">Simpan Perubahan</button>
    </form>
  </div>

  <div class="card pad">
    <h2 style="margin-bottom:16px">Ubah Kata Sandi</h2>
    <form method="post" action="profil.php" novalidate autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="sandi">
      <div class="field">
        <label class="label" for="sandi_lama">Kata Sandi Saat Ini</label>
        <div class="pw">
          <input class="<?= kls($err_sandi, 'sandi_lama') ?>" type="password" id="sandi_lama" name="sandi_lama" autocomplete="current-password">
          <button type="button" class="pw-toggle" data-toggle-password="sandi_lama" aria-label="Tampilkan kata sandi">
            <?= ikon('eye', 18, 'on') ?><?= ikon('eye-off', 18, 'off') ?>
          </button>
        </div>
        <?= psn($err_sandi, 'sandi_lama') ?>
      </div>
      <div class="field">
        <label class="label" for="sandi_baru">Kata Sandi Baru</label>
        <div class="pw">
          <input class="<?= kls($err_sandi, 'sandi_baru') ?>" type="password" id="sandi_baru" name="sandi_baru" autocomplete="new-password" placeholder="Min. 8 karakter">
          <button type="button" class="pw-toggle" data-toggle-password="sandi_baru" aria-label="Tampilkan kata sandi">
            <?= ikon('eye', 18, 'on') ?><?= ikon('eye-off', 18, 'off') ?>
          </button>
        </div>
        <?= psn($err_sandi, 'sandi_baru') ?>
      </div>
      <div class="field">
        <label class="label" for="konfirmasi">Konfirmasi Kata Sandi Baru</label>
        <div class="pw">
          <input class="<?= kls($err_sandi, 'konfirmasi') ?>" type="password" id="konfirmasi" name="konfirmasi" autocomplete="new-password">
          <button type="button" class="pw-toggle" data-toggle-password="konfirmasi" aria-label="Tampilkan kata sandi">
            <?= ikon('eye', 18, 'on') ?><?= ikon('eye-off', 18, 'off') ?>
          </button>
        </div>
        <?= psn($err_sandi, 'konfirmasi') ?>
      </div>
      <button type="submit" class="btn btn-primary">Ubah Kata Sandi</button>
    </form>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>