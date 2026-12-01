<?php
$k = @mysqli_connect('127.0.0.1', 'root', '', '', 3308);
if (!$k) { echo 'connect fail: ', mysqli_connect_error(), PHP_EOL; exit(1); }
mysqli_report(MYSQLI_REPORT_OFF);
mysqli_query($k, 'CREATE DATABASE IF NOT EXISTS recovertest DEFAULT CHARSET utf8mb4');
mysqli_select_db($k, 'recovertest');
mysqli_query($k, 'DROP TABLE IF EXISTS quiz_recover');
$sql = "CREATE TABLE quiz_recover (
    id INT AUTO_INCREMENT PRIMARY KEY,
    guru_id INT NOT NULL,
    kelas_id INT NOT NULL,
    judul VARCHAR(180) NOT NULL,
    deskripsi TEXT NULL,
    durasi_menit INT NOT NULL DEFAULT 30,
    published_at DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY guru_id (guru_id),
    KEY kelas_id (kelas_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
if (!mysqli_query($k, $sql)) { echo 'create fail: ', mysqli_error($k), PHP_EOL; exit(1); }
$r = mysqli_query($k, 'SHOW CREATE TABLE quiz_recover');
echo json_encode(mysqli_fetch_assoc($r), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), PHP_EOL;
$r = mysqli_query($k, 'SHOW TABLE STATUS LIKE \'quiz_recover\'');
echo json_encode(mysqli_fetch_assoc($r), JSON_UNESCAPED_UNICODE), PHP_EOL;
$r = mysqli_query($k, 'SELECT @@innodb_default_row_format AS rf, @@version AS v');
echo json_encode(mysqli_fetch_assoc($r)), PHP_EOL;
