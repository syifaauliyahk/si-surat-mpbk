<?php
// includes/pengguna.php - fungsi bantu pengguna, kata sandi, dan jejak aktivitas

const PESAN_SANDI = 'Kata sandi minimal 8 karakter, berisi huruf dan angka.';

/** Aturan kata sandi: minimal 8 karakter, memuat huruf dan angka. */
function sandi_valid(string $sandi): bool
{
    return strlen($sandi) >= 8
        && preg_match('/[A-Za-z]/', $sandi) === 1
        && preg_match('/[0-9]/', $sandi) === 1;
}

/** Catat aktivitas ke log_aktivitas. */
function catat_log(PDO $pdo, int $user_id, ?int $surat_id, string $aksi): void
{
    $st = $pdo->prepare('INSERT INTO log_aktivitas (user_id, surat_id, aksi) VALUES (?, ?, ?)');
    $st->execute([$user_id, $surat_id, mb_substr($aksi, 0, 255)]);
}

function badge_peran(string $role): string
{
    return $role === 'admin'
        ? '<span class="badge badge-navy">Admin</span>'
        : '<span class="badge badge-soft">Staf</span>';
}

function badge_status_akun(string $status): string
{
    if ($status === 'aktif') {
        return '<span class="badge badge-ok">Aktif</span>';
    }
    if ($status === 'menunggu') {
        return '<span class="badge badge-wait">Menunggu</span>';
    }
    return '<span class="badge badge-off">Nonaktif</span>';
}

/**
 * Kunci semua baris Admin aktif lalu kembalikan daftar id-nya.
 * Hanya dipanggil di dalam transaksi: dua Admin yang saling menonaktifkan
 * bersamaan tidak akan membuat sistem tanpa Admin sama sekali.
 */
function admin_aktif_terkunci(PDO $pdo): array
{
    return $pdo->query("SELECT id FROM users WHERE role = 'admin' AND status_akun = 'aktif' FOR UPDATE")
               ->fetchAll(PDO::FETCH_COLUMN);
}

/** Alamat kembali yang aman (hanya karakter query biasa) setelah sebuah aksi. */
function url_kembali(string $qs, string $halaman = 'daftar-surat.php'): string
{
    $qs = preg_replace('/[^A-Za-z0-9_=&%.+\-]/', '', $qs) ?? '';
    return $halaman . ($qs !== '' ? '?' . $qs : '');
}