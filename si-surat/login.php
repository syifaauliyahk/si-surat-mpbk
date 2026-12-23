<?php
require __DIR__ . '/includes/auth.php';

if (user_login()) {
    redirect('beranda.php');
}

const MAKS_GAGAL  = 5;    // jumlah gagal berturut-turut sebelum dikunci
const KUNCI_DETIK = 60;   // lama penguncian (detik)
// Hash palsu: dipakai agar waktu respons sama, baik NIP terdaftar maupun tidak
const HASH_PALSU  = '$2y$10$slasYmnW1zxWdhcnb75HDOLNsGwaoWxjchLCPh2wQ9fBQ1J4DgIb6';

$error = '';
$nip   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nip      = trim($_POST['nip'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $kunci    = $_SESSION['login_kunci'] ?? 0;

    if (!csrf_valid()) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    } elseif ($kunci > time()) {
        $error = 'Terlalu banyak percobaan gagal. Coba lagi dalam ' . ($kunci - time()) . ' detik.';
    } elseif ($nip === '' || $password === '') {
        $error = 'NIP dan kata sandi wajib diisi.';
    } else {
        $stmt = $pdo->prepare('SELECT id, password_hash, status_akun FROM users WHERE nip = ? LIMIT 1');
        $stmt->execute([$nip]);
        $user = $stmt->fetch();

        $cocok = password_verify($password, $user['password_hash'] ?? HASH_PALSU) && $user;

        if ($cocok) {
            if ($user['status_akun'] === 'menunggu') {
                $error = 'Akun Anda masih menunggu persetujuan Admin. Silakan coba lagi setelah disetujui.';
            } elseif ($user['status_akun'] !== 'aktif') {
                $error = 'Akun Anda dinonaktifkan. Silakan hubungi Admin.';
            } else {
                unset($_SESSION['login_gagal'], $_SESSION['login_kunci']);
                login_user($user);
                redirect('beranda.php');
            }
        } else {
            $_SESSION['login_gagal'] = ($_SESSION['login_gagal'] ?? 0) + 1;
            if ($_SESSION['login_gagal'] >= MAKS_GAGAL) {
                $_SESSION['login_kunci'] = time() + KUNCI_DETIK;
                $_SESSION['login_gagal'] = 0;
                $error = 'Terlalu banyak percobaan gagal. Coba lagi dalam ' . KUNCI_DETIK . ' detik.';
            } else {
                $error = 'NIP atau kata sandi salah.';
            }
        }
    }
}

$flash  = ambil_flash();
$judul  = 'Masuk';
$layout = 'auth';
require __DIR__ . '/includes/header.php';
?>
    <div class="auth-card">
      <p class="eyebrow">SI-Surat MPBK</p>
      <h1>Masuk ke Sistem</h1>
      <p class="lead">Gunakan NIP dan kata sandi yang telah terdaftar.</p>

      <?php tampil_flash($flash); ?>
      <?php if ($error !== ''): ?>
        <div class="alert alert-danger" role="alert"><?= ikon('alert-circle', 18) ?><span><?= e($error) ?></span></div>
      <?php endif; ?>

      <form method="post" autocomplete="on" novalidate>
        <?= csrf_field() ?>

        <div class="field">
          <label class="label" for="nip">NIP</label>
          <input class="input" type="text" id="nip" name="nip" value="<?= e($nip) ?>"
                 placeholder="Masukkan NIP" inputmode="numeric" autocomplete="username" autofocus>
        </div>

        <div class="field">
          <label class="label" for="password">Kata Sandi</label>
          <div class="pw">
            <input class="input" type="password" id="password" name="password"
                   placeholder="Masukkan kata sandi" autocomplete="current-password">
            <button type="button" class="pw-toggle" data-toggle-password="password" aria-label="Tampilkan kata sandi">
              <?= ikon('eye', 18, 'on') ?><?= ikon('eye-off', 18, 'off') ?>
            </button>
          </div>
        </div>

        <button type="submit" class="btn btn-primary btn-block">Masuk</button>
      </form>

      <p class="switch">Belum punya akun? <a href="register.php">Daftar di sini</a></p>
    </div>
<?php require __DIR__ . '/includes/footer.php'; ?>