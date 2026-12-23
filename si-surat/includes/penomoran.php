<?php
// includes/penomoran.php - aturan penomoran surat keluar MPBK

const MAKS_SEKALI_AMBIL = 30;     // jumlah nomor maksimal dalam satu kali pengambilan
const MAKS_ANGKA_SUFFIX = 99;     // suffix angka: 1 s.d. 99
const DAFTAR_HURUF      = 'abcdefghijklmnopqrstuvwxyz';

/** Kesalahan yang pesannya aman ditampilkan langsung ke pengguna. */
class NomorException extends Exception
{
}

/**
 * Format nomor:  nomor[.suffix]/TU/MPBK[/KODE]/tahun
 *   TU      -> 575/TU/MPBK/2026
 *   Bencana -> 563/TU/MPBK/BENCANA/2026
 *   Damkar  -> 570/TU/MPBK/DAMKAR/2026
 *   Terkait -> 531.a/TU/MPBK/2026   atau   531.1/TU/MPBK/BENCANA/2026
 */
function susun_nomor(int $urut, string $suffix, string $kode, int $tahun): string
{
    $dasar = $urut . ($suffix !== '' ? '.' . $suffix : '');
    return $dasar . '/TU/MPBK' . ($kode !== '' ? '/' . $kode : '') . '/' . $tahun;
}

/**
 * Ambil $jumlah suffix yang BELUM terpakai pada satu nomor induk.
 * $gaya: 'huruf' (a, b, c, ...) atau 'angka' (1, 2, 3, ...)
 */
function suffix_berikutnya(array $terpakai, string $gaya, int $jumlah): array
{
    $terpakai = array_map('strval', $terpakai);
    $kandidat = $gaya === 'angka'
        ? array_map('strval', range(1, MAKS_ANGKA_SUFFIX))
        : str_split(DAFTAR_HURUF);

    $hasil = [];
    foreach ($kandidat as $k) {
        if (!in_array($k, $terpakai, true)) {
            $hasil[] = $k;
            if (count($hasil) === $jumlah) {
                return $hasil;
            }
        }
    }
    $batas = $gaya === 'angka' ? MAKS_ANGKA_SUFFIX . ' angka' : '26 huruf';
    throw new NomorException(
        'Suffix pada nomor induk ini tidak cukup (maksimal ' . $batas . '). '
        . 'Pilih gaya suffix lain atau nomor induk lain.'
    );
}

/** Lencana berwarna untuk nama bagian. */
function badge_bagian(string $nama, string $warna): string
{
    if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $warna)) {
        $warna = '#58637A';
    }
    return '<span class="badge" style="background:' . $warna . '">' . e($nama) . '</span>';
}

/** Nama ikon untuk kartu bagian. */
function ikon_bagian(string $nama): string
{
    $n = strtolower($nama);
    if ($n === 'damkar') {
        return 'flame';
    }
    return $n === 'bencana' ? 'alert-triangle' : 'folder';
}

/**
 * Ambil satu atau beberapa nomor surat sekaligus, di dalam satu transaksi database.
 *
 * $in:
 *   tanggal    'YYYY-MM-DD'
 *   bagian     id bagian
 *   mode       'baru' (nomor urut berikutnya) atau 'terkait' (nomor induk + suffix)
 *   induk      id surat induk (khusus mode 'terkait')
 *   gaya       'huruf' atau 'angka' (khusus mode 'terkait')
 *   keterangan array keterangan, satu elemen = satu surat (1..30)
 *
 * Mengembalikan: [ ['id' => .., 'nomor' => .., 'keterangan' => ..], ... ]
 * Melempar NomorException bila ada aturan yang dilanggar.
 */
function ambil_nomor_sekali(PDO $pdo, array $in, int $user_id): array
{
    $tanggal = (string) ($in['tanggal'] ?? '');
    $mode    = (string) ($in['mode'] ?? '');
    $gaya    = (string) ($in['gaya'] ?? '');
    $daftar  = array_values($in['keterangan'] ?? []);
    $jumlah  = count($daftar);

    // ---------- Validasi di server (jangan percaya isi form) ----------
    $dt = DateTime::createFromFormat('!Y-m-d', $tanggal);
    if (!$dt || $dt->format('Y-m-d') !== $tanggal) {
        throw new NomorException('Tanggal surat tidak valid.');
    }
    if ($tanggal > date('Y-m-d')) {
        throw new NomorException('Tanggal surat tidak boleh melewati hari ini.');
    }
    if ($dt->format('Y') !== date('Y')) {
        throw new NomorException('Tanggal surat harus berada dalam tahun berjalan.');
    }
    $tahun = (int) $dt->format('Y');

    if ($jumlah < 1) {
        throw new NomorException('Keterangan surat wajib diisi.');
    }
    if ($jumlah > MAKS_SEKALI_AMBIL) {
        throw new NomorException('Maksimal ' . MAKS_SEKALI_AMBIL . ' nomor dalam satu kali pengambilan.');
    }
    foreach ($daftar as $ket) {
        if (!is_string($ket) || trim($ket) === '') {
            throw new NomorException('Keterangan tidak boleh kosong.');
        }
        if (mb_strlen($ket) > 500) {
            throw new NomorException('Keterangan terlalu panjang (maksimal 500 karakter per surat).');
        }
    }
    if (!in_array($mode, ['baru', 'terkait'], true)) {
        throw new NomorException('Jenis nomor tidak valid.');
    }
    if ($mode === 'terkait' && !in_array($gaya, ['huruf', 'angka'], true)) {
        throw new NomorException('Pilih gaya suffix: huruf atau angka.');
    }

    $st = $pdo->prepare('SELECT id, nama_bagian, kode_nomor FROM bagian WHERE id = ?');
    $st->execute([(int) ($in['bagian'] ?? 0)]);
    $bagian = $st->fetch();
    if (!$bagian) {
        throw new NomorException('Subdit/bagian tidak valid.');
    }
    $kode = (string) $bagian['kode_nomor'];

    // ---------- Transaksi: kunci baris supaya tidak bentrok antar pengguna ----------
    $pdo->beginTransaction();
    try {
        $rencana = [];   // tiap elemen: [nomor_urut, suffix, surat_induk_id]

        if ($mode === 'baru') {
            // Kunci baris counter lebih dulu (SELECT ... FOR UPDATE) agar pengambilan
            // bersamaan antre satu per satu, bukan saling menunggu (deadlock).
            $st = $pdo->prepare('SELECT no_terakhir FROM penomoran WHERE tahun = ? FOR UPDATE');
            $st->execute([$tahun]);
            $terakhir = $st->fetchColumn();
            if ($terakhir === false) {          // tahun baru: buat counter-nya
                $pdo->prepare('INSERT IGNORE INTO penomoran (tahun, no_terakhir) VALUES (?, 0)')->execute([$tahun]);
                $st->execute([$tahun]);
                $terakhir = $st->fetchColumn();
            }
            $terakhir = (int) $terakhir;

            // Nomor baru tidak boleh "mundur" dari tanggal nomor terakhir
            $st = $pdo->prepare(
                "SELECT nomor_urut, tanggal_surat FROM surat_keluar
                  WHERE tahun = ? AND suffix = '' ORDER BY nomor_urut DESC LIMIT 1"
            );
            $st->execute([$tahun]);
            $akhir = $st->fetch();
            if ($akhir && $tanggal < $akhir['tanggal_surat']) {
                throw new NomorException(
                    'Tanggal ' . tanggal_indo($tanggal) . ' lebih awal dari nomor terakhir ('
                    . $akhir['nomor_urut'] . ', ' . tanggal_indo($akhir['tanggal_surat'])
                    . '). Untuk tanggal ini gunakan "Surat terkait" pada nomor induk yang sesuai.'
                );
            }
            for ($i = 0; $i < $jumlah; $i++) {
                $rencana[] = [$terakhir + 1 + $i, '', null];
            }
        } else {
            $st = $pdo->prepare('SELECT id, tahun, nomor_urut, suffix, status_surat FROM surat_keluar WHERE id = ? FOR UPDATE');
            $st->execute([(int) ($in['induk'] ?? 0)]);
            $induk = $st->fetch();
            if (!$induk || $induk['suffix'] !== '') {
                throw new NomorException('Pilih nomor induk (surat utama) terlebih dahulu.');
            }
            if ($induk['status_surat'] !== 'aktif') {
                throw new NomorException('Nomor induk tersebut sudah dibatalkan.');
            }
            if ((int) $induk['tahun'] !== $tahun) {
                throw new NomorException('Nomor induk harus berasal dari tahun yang sama.');
            }
            $st = $pdo->prepare('SELECT suffix FROM surat_keluar WHERE tahun = ? AND nomor_urut = ?');
            $st->execute([$tahun, $induk['nomor_urut']]);
            $sfx = suffix_berikutnya($st->fetchAll(PDO::FETCH_COLUMN), $gaya, $jumlah);
            foreach ($sfx as $s) {
                $rencana[] = [(int) $induk['nomor_urut'], $s, (int) $induk['id']];
            }
        }

        // ---------- Simpan ----------
        $ins = $pdo->prepare(
            'INSERT INTO surat_keluar
               (tahun, nomor_urut, suffix, nomor_surat, tanggal_surat, bagian_id, keterangan, surat_induk_id, dibuat_oleh)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $log = $pdo->prepare('INSERT INTO log_aktivitas (user_id, surat_id, aksi) VALUES (?, ?, ?)');

        $hasil = [];
        foreach ($daftar as $i => $ket) {
            [$urut, $suffix, $induk_id] = $rencana[$i];
            $nomor = susun_nomor($urut, $suffix, $kode, $tahun);
            $ins->execute([$tahun, $urut, $suffix, $nomor, $tanggal, $bagian['id'], $ket, $induk_id, $user_id]);
            $id = (int) $pdo->lastInsertId();
            $log->execute([$user_id, $id, 'Ambil nomor surat']);
            $hasil[] = ['id' => $id, 'nomor' => $nomor, 'keterangan' => $ket];
        }
        if ($mode === 'baru') {
            $pdo->prepare('UPDATE penomoran SET no_terakhir = ? WHERE tahun = ?')
                ->execute([$terakhir + $jumlah, $tahun]);
        }

        $pdo->commit();
        return $hasil;
    } catch (NomorException $e) {
        $pdo->rollBack();
        throw $e;
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e->getCode() === '23000') {      // pelanggaran UNIQUE: nomor sudah terpakai
            throw new NomorException('Nomor bentrok dengan pengambilan lain. Silakan coba lagi.');
        }
        throw $e;
    }
}

/**
 * Pintu masuk pengambilan nomor. Bila database menolak karena deadlock
 * (SQLSTATE 40001), transaksi diulang otomatis sampai 3 kali.
 */
function ambil_nomor(PDO $pdo, array $in, int $user_id): array
{
    for ($percobaan = 1; ; $percobaan++) {
        try {
            return ambil_nomor_sekali($pdo, $in, $user_id);
        } catch (PDOException $e) {
            if ($e->getCode() === '40001' && $percobaan < 4) {
                usleep(random_int(20000, 80000));
                continue;
            }
            throw $e;
        }
    }
}