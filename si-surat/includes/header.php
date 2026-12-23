<?php
/*
 * Variabel yang diisi halaman SEBELUM memanggil file ini:
 *   $judul  : judul halaman
 *   $layout : 'auth' (login/register) atau 'app' (halaman utama)
 *   $menu   : menu aktif di sidebar (beranda | ambil | daftar | user | profil)
 */
$layout = $layout ?? 'app';
$judul  = $judul  ?? 'SI-Surat';
$menu   = $menu   ?? '';
$u      = ($layout === 'app') ? user_login() : null;
if ($layout === 'app') {
    $flash = ambil_flash();      // halaman login/register mengambil flash-nya sendiri
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($judul) ?> · <?= e(APP_NAME) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="<?= $layout === 'auth' ? 'auth-body' : 'app-body' ?>">

<?php if ($layout === 'auth'): ?>
<div class="auth-shell">
  <aside class="auth-brand">
    <div class="brand-top">
      <div class="logo-tile logo-tile-lg">
        <img src="assets/img/logo-kemendagri.png" alt="Logo Kementerian Dalam Negeri"
             onerror="this.parentElement.style.display='none'">
      </div>
      <p class="brand-inst">
        Direktorat Manajemen Penanggulangan Bencana dan Kebakaran<br>
        Direktorat Jenderal Bina Administrasi Kewilayahan<br>
        Kementerian Dalam Negeri
      </p>
    </div>
    <div class="brand-bottom">
      <h2>Sistem Informasi<br>Surat Keluar</h2>
      <p>Pengambilan nomor surat yang tertib, otomatis, dan bebas duplikasi.</p>
    </div>
  </aside>
  <main class="auth-panel">

<?php else:
    $items = [
        ['beranda', 'Beranda',         'home',      'beranda.php'],
        ['ambil',   'Ambil No. Surat', 'file-plus', 'ambil-surat.php'],
        ['daftar',  'Daftar Surat',    'list',      'daftar-surat.php'],
    ];
        $menunggu = 0;          // jumlah akun yang menunggu persetujuan (hanya untuk Admin)
    if ($u && $u['role'] === 'admin') {
        $items[] = ['user', 'Manajemen User', 'users', 'manajemen-user.php'];
        $menunggu = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE status_akun = 'menunggu'")->fetchColumn();
    }
?>
<div class="app-shell">
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
      <div class="logo-tile">
        <img src="assets/img/logo-kemendagri.png" alt=""
             onerror="this.parentElement.style.display='none'">
      </div>
      <div>
        <div class="sidebar-title">SI-Surat</div>
        <div class="sidebar-sub">MPBK · Ditjen Bina Adwil</div>
      </div>
    </div>

    <nav class="nav" aria-label="Menu utama">
      <?php foreach ($items as [$kode, $label, $ik, $url]): ?>
        <a class="nav-link<?= $menu === $kode ? ' active' : '' ?>" href="<?= $url ?>"
           <?= $menu === $kode ? 'aria-current="page"' : '' ?>>
          <?= ikon($ik, 20) ?><span><?= e($label) ?></span>
          <?php if ($kode === 'user' && $menunggu > 0): ?>
            <span class="nav-count" title="<?= $menunggu ?> akun menunggu persetujuan"><?= $menunggu ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>

    <div class="nav nav-bottom">
      <a class="nav-link<?= $menu === 'profil' ? ' active' : '' ?>" href="profil.php"
         <?= $menu === 'profil' ? 'aria-current="page"' : '' ?>>
        <?= ikon('user', 20) ?><span>Profil</span>
      </a>
      <form method="post" action="logout.php">
        <?= csrf_field() ?>
        <button type="submit" class="nav-link nav-btn"><?= ikon('log-out', 20) ?><span>Keluar</span></button>
      </form>
    </div>
  </aside>
  <div class="sidebar-overlay" id="overlay"></div>

  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <button type="button" class="menu-btn" id="menuBtn" aria-label="Buka menu"><?= ikon('menu', 22) ?></button>
        <h1 class="page-title"><?= e($judul) ?></h1>
      </div>
      <?php if ($u): ?>
      <div class="user-chip">
        <div class="avatar"><?= e(inisial($u['nama_lengkap'])) ?></div>
        <div class="user-meta">
          <div class="user-name"><?= e($u['nama_lengkap']) ?></div>
          <div class="user-role"><?= $u['role'] === 'admin' ? 'Admin' : 'Staf' ?> · <?= e($u['nama_bagian']) ?></div>
        </div>
      </div>
      <?php endif; ?>
    </header>
    <main class="content">
      <?php tampil_flash($flash); ?>
<?php endif; ?>