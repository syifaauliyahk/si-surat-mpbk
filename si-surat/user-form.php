<?php
// user-form.php - tambah atau ubah pengguna (khusus Admin)
require __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/pengguna.php';
wajib_admin();
$u = user_login();

$id   = (int) ($_GET['id'] ?? 0);
$edit = $id > 0;
$target = null;
if ($edit) {
    $st = $pdo->prepare('SELECT id, nama_lengkap, nip, email, bagian_id, role, status_akun FROM users WHERE id = ?');
    $st->execute([$id]);
    $target = $st->fetch();
    if (!$target) {
        flash('danger', 'Pengguna tidak ditemukan.');
        redirect('manajemen-user.php');
    }
}
$diri_sendiri = $edit && $id === (int) $u['id'];

$bagian = daftar_bagian($pdo);
$ids    = array_column($bagian, 'id');

$d = $edit
    ? ['nama' => $target['nama_lengkap'], 'nip' => $target['nip'], 'email' => $target['email'],
       'bagian' => (string) $target['bagian_id'], 'role' => $target['role'], 'status' => $target['status_akun']]
    : ['nama' => '', 'nip' => '', 'email' => '', 'bagian' => '', 'role' => 'staf', 'status' => 'aktif'];
$errors     = [];
$error_umum = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $d['nama']   = trim((string) ($_POST['nama'] ?? ''));
    $d['nip']    = trim((string) ($_POST['nip'] ?? ''));
    $d['email']  = trim((string) ($_POST['email'] ?? ''));
    $d['bagian'] = trim((string) ($_POST['bagian'] ?? ''));
    if (!$diri_sendiri) {                       // Admin tidak bisa mengubah peran/status akunnya sendiri
        $d['role']   = trim((string) ($_POST['role'] ?? ''));
        $d['status'] = trim((string) ($_POST['status'] ?? ''));
    }
    $sandi      = (string) ($_POST['password'] ?? '');
    $konfirmasi = (string) ($_POST['konfirmasi'] ?? '');

    if (!csrf_valid()) {
        $error_umum = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    } else {
        if (mb_strlen($d['nama']) < 3 || mb_strlen($d['nama']) > 100) {
            $errors['nama'] = 'Nama lengkap wajib diisi (3-100 karakter).';
        }
        if (!preg_match('/^[0-9]{8,25}$/', $d['nip'])) {
            $errors['nip'] = 'NIP harus berupa angka, 8-25 digit.';
        }
        if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($d['email']) > 100) {
            $errors['email'] = 'Format email tidak valid.';
        }
        if (!in_array((int) $d['bagian'], $ids, true)) {
            $errors['bagian'] = 'Pilih subdit/bagian.';
        }
        if (!in_array($d['role'], ['staf', 'admin'], true)) {
            $errors['role'] = 'Peran tidak valid.';
        }
        if (!in_array($d['status'], ['aktif', 'nonaktif', 'menunggu'], true)) {
            $errors['status'] = 'Status tidak valid.';
        }
        if (!$edit || $sandi !== '') {            // saat ubah: kosong = kata sandi tidak diganti
            if (!sandi_valid($sandi)) {
                $errors['password'] = PESAN_SANDI;
            } elseif ($sandi !== $konfirmasi) {
                $errors['konfirmasi'] = 'Konfirmasi kata sandi tidak sama.';
            }
        }

        if (!$errors) {                           // NIP / email tidak boleh dipakai pengguna lain
            $s = $pdo->prepare('SELECT nip, email FROM users WHERE (nip = ? OR email = ?) AND id <> ?');
            $s->execute([$d['nip'], $d['email'], $id]);
            foreach ($s->fetchAll() as $r) {
                if ($r['nip'] === $d['nip']) {
                    $errors['nip'] = 'NIP ini sudah dipakai pengguna lain.';
                }
                if (strcasecmp($r['email'], $d['email']) === 0) {
                    $errors['email'] = 'Email ini sudah dipakai pengguna lain.';
                }
            }
        }

        if (!$errors) {
            $pdo->beginTransaction();
            try {
                if ($edit) {
                    $admin_aktif = admin_aktif_terkunci($pdo);
                    $st = $pdo->prepare('SELECT role, status_akun FROM users WHERE id = ? FOR UPDATE');
                    $st->execute([$id]);
                    $kini = $st->fetch();
                    $kehilangan_admin = $kini['role'] === 'admin' && $kini['status_akun'] === 'aktif'
                        && ($d['role'] !== 'admin' || $d['status'] !== 'aktif');
                    if ($kehilangan_admin && count($admin_aktif) <= 1) {
                        throw new RuntimeException('Tidak bisa: ini satu-satunya Admin aktif.');
                    }
                    $sql = 'UPDATE users SET nama_lengkap = ?, nip = ?, email = ?, bagian_id = ?, role = ?, status_akun = ?';
                    $par = [$d['nama'], $d['nip'], $d['email'], (int) $d['bagian'], $d['role'], $d['status']];
                    if ($sandi !== '') {
                        $sql .= ', password_hash = ?';
                        $par[] = password_hash($sandi, PASSWORD_DEFAULT);
                    }
                    $pdo->prepare($sql . ' WHERE id = ?')->execute(array_merge($par, [$id]));
                    catat_log($pdo, (int) $u['id'], null,
                        'Ubah pengguna ' . $d['nip'] . ($sandi !== '' ? ' (kata sandi direset)' : ''));
                } else {
                    $pdo->prepare(
                        'INSERT INTO users (nama_lengkap, nip, email, password_hash, bagian_id, role, status_akun)
                         VALUES (?, ?, ?, ?, ?, ?, ?)'
                    )->execute([$d['nama'], $d['nip'], $d['email'], password_hash($sandi, PASSWORD_DEFAULT),
                                (int) $d['bagian'], $d['role'], $d['status']]);
                    catat_log($pdo, (int) $u['id'], null, 'Tambah pengguna ' . $d['nip'] . ' (' . $d['role'] . ')');
                }
                $pdo->commit();
                flash('sukses', $edit ? 'Data pengguna diperbarui.' : 'Pengguna baru berhasil ditambahkan.');
                redirect('manajemen-user.php');
            } catch (RuntimeException $e) {
                $pdo->rollBack();
                $error_umum = $e->getMessage();
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e->getCode() !== '23000') {
                    throw $e;
                }
                $error_umum = 'NIP atau email sudah dipakai pengguna lain.';
            }
        }
    }
}

function kls(array $errors, string $k): string { return 'input' . (isset($errors[$k]) ? ' is-invalid' : ''); }
function psn(array $errors, string $k): string { return isset($errors[$k]) ? '<p class="field-error">' . e($errors[$k]) . '</p>' : ''; }

$judul = $edit ? 'Edit Pengguna' : 'Tambah Pengguna';
$menu  = 'user';
require __DIR__ . '/includes/header.php';
?>
<div class="form-wrap">
  <div class="card pad">
    <h2 style="margin-bottom:4px"><?= $edit ? 'Edit Pengguna' : 'Tambah Pengguna Baru' ?></h2>
    <p class="muted" style="margin-bottom:20px">
      <?= $edit ? 'Ubah data, peran, atau status akun. Isi kata sandi hanya bila ingin mengganti (reset).'
                : 'Akun baru dapat langsung dipakai untuk masuk dengan NIP dan kata sandi di bawah.' ?>
    </p>

    <?php if ($error_umum !== ''): ?>
      <div class="alert alert-danger" role="alert"><?= ikon('alert-circle', 18) ?><span><?= e($error_umum) ?></span></div>
    <?php endif; ?>
    <?php if ($diri_sendiri): ?>
      <div class="notice"><?= ikon('alert-circle', 18) ?><span>Ini akun Anda sendiri. Peran dan status tidak dapat diubah di sini supaya Anda tidak terkunci dari sistem.</span></div>
    <?php endif; ?>

    <form method="post" action="user-form.php<?= $edit ? '?id=' . (int) $id : '' ?>" novalidate>
      <?= csrf_field() ?>

      <div class="field">
        <label class="label" for="nama">Nama Lengkap</label>
        <input class="<?= kls($errors, 'nama') ?>" type="text" id="nama" name="nama" value="<?= e($d['nama']) ?>">
        <?= psn($errors, 'nama') ?>
      </div>

      <div class="grid-2">
        <div class="field">
          <label class="label" for="nip">NIP</label>
          <input class="<?= kls($errors, 'nip') ?>" type="text" id="nip" name="nip" value="<?= e($d['nip']) ?>" inputmode="numeric">
          <?= psn($errors, 'nip') ?>
        </div>
        <div class="field">
          <label class="label" for="bagian">Subdit / Bagian</label>
          <select class="<?= kls($errors, 'bagian') ?>" id="bagian" name="bagian">
            <option value="">Pilih bagian</option>
            <?php foreach ($bagian as $b): ?>
              <option value="<?= (int) $b['id'] ?>"<?= (string) $b['id'] === $d['bagian'] ? ' selected' : '' ?>><?= e($b['nama_bagian']) ?></option>
            <?php endforeach; ?>
          </select>
          <?= psn($errors, 'bagian') ?>
        </div>
      </div>

      <div class="field">
        <label class="label" for="email">Email</label>
        <input class="<?= kls($errors, 'email') ?>" type="email" id="email" name="email" value="<?= e($d['email']) ?>">
        <?= psn($errors, 'email') ?>
      </div>

      <div class="grid-2">
        <div class="field">
          <label class="label" for="role">Peran</label>
          <select class="<?= kls($errors, 'role') ?>" id="role" name="role"<?= $diri_sendiri ? ' disabled' : '' ?>>
            <option value="staf"<?= $d['role'] === 'staf' ? ' selected' : '' ?>>Staf</option>
            <option value="admin"<?= $d['role'] === 'admin' ? ' selected' : '' ?>>Admin</option>
          </select>
          <?= psn($errors, 'role') ?>
        </div>
        <div class="field">
          <label class="label" for="status">Status Akun</label>
          <select class="<?= kls($errors, 'status') ?>" id="status" name="status"<?= $diri_sendiri ? ' disabled' : '' ?>>
            <option value="aktif"<?= $d['status'] === 'aktif' ? ' selected' : '' ?>>Aktif</option>
            <option value="menunggu"<?= $d['status'] === 'menunggu' ? ' selected' : '' ?>>Menunggu persetujuan</option>
            <option value="nonaktif"<?= $d['status'] === 'nonaktif' ? ' selected' : '' ?>>Nonaktif</option>
          </select>
          <?= psn($errors, 'status') ?>
        </div>
      </div>

      <div class="grid-2">
        <div class="field">
          <label class="label" for="password"><?= $edit ? 'Kata Sandi Baru (opsional)' : 'Kata Sandi' ?></label>
          <div class="pw">
            <input class="<?= kls($errors, 'password') ?>" type="password" id="password" name="password" autocomplete="new-password"
                   placeholder="<?= $edit ? 'Kosongkan bila tidak diganti' : 'Min. 8 karakter' ?>">
            <button type="button" class="pw-toggle" data-toggle-password="password" aria-label="Tampilkan kata sandi">
              <?= ikon('eye', 18, 'on') ?><?= ikon('eye-off', 18, 'off') ?>
            </button>
          </div>
          <?= psn($errors, 'password') ?>
        </div>
        <div class="field">
          <label class="label" for="konfirmasi">Konfirmasi Kata Sandi</label>
          <div class="pw">
            <input class="<?= kls($errors, 'konfirmasi') ?>" type="password" id="konfirmasi" name="konfirmasi" autocomplete="new-password"
                   placeholder="Ulangi sandi">
            <button type="button" class="pw-toggle" data-toggle-password="konfirmasi" aria-label="Tampilkan kata sandi">
              <?= ikon('eye', 18, 'on') ?><?= ikon('eye-off', 18, 'off') ?>
            </button>
          </div>
          <?= psn($errors, 'konfirmasi') ?>
        </div>
      </div>

      <div style="display:flex;gap:10px;margin-top:6px">
        <button type="submit" class="btn btn-primary"><?= $edit ? 'Simpan Perubahan' : 'Tambah Pengguna' ?></button>
        <a class="btn btn-outline" href="manajemen-user.php">Batal</a>
      </div>
    </form>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>