-- =====================================================================
-- SI-Surat MPBK - Struktur basis data
-- Sistem Informasi Pengambilan Nomor Surat Keluar
-- =====================================================================

CREATE DATABASE IF NOT EXISTS si_surat
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE si_surat;

-- 1. Bagian / Subdit (menentukan kode pada nomor surat dan warna lencana)
CREATE TABLE bagian (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  nama_bagian  VARCHAR(50) NOT NULL UNIQUE,
  kode_nomor   VARCHAR(20) NOT NULL DEFAULT '',     -- BENCANA, DAMKAR; kosong untuk TU
  warna_badge  VARCHAR(7)  NOT NULL                 -- kode warna heksadesimal
) ENGINE=InnoDB;

-- 2. Pengguna
CREATE TABLE users (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  nama_lengkap   VARCHAR(100) NOT NULL,
  nip            VARCHAR(25)  NOT NULL UNIQUE,
  email          VARCHAR(100) NOT NULL UNIQUE,
  password_hash  VARCHAR(255) NOT NULL,             -- hasil password_hash(), bukan kata sandi asli
  bagian_id      INT NOT NULL,
  role           ENUM('staf','admin') NOT NULL DEFAULT 'staf',
  -- akun hasil pendaftaran diberi status 'menunggu' oleh aplikasi sampai disetujui Admin
  status_akun    ENUM('aktif','nonaktif','menunggu') NOT NULL DEFAULT 'aktif',
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_users_bagian FOREIGN KEY (bagian_id) REFERENCES bagian(id)
) ENGINE=InnoDB;

-- 3. Penomoran: nomor urut terakhir yang dipakai pada tiap tahun
CREATE TABLE penomoran (
  tahun        SMALLINT PRIMARY KEY,
  no_terakhir  INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

-- 4. Surat keluar
--    suffix: '' (kosong) = surat utama; 'a'..'z' atau '1'..'99' = surat terkait / sisipan
CREATE TABLE surat_keluar (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  tahun           SMALLINT NOT NULL,
  nomor_urut      INT NOT NULL,
  suffix          VARCHAR(5) NOT NULL DEFAULT '',
  nomor_surat     VARCHAR(50) NOT NULL UNIQUE,      -- mis. 531.a/TU/MPBK/BENCANA/2026
  tanggal_surat   DATE NOT NULL,
  bagian_id       INT NOT NULL,
  keterangan      TEXT NOT NULL,
  surat_induk_id  INT NULL,                         -- terisi bila surat terkait
  dibuat_oleh     INT NOT NULL,
  status_surat    ENUM('aktif','dibatalkan') NOT NULL DEFAULT 'aktif',
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_nomor (tahun, nomor_urut, suffix),  -- pagar terakhir anti nomor ganda
  CONSTRAINT fk_surat_bagian FOREIGN KEY (bagian_id)      REFERENCES bagian(id),
  CONSTRAINT fk_surat_induk  FOREIGN KEY (surat_induk_id) REFERENCES surat_keluar(id),
  CONSTRAINT fk_surat_user   FOREIGN KEY (dibuat_oleh)    REFERENCES users(id)
) ENGINE=InnoDB;

-- 5. Jejak aktivitas
CREATE TABLE log_aktivitas (
  id        INT AUTO_INCREMENT PRIMARY KEY,
  user_id   INT NOT NULL,
  surat_id  INT NULL,
  aksi      VARCHAR(255) NOT NULL,
  waktu     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_log_user  FOREIGN KEY (user_id)  REFERENCES users(id),
  CONSTRAINT fk_log_surat FOREIGN KEY (surat_id) REFERENCES surat_keluar(id)
) ENGINE=InnoDB;

-- =====================================================================
-- Data awal
-- =====================================================================
INSERT INTO bagian (nama_bagian, kode_nomor, warna_badge) VALUES
  ('Bencana', 'BENCANA', '#1F3A6E'),
  ('TU',      '',        '#1F6B3A'),
  ('Damkar',  'DAMKAR',  '#B31312');

-- Nomor terakhir yang sudah terpakai pada tahun berjalan.
-- Ubah angka 0 bila nomor pertama harus melanjutkan nomor yang sudah ada
-- (mis. 574 agar surat berikutnya bernomor 575). Baris tahun baru dibuat otomatis oleh aplikasi.
INSERT INTO penomoran (tahun, no_terakhir) VALUES (2026, 0);
