# SI-Surat MPBK

Prototipe **sistem informasi pengambilan nomor surat keluar** berbasis web untuk
Direktorat Manajemen Penanggulangan Bencana dan Kebakaran (MPBK), Direktorat Jenderal
Bina Administrasi Kewilayahan.

Proyek ini disusun sebagai bagian dari laporan **Kuliah Kerja Lapangan (KKL)** Program Studi
Teknik Informatika, Universitas Islam Negeri Syarif Hidayatullah Jakarta (2026).

> **Catatan:** ini prototipe akademik yang berjalan di `localhost`. Ini **bukan** produk resmi
> dan repositori ini **tidak memuat data surat maupun akun nyata** milik instansi.

## Fitur

- **Penomoran otomatis dan berurutan** dengan format seragam per bagian, tanpa nomor ganda
  (transaksi basis data, penguncian baris, dan aturan UNIQUE).
- **Nomor sisipan** (surat terkait atau tanggal terlewat) berupa huruf `a`-`z` atau angka `1`-`99`.
  Jika tanggal surat lebih awal dari nomor terakhir, nomor baru ditolak dan pengguna diarahkan
  memilih nomor induk.
- **Ambil banyak nomor sekaligus** (maksimal 30), satu baris keterangan untuk satu surat,
  dengan awalan keterangan bersama dan tombol salin hasil (siap tempel ke spreadsheet).
- **Daftar surat**: pencarian, filter tanggal/bagian/status, dan halaman per 20 baris.
- **Ekspor Excel (.xlsx)** sesuai filter yang aktif (otomatis CSV bila ekstensi ZIP PHP tidak aktif).
- **Ubah keterangan** (pembuat surat atau Admin), serta **batalkan dan pulihkan** surat oleh Admin.
  Nomor tidak pernah dihapus atau dipakai ulang.
- **Beranda**: ringkasan per bulan (dengan pemilih bulan), total tahun berjalan, jumlah per bagian,
  dan lima surat terakhir.
- **Pendaftaran dengan persetujuan Admin**, manajemen pengguna (tambah, ubah, nonaktifkan, reset
  kata sandi), profil, dan ubah kata sandi.

## Instalasi

1. **Pasang dan jalankan XAMPP**, lalu nyalakan **Apache** dan **MySQL** di XAMPP Control Panel.
2. **Salin folder `si-surat`** dari repositori ini ke `C:\xampp\htdocs\`
   (hasilnya `C:\xampp\htdocs\si-surat\`).
3. **Impor basis data**: buka <http://localhost/phpmyadmin> → tab **Impor** → pilih
   `si_surat_struktur.sql` → **Kirim**.
4. **Cek koneksi**. Bawaannya host `127.0.0.1`, port `3306`, pengguna `root`, tanpa kata sandi
   (bawaan XAMPP).
5. **Buat akun Admin pertama**: buka <http://localhost/si-surat/setup/buat_admin.php>, isi
   formulirnya, lalu **hapus berkas `si-surat/setup/buat_admin.php`**. Halaman ini hanya dapat
   dibuka dari komputer lokal dan hanya selama belum ada Admin.
6. Buka <http://localhost/si-surat/> dan masuk dengan NIP dan kata sandi Admin tadi.

## Cara mencoba

1. Daftarkan akun lain lewat halaman **Daftar**. Akun berstatus *Menunggu* dan belum bisa masuk.
2. Masuk sebagai Admin → **Manajemen User** → tekan **Setujui** pada akun tersebut.
3. Masuk sebagai Staf → **Ambil No. Surat**. Coba satu nomor, banyak nomor, dan surat terkait
   (ubah tanggal ke tanggal sebelumnya agar nomor sisipan diwajibkan).
4. Lihat hasilnya di **Daftar Surat**, coba filter, ekspor Excel, serta batalkan dan pulihkan
   (sebagai Admin).

## Struktur repositori

```
si-surat-mpbk/
├── README.md
├── si_surat_struktur.sql           skrip basis data (struktur + data awal bagian)
└── si-surat/
    ├── index.php  login.php  logout.php  register.php
    ├── beranda.php  ambil-surat.php  daftar-surat.php  edit-surat.php
    ├── surat-aksi.php  ekspor-surat.php
    ├── manajemen-user.php  user-form.php  profil.php
    ├── config/        koneksi basis data (database.php, database.local.example.php)
    ├── includes/      auth, fungsi umum, penomoran, filter, pengguna, header/footer
    ├── assets/        css, js, gambar
    └── setup/         buat_admin.php (dihapus setelah dipakai)
```

## Basis data

| Tabel | Isi |
|---|---|
| `bagian` | Bencana, TU, Damkar beserta kode nomor dan warna lencana |
| `users` | Akun pengguna: peran (`staf`/`admin`) dan status (`aktif`/`nonaktif`/`menunggu`) |
| `surat_keluar` | Data surat, nomor, suffix, status (`aktif`/`dibatalkan`), dan relasi surat induk |
| `penomoran` | Nomor urut terakhir yang dipakai pada setiap tahun |
| `log_aktivitas` | Jejak aktivitas pengguna |


## Catatan pengembangan

<!-- Opsional. Sesuaikan dengan ketentuan kampus tentang alat bantu AI, lalu hapus bila tidak berlaku. -->
Sebagian kode dikembangkan dengan bantuan alat AI (Claude, Anthropic). Seluruh kode ditinjau,
dijalankan, dan diuji oleh penulis.

## Penulis

**Syifa Auliyah Kusumawardani** (NIM 11230910000114)
Program Studi Teknik Informatika, Fakultas Sains dan Teknologi,
UIN Syarif Hidayatullah Jakarta.
Dosen Pembimbing: Herlino Nanang, M.T., Ph.D.

## Lisensi

Hak cipta © 2026 Syifa Auliyah Kusumawardani. Dibuat untuk keperluan akademik (KKL).
Silakan hubungi penulis sebelum menggunakan ulang atau mengembangkannya.
Lambang Kementerian Dalam Negeri adalah milik Kementerian Dalam Negeri.
