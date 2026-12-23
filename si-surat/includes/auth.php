<?php
// includes/auth.php - sesi, autentikasi, otorisasi, dan proteksi CSRF

if (session_status() === PHP_SESSION_NONE) {
    session_name('SISURAT_SESS');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,      // cookie tidak bisa dibaca JavaScript
        'samesite' => 'Lax',     // mengurangi risiko CSRF lintas situs
    ]);
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/fungsi.php';

/* ------------------------- CSRF ------------------------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    $kiriman = $_POST['csrf'] ?? '';
    return is_string($kiriman) && hash_equals($_SESSION['csrf'] ?? '', $kiriman);
}

/* ---------------------- Pengguna ------------------------ */

/**
 * Pengguna yang sedang login (null jika belum login).
 * Data diambil dari database di setiap request, sehingga perubahan role
 * atau penonaktifan akun oleh Admin langsung berlaku.
 */
function user_login(): ?array
{
    global $pdo;
    static $user = false;            // cache selama satu request
    if ($user !== false) {
        return $user;
    }
    $user = null;
    $id = $_SESSION['user_id'] ?? null;
    if ($id) {
        $stmt = $pdo->prepare(
            'SELECT u.id, u.nama_lengkap, u.nip, u.email, u.role, u.status_akun,
                    u.bagian_id, b.nama_bagian
               FROM users u JOIN bagian b ON b.id = u.bagian_id
              WHERE u.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if ($row && $row['status_akun'] === 'aktif') {
            $user = $row;
        } else {
            unset($_SESSION['user_id']);
            flash('danger', 'Sesi Anda berakhir atau akun telah dinonaktifkan.');
        }
    }
    return $user;
}

function login_user(array $row): void
{
    session_regenerate_id(true);     // cegah session fixation
    $_SESSION['user_id'] = (int) $row['id'];
}

function wajib_login(): void
{
    if (!user_login()) {
        redirect('login.php');
    }
}

function wajib_admin(): void
{
    wajib_login();
    if (user_login()['role'] !== 'admin') {
        flash('danger', 'Anda tidak memiliki akses ke halaman tersebut.');
        redirect('beranda.php');
    }
}