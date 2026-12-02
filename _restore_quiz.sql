SET NAMES utf8mb4;
DROP TABLE IF EXISTS slearning_db.quiz;
CREATE TABLE slearning_db.quiz (
    id INT AUTO_INCREMENT PRIMARY KEY,
    guru_id INT NOT NULL,
    kelas_id INT NOT NULL,
    judul VARCHAR(180) NOT NULL,
    deskripsi TEXT NULL,
    durasi_menit INT NOT NULL DEFAULT 30,
    durasi_soal INT NOT NULL DEFAULT 0,
    mode ENUM('mandiri','live') NOT NULL DEFAULT 'mandiri',
    acak_soal TINYINT(1) NOT NULL DEFAULT 0,
    live_status ENUM('off','live','ended') NOT NULL DEFAULT 'off',
    live_mulai DATETIME NULL DEFAULT NULL,
    live_selesai DATETIME NULL DEFAULT NULL,
    published_at DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY guru_id (guru_id),
    KEY kelas_id (kelas_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO slearning_db.quiz (id, guru_id, kelas_id, judul, deskripsi, durasi_menit, published_at, created_at) VALUES
(1, 2, 2, 'Quiz PPLG', 'Jawab yg bener', 15, '2026-11-16 11:00:11', '2026-11-16 11:00:11'),
(2, 2, 3, 'Quiz Informatika', 'Kerjqkqnbsengqn beber', 15, '2026-11-16 13:21:20', '2026-11-16 13:21:20'),
(3, 20, 4, 'Quiz Uji Otomatis', 'Uji', 10, '2026-11-28 16:46:02', '2026-11-28 16:46:02'),
(4, 20, 4, 'Quiz UI Test', 'Uji dari browser', 10, '2026-11-28 16:47:25', '2026-11-28 16:47:25'),
(6, 2, 3, 'sASasaS', 'ADADAD', 15, '2026-11-28 17:38:02', '2026-11-28 17:30:40'),
(7, 2, 3, 'Basis data', 'BIASA AJA', 15, '2026-11-29 19:44:53', '2026-11-29 19:43:42'),
(8, 20, 4, 'Quiz Uji Fitur Baru', 'Quiz sementara untuk pengujian otomatis.', 2, '2026-12-01 21:49:17', '2026-12-01 21:48:42');
ALTER TABLE slearning_db.quiz AUTO_INCREMENT = 9;
SELECT id, guru_id, kelas_id, judul, durasi_menit, mode, live_status, published_at, created_at FROM slearning_db.quiz ORDER BY id;
