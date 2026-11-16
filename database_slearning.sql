-- ============================================================
-- SLearning — Skrip Database & Semua Tabel (versi lengkap)
-- Cara pakai:
--   1) Buka phpMyAdmin -> tab "Import" -> pilih file ini -> Kirim
--      ATAU lewat terminal:
--      C:\xampp\mysql\bin\mysql.exe -u root < database_slearning.sql
--   2) Selesai. Akun admin awal: username "admin", password "admin12345"
-- Catatan: aplikasi sebenarnya membuat semua ini otomatis saat
--          halaman dibuka, jadi skrip ini hanya untuk setup manual.
-- ============================================================

CREATE DATABASE IF NOT EXISTS slearning_db CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE slearning_db;

-- ------------------------------------------------------------
-- 1. LOGIN — akun semua peran (murid, guru, waka, admin)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS login (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    jenis ENUM('waka','guru','murid','admin') NOT NULL,
    level ENUM('super admin','admin','user') NOT NULL DEFAULT 'user',
    nis VARCHAR(30) NULL UNIQUE,
    jurusan VARCHAR(100) NULL,
    foto VARCHAR(255) NULL,
    status_persetujuan ENUM('pending','approved','rejected') NOT NULL DEFAULT 'approved'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 2. KELAS — ruang kelas yang dibuat guru
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS kelas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_kelas VARCHAR(100) NOT NULL,
    kode_gabung VARCHAR(30) NOT NULL UNIQUE,
    guru_id INT DEFAULT NULL,
    tahun_ajaran VARCHAR(9) NOT NULL DEFAULT '2026/2027',
    arsip TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY guru_id (guru_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 3. ANGGOTA_KELAS — murid yang bergabung ke kelas
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS anggota_kelas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kelas_id INT NOT NULL,
    user_id INT NOT NULL,
    status ENUM('pending','disetujui','ditolak') NOT NULL DEFAULT 'disetujui',
    joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_kelas_user (kelas_id, user_id),
    KEY user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 4. TUGAS — tugas yang dibuat guru per kelas
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tugas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    guru_id INT NOT NULL,
    kelas_id INT NOT NULL,
    judul_tugas VARCHAR(180) NOT NULL,
    deskripsi TEXT NULL,
    deadline DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY guru_id (guru_id),
    KEY kelas_id (kelas_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 5. PENGUMPULAN_TUGAS — file kumpulan murid + nilai & feedback
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS pengumpulan_tugas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tugas_id INT NOT NULL,
    user_id INT NOT NULL,
    nama_file VARCHAR(255) NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    nilai INT NULL DEFAULT NULL,
    feedback TEXT NULL,
    dikumpulkan_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_tugas_user (tugas_id, user_id),
    KEY user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 6. ABSENSI — sesi absensi yang dibuat guru
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS absensi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    guru_id INT NOT NULL,
    kelas_id INT NOT NULL,
    judul_absensi VARCHAR(180) NOT NULL,
    tanggal DATE NOT NULL,
    jam_mulai TIME NULL DEFAULT NULL,
    jam_selesai TIME NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY guru_id (guru_id),
    KEY kelas_id (kelas_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 7. ABSENSI_HADIR — kehadiran tiap murid per sesi absensi
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS absensi_hadir (
    id INT AUTO_INCREMENT PRIMARY KEY,
    absensi_id INT NOT NULL,
    user_id INT NOT NULL,
    status ENUM('hadir','izin','sakit','alpa') NOT NULL DEFAULT 'hadir',
    keterangan VARCHAR(255) NULL DEFAULT NULL,
    waktu TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_absen_user (absensi_id, user_id),
    KEY user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 8. QUIZ — quiz yang dibuat guru per kelas
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS quiz (
    id INT AUTO_INCREMENT PRIMARY KEY,
    guru_id INT NOT NULL,
    kelas_id INT NOT NULL,
    judul VARCHAR(180) NOT NULL,
    deskripsi TEXT NULL,
    durasi_menit INT NOT NULL DEFAULT 30,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY guru_id (guru_id),
    KEY kelas_id (kelas_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 9. QUIZ_SOAL — soal pilihan ganda untuk tiap quiz
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS quiz_soal (
    id INT AUTO_INCREMENT PRIMARY KEY,
    quiz_id INT NOT NULL,
    pertanyaan TEXT NOT NULL,
    opsi_a VARCHAR(255) NOT NULL,
    opsi_b VARCHAR(255) NOT NULL,
    opsi_c VARCHAR(255) NOT NULL,
    opsi_d VARCHAR(255) NOT NULL,
    kunci CHAR(1) NOT NULL DEFAULT 'A',
    gambar VARCHAR(255) NULL,
    KEY quiz_id (quiz_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 10. QUIZ_HASIL — hasil & skor murid per quiz
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS quiz_hasil (
    id INT AUTO_INCREMENT PRIMARY KEY,
    quiz_id INT NOT NULL,
    user_id INT NOT NULL,
    benar INT NOT NULL DEFAULT 0,
    total INT NOT NULL DEFAULT 0,
    skor INT NOT NULL DEFAULT 0,
    jawaban TEXT NULL,
    dikerjakan_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_quiz_user (quiz_id, user_id),
    KEY user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 11. REPORT_MURID — report murid yang dibuat guru
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS report_murid (
    id INT AUTO_INCREMENT PRIMARY KEY,
    guru_id INT NOT NULL,
    murid_id INT NOT NULL,
    alasan TEXT NOT NULL,
    tanggal TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY guru_id (guru_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 12. LAPORAN_PENGGUNA — laporan antar pengguna (fitur Waka)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS laporan_pengguna (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pelapor_id INT NOT NULL,
    terlapor_id INT NOT NULL,
    kategori VARCHAR(100) NOT NULL,
    deskripsi TEXT,
    status ENUM('pending','diproses','selesai') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY pelapor_id (pelapor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 13. PENGUMUMAN — broadcast pengumuman dari dashboard Waka
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS pengumuman (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    judul VARCHAR(255) NOT NULL,
    isi TEXT NOT NULL,
    target ENUM('semua','guru','murid') DEFAULT 'semua',
    waktu TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Akun admin awal (username: admin / password: admin12345)
-- Password sudah dalam bentuk hash bcrypt, JANGAN diubah manual.
-- ------------------------------------------------------------
INSERT IGNORE INTO login (nama, username, email, password, jenis, level, nis, status_persetujuan)
VALUES ('Super Admin', 'admin', NULL,
        '$2y$12$1Ys5rywit0DJqRRJzGiJ7uIKinfXQfcSh9qTOF2r/d/95CK2RysTu',
        'admin', 'super admin', NULL, 'approved');
