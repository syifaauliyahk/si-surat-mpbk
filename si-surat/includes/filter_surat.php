<?php
// includes/filter_surat.php - membaca filter Daftar Surat dari URL (dipakai Daftar & Ekspor)

/** 'YYYY-MM-DD' yang benar-benar ada di kalender? */
function tanggal_ok(string $t): bool
{
    return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $t)
        && checkdate((int) substr($t, 5, 2), (int) substr($t, 8, 2), (int) substr($t, 0, 4));
}

/**
 * Baca dan bersihkan filter dari $_GET.
 * Hasil: q, dari, sampai, bagian (int), status, sql (isi WHERE), param (nilai untuk tanda ?)
 */
function baca_filter_surat(array $get): array
{
    $teks = fn(string $k): string => (isset($get[$k]) && is_string($get[$k])) ? trim($get[$k]) : '';

    $q      = mb_substr($teks('q'), 0, 100);
    $dari   = $teks('dari');
    $sampai = $teks('sampai');
    $bagian = (int) $teks('bagian');
    $status = $teks('status');

    if ($dari !== '' && !tanggal_ok($dari))     { $dari = ''; }
    if ($sampai !== '' && !tanggal_ok($sampai)) { $sampai = ''; }
    if (!in_array($status, ['aktif', 'dibatalkan'], true)) { $status = ''; }

    $where = ['1 = 1'];
    $param = [];
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = '(s.nomor_surat LIKE ? OR s.keterangan LIKE ?)';
        array_push($param, $like, $like);
    }
    if ($dari !== '')   { $where[] = 's.tanggal_surat >= ?'; $param[] = $dari; }
    if ($sampai !== '') { $where[] = 's.tanggal_surat <= ?'; $param[] = $sampai; }
    if ($bagian > 0)    { $where[] = 's.bagian_id = ?';      $param[] = $bagian; }
    if ($status !== '') { $where[] = 's.status_surat = ?';   $param[] = $status; }

    return [
        'q' => $q, 'dari' => $dari, 'sampai' => $sampai, 'bagian' => $bagian, 'status' => $status,
        'sql' => implode(' AND ', $where), 'param' => $param,
    ];
}