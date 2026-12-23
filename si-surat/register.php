<?php
require __DIR__ . '/includes/auth.php';

if (user_login()) {
    redirect('beranda.php');
}

$bagian = daftar_bagian($pdo);
$id_bagian_valid = array_column($bagian, 'id');

$data   = ['nama' => '', 'nip' => '', 'bagian' => '', 'email' => ''];
$errors = [];
$error_umum = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data['nama']   = trim($_POST['nama'] ?? '');
    $data['nip']    = trim($_POST['nip'] ?? '');
    $data['bagian'] = trim($_POST['bagian'] ?? '');
    $data['email']  = trim($_POST['email'] ?? '');
    $password       = (string) ($_POST['password'] ?? '');
    $konfirmasi     = (string) ($_POST['konfirmasi'] ?? '');

    if (!csrf_valid()) {
        $error_umum = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    } else {
        // --- Validasi ---
        if (mb_strlen($data['nama']) < 3 || mb_strlen($data['nama']) > 100) {
            $errors['nama'] = 'Nama lengkap wajib diisi (3-100 karakter).';
        }
        if (!preg_match('/^[0-9]{8,25}$/', $data['nip'])) {
            $errors['nip'] = 'NIP harus berupa angka, 8-25 digit.';
        }
        if (!in_array((int) $data['bagian'], $id_bagian_valid, true)) {
            $errors['bagian'] = 'Pilih subdit/bagian Anda.';
        }
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($data['email']) > 100) {
            $errors['email'] = 'Format email tidak valid.';
        }
        if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            $errors['password'] = 'Kata sandi minimal 8 karakter, berisi huruf dan angka.';
        }
        if ($password !== $konfirmasi) {
            $errors['konfirmasi'] = 'Konfirmasi kata sandi tidak sama.';
        }

        // --- Cek NIP / email sudah terpakai ---
        if (!isset($errors['nip'])) {
            $s = $pdo->prepare('SELECT 1 FROM users WHERE nip = ?');
            $s->execute([$data['nip']]);
            if ($s->fetch()) {
                $errors['nip'] = 'NIP ini sudah terdaftar.';
            }
        }
        if (!isset($errors['email'])) {
            $s = $pdo->prepare('SELECT 1 FROM users WHERE email = ?');
            $s->execute([$data['email']]);
            if ($s->fetch()) {
                $errors['email'] = 'Email ini sudah terdaftar.';
            }
        }

        // --- Simpan ---
        if (!$errors) {
            try {
                // Semua akun baru otomatis berperan "staf". Admin yang menaikkan role.
                $stmt = $pdo->prepare(
                    "INSERT INTO users (nama_lengkap, nip, email, password_hash, bagian_id, role, status_akun)
                     VALUES (?, ?, ?, ?, ?, 'staf', 'menunggu')"
                );
                $stmt->execute([
                    $data['nama'], $data['nip'], $data['email'],
                    password_hash($password, PASSWORD_DEFAULT), (int) $data['bagian'],
                ]);
                flash('sukses', 'Akun Anda menunggu persetujuan Admin sebelum dapat dipakai masuk.');
                redirect('login.php');
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {      // pelanggaran UNIQUE (kondisi balapan)
                    $error_umum = 'NIP atau email sudah terdaftar.';
                } else {
                    throw $ex;
                }
            }
        }
    }
}

/** Bantu: kelas input + pesan kesalahan per kolom */
function kelas_input(array $errors, string $k): string
{
    return 'input' . (isset($errors[$k]) ? ' is-invalid' : '');
}
function pesan_error(array $errors, string $k): string
{
    return isset($errors[$k]) ? '<p class="field-error">' . e($errors[$k]) . '</p>' : '';
}

$judul  = 'Daftar';
$layout = 'auth';
require __DIR__ . '/includes/header.php';
?>
    <div class="auth-card">
      <p class="eyebrow">SI-Surat MPBK</p>
      <h1>Buat Akun Baru</h1>
      <p class="lead">Lengkapi data berikut. Akun baru aktif setelah disetujui Admin.</p>

      <?php if ($error_umum !== ''): ?>
        <div class="alert alert-danger" role="alert"><?= ikon('alert-circle', 18) ?><span><?= e($error_umum) ?></span></div>
      <?php endif; ?>

      <form method="post" novalidate>
        <?= csrf_field() ?>

        <div class="field">
          <label class="label" for="nama">Nama Lengkap</label>
          <input class="<?= kelas_input($errors, 'nama') ?>" type="text" id="nama" name="nama"
                 value="<?= e($data['nama']) ?>" placeholder="Masukkan nama lengkap" autocomplete="name">
          <?= pesan_error($errors, 'nama') ?>
        </div>

        <div class="grid-2">
          <div class="field">
            <label class="label" for="nip">NIP</label>
            <input class="<?= kelas_input($errors, 'nip') ?>" type="text" id="nip" name="nip"
                   value="<?= e($data['nip']) ?>" placeholder="Masukkan NIP" inputmode="numeric">
            <?= pesan_error($errors, 'nip') ?>
          </div>
          <div class="field">
            <label class="label" for="bagian">Subdit / Bagian</label>
            <select class="<?= kelas_input($errors, 'bagian') ?>" id="bagian" name="bagian">
              <option value="">Pilih bagian</option>
              <?php foreach ($bagian as $b): ?>
                <option value="<?= (int) $b['id'] ?>"<?= (string) $b['id'] === $data['bagian'] ? ' selected' : '' ?>>
                  <?= e($b['nama_bagian']) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <?= pesan_error($errors, 'bagian') ?>
          </div>
        </div>

        <div class="field">
          <label class="label" for="email">Email</label>
          <input class="<?= kelas_input($errors, 'email') ?>" type="email" id="email" name="email"
                 value="<?= e($data['email']) ?>" placeholder="Masukkan email" autocomplete="email">
          <?= pesan_error($errors, 'email') ?>
        </div>

        <div class="grid-2">
          <div class="field">
            <label class="label" for="password">Kata Sandi</label>
            <div class="pw">
              <input class="<?= kelas_input($errors, 'password') ?>" type="password" id="password" name="password"
                     placeholder="Min. 8 karakter" autocomplete="new-password">
              <button type="button" class="pw-toggle" data-toggle-password="password" aria-label="Tampilkan kata sandi">
                <?= ikon('eye', 18, 'on') ?><?= ikon('eye-off', 18, 'off') ?>
              </button>
            </div>
            <?= pesan_error($errors, 'password') ?>
          </div>
          <div class="field">
            <label class="label" for="konfirmasi">Konfirmasi Kata Sandi</label>
            <div class="pw">
              <input class="<?= kelas_input($errors, 'konfirmasi') ?>" type="password" id="konfirmasi" name="konfirmasi"
                     placeholder="Ulangi sandi" autocomplete="new-password">
              <button type="button" class="pw-toggle" data-toggle-password="konfirmasi" aria-label="Tampilkan kata sandi">
                <?= ikon('eye', 18, 'on') ?><?= ikon('eye-off', 18, 'off') ?>
              </button>
            </div>
            <?= pesan_error($errors, 'konfirmasi') ?>
          </div>
        </div>

        <button type="submit" class="btn btn-primary btn-block">Daftar</button>
      </form>

      <p class="switch">Sudah punya akun? <a href="login.php">Masuk di sini</a></p>
    </div>
<?php require __DIR__ . '/includes/footer.php'; ?>