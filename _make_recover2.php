<?php
$k = @mysqli_connect('127.0.0.1', 'root', '', '', 3308);
if (!$k) { echo 'connect fail: ', mysqli_connect_error(), PHP_EOL; exit(1); }
mysqli_report(MYSQLI_REPORT_OFF);
mysqli_query($k, 'CREATE DATABASE IF NOT EXISTS recovertest DEFAULT CHARSET utf8mb4');
mysqli_select_db($k, 'recovertest');
mysqli_query($k, 'DROP TABLE IF EXISTS quiz_recover2');
$sql = "CREATE TABLE quiz_recover2 (
    id INT AUTO_INCREMENT PRIMARY KEY,
    guru_id INT NOT NULL,
    kelas_id INT NOT NULL,
    judul VARCHAR(180) NOT NULL,
    deskripsi TEXT NULL,
    durasi_menit INT NOT NULL DEFAULT 30,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    published_at DATETIME NULL DEFAULT NULL,
    KEY guru_id (guru_id),
    KEY kelas_id (kelas_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
if (!mysqli_query($k, $sql)) { echo 'create fail: ', mysqli_error($k), PHP_EOL; exit(1); }
$r = mysqli_query($k, "SELECT FILE_SIZE, SPACE, ROW_FORMAT FROM information_schema.INNODB_SYS_TABLES WHERE NAME='recovertest/quiz_recover2'");
echo json_encode(mysqli_fetch_assoc($r)), PHP_EOL;
$r = mysqli_query($k, "SHOW INDEX FROM quiz_recover2");
while ($row = mysqli_fetch_assoc($r)) echo $row['Key_name'], ' seq=', $row['Seq_in_index'], ' col=', $row['Column_name'], PHP_EOL;
