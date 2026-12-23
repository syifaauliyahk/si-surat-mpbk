<?php
/*
 * Pembuat akun Admin pertama. Jalankan SEKALI, lalu HAPUS file ini.
 * Hanya bisa diakses dari komputer ini (localhost) dan hanya selama belum ada akun Admin.
 */
require __DIR__ . '/../includes/auth.php';

$lokal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
$sudah_ada_admin = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() > 0;

$bagian = daftar_bagian($pdo);
$ids    = array_column($bagian, 'id');
$data   = ['nama' => '', 'nip' => '', 'email' => '', 'bagian' => ''];
$errors = [];
$selesai = false;

if ($lokal && !$sudah_ada_admin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data['nama']   = trim($_POST['nama'] ?? '');
    $data['nip']    = trim($_POST['nip'] ?? '');
    $data['email']  = trim($_POST['email'] ?? '');
    $data['bagian'] = trim($_POST['bagian'] ?? '');
    $password       = (string) ($_POST['password'] ?? '');
    $konfirmasi     = (string) ($_POST['konfirmasi'] ?? '');

    if (!csrf_valid())                                           $errors['umum']       = 'Sesi tidak valid, muat ulang halaman.';
    if (mb_strlen($data['nama']) < 3)                            $errors['nama']       = 'Nama wajib diisi.';
    if (!preg_match('/^[0-9]{8,25}$/', $data['nip']))            $errors['nip']        = 'NIP harus angka, 8-25 digit.';
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL))      $errors['email']      = 'Format email tidak valid.';
    if (!in_array((int) $data['bagian'], $ids, true))            $errors['bagian']     = 'Pilih bagian.';
    if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password))
                                                                 $errors['password']   = 'Minimal 8 karakter, berisi huruf dan angka.';
    if ($password !== $konfirmasi)                               $errors['konfirmasi'] = 'Konfirmasi tidak sama.';

    // NIP / email tidak boleh sudah terdaftar (mis. dari halaman Register)
    if (!$errors) {
        $s = $pdo->prepare('SELECT nip, email FROM users WHERE nip = ? OR email = ?');
        $s->execute([$data['nip'], $data['email']]);
        foreach ($s->fetchAll() as $r) {
            if ($r['nip'] === $data['nip']) {
                $errors['nip'] = 'NIP ini sudah terdaftar. Naikkan akun itu jadi Admin lewat SQL (lihat petunjuk).';
            }
            if (strcasecmp($r['email'], $data['email']) === 0) {
                $errors['email'] = 'Email ini sudah terdaftar.';
            }
        }
    }

    if (!$errors) {
        $stmt = $pdo->prepare(
            "INSERT INTO users (nama_lengkap, nip, email, password_hash, bagian_id, role, status_akun)
             VALUES (?, ?, ?, ?, ?, 'admin', 'aktif')"
        );
        $stmt->execute([
            $data['nama'], $data['nip'], $data['email'],
            password_hash($password, PASSWORD_DEFAULT), (int) $data['bagian'],
        ]);
        $selesai = true;
    }
}

function ki(array $errors, string $k): string { return 'input' . (isset($errors[$k]) ? ' is-invalid' : ''); }
function pe(array $errors, string $k): string { return isset($errors[$k]) ? '<p class="field-error">' . e($errors[$k]) . '</p>' : ''; }
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Buat Admin · <?= e(APP_NAME) ?></title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="auth-body">
<main class="auth-panel" style="min-height:100vh">
  <div class="auth-card">
    <p class="eyebrow">Pengaturan Awal</p>
    <h1>Buat Akun Admin</h1>

<?php if (!$lokal): ?>
    <div class="alert alert-danger" style="margin-top:20px"><?= ikon('alert-circle', 18) ?><span>Halaman ini hanya bisa dibuka dari komputer lokal.</span></div>

<?php elseif ($selesai): ?>
    <div class="alert alert-success" style="margin-top:20px"><?= ikon('check-circle', 18) ?><span>Akun Admin berhasil dibuat.</span></div>
    <p class="lead" style="margin-bottom:12px">Langkah terakhir: <strong>hapus file</strong> <code>setup/buat_admin.php</code> dari folder proyek, lalu masuk lewat halaman login.</p>
    <a class="btn btn-primary btn-block" href="../login.php">Ke Halaman Login</a>

<?php elseif ($sudah_ada_admin): ?>
    <div class="alert alert-info" style="margin-top:20px"><?= ikon('alert-circle', 18) ?><span>Akun Admin sudah ada. Hapus file <code>setup/buat_admin.php</code> dari folder proyek.</span></div>
    <a class="btn btn-outline btn-block" href="../login.php">Ke Halaman Login</a>

<?php else: ?>
    <p class="lead">Akun ini akan memiliki hak penuh untuk mengelola pengguna dan membatalkan surat.</p>
    <?php if (isset($errors['umum'])): ?>
      <div class="alert alert-danger"><?= ikon('alert-circle', 18) ?><span><?= e($errors['umum']) ?></span></div>
    <?php endif; ?>
    <form method="post" novalidate>
      <?= csrf_field() ?>
      <div class="field">
        <label class="label" for="nama">Nama Lengkap</label>
        <input class="<?= ki($errors, 'nama') ?>" type="text" id="nama" name="nama" value="<?= e($data['nama']) ?>">
        <?= pe($errors, 'nama') ?>
      </div>
      <div class="grid-2">
        <div class="field">
          <label class="label" for="nip">NIP</label>
          <input class="<?= ki($errors, 'nip') ?>" type="text" id="nip" name="nip" value="<?= e($data['nip']) ?>" inputmode="numeric">
          <?= pe($errors, 'nip') ?>
        </div>
        <div class="field">
          <label class="label" for="bagian">Bagian</label>
          <select class="<?= ki($errors, 'bagian') ?>" id="bagian" name="bagian">
            <option value="">Pilih bagian</option>
            <?php foreach ($bagian as $b): ?>
              <option value="<?= (int) $b['id'] ?>"<?= (string) $b['id'] === $data['bagian'] ? ' selected' : '' ?>><?= e($b['nama_bagian']) ?></option>
            <?php endforeach; ?>
          </select>
          <?= pe($errors, 'bagian') ?>
        </div>
      </div>
      <div class="field">
        <label class="label" for="email">Email</label>
        <input class="<?= ki($errors, 'email') ?>" type="email" id="email" name="email" value="<?= e($data['email']) ?>">
        <?= pe($errors, 'email') ?>
      </div>
      <div class="grid-2">
        <div class="field">
          <label class="label" for="password">Kata Sandi</label>
          <input class="<?= ki($errors, 'password') ?>" type="password" id="password" name="password" autocomplete="new-password">
          <?= pe($errors, 'password') ?>
        </div>
        <div class="field">
          <label class="label" for="konfirmasi">Konfirmasi</label>
          <input class="<?= ki($errors, 'konfirmasi') ?>" type="password" id="konfirmasi" name="konfirmasi" autocomplete="new-password">
          <?= pe($errors, 'konfirmasi') ?>
        </div>
      </div>
      <button type="submit" class="btn btn-primary btn-block">Buat Admin</button>
    </form>
<?php endif; ?>
  </div>
</main>
</body>
</html>