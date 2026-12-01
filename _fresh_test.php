<?php
$k = @mysqli_connect('127.0.0.1', 'root', '', '', 3308);
if (!$k) { echo 'connect fail: ', mysqli_connect_error(), PHP_EOL; exit(1); }
mysqli_report(MYSQLI_REPORT_OFF);
mysqli_query($k, 'CREATE DATABASE IF NOT EXISTS recovertest DEFAULT CHARSET utf8mb4');
mysqli_select_db($k, 'recovertest');
$tables = [
'quiz_old_a' => "CREATE TABLE quiz_old_a (
    id INT AUTO_INCREMENT PRIMARY KEY,
    guru_id INT NOT NULL,
    kelas_id INT NOT NULL,
    judul VARCHAR(180) NOT NULL,
    deskripsi TEXT NULL,
    durasi_menit INT NOT NULL DEFAULT 30,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    published_at DATETIME NULL DEFAULT NULL,
    KEY guru_id (guru_id), KEY kelas_id (kelas_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
'quiz_old_b' => "CREATE TABLE quiz_old_b (
    id INT AUTO_INCREMENT PRIMARY KEY,
    guru_id INT NOT NULL,
    kelas_id INT NOT NULL,
    judul VARCHAR(180) NOT NULL,
    deskripsi TEXT NULL,
    durasi_menit INT NOT NULL DEFAULT 30,
    published_at DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY guru_id (guru_id), KEY kelas_id (kelas_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
'quiz_new' => "CREATE TABLE quiz_new (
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
    KEY guru_id (guru_id), KEY kelas_id (kelas_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];
foreach ($tables as $name => $sql) {
    mysqli_query($k, "DROP TABLE IF EXISTS $name");
    if (!mysqli_query($k, $sql)) { echo "$name create fail: ", mysqli_error($k), PHP_EOL; continue; }
    $ins = "INSERT INTO $name (id, guru_id, kelas_id, judul, deskripsi, durasi_menit, created_at, published_at) VALUES (1,2,2,'Quiz PPLG','Jawab yg bener',15,'2026-11-16 05:00:11',NULL)";
    if (!mysqli_query($k, $ins)) { echo "$name insert fail: ", mysqli_error($k), PHP_EOL; }
    $ins2 = "INSERT INTO $name (id, guru_id, kelas_id, judul, deskripsi, durasi_menit, created_at, published_at) VALUES (2,2,3,'Quiz Informatika','Kerjqkqnbsengqn beber',15,'2026-11-16 07:21:20',NULL)";
    if (!mysqli_query($k, $ins2)) { echo "$name insert2 fail: ", mysqli_error($k), PHP_EOL; }
}
echo "done\n";
foreach (['quiz_old_a','quiz_old_b','quiz_new'] as $t) {
    $r = mysqli_query($k, "SELECT * FROM $t");
    while ($x = mysqli_fetch_assoc($r)) echo $t, ' ', json_encode($x), PHP_EOL;
}
