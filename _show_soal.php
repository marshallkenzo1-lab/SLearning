<?php
$k = @mysqli_connect('127.0.0.1', 'root', '', 'slearning_db', 3307);
if (!$k) { echo 'connect fail: ', mysqli_connect_error(), PHP_EOL; exit(1); }
mysqli_report(MYSQLI_REPORT_OFF);
foreach (['SHOW CREATE TABLE quiz_soal', 'SELECT * FROM quiz_soal ORDER BY id', 'SELECT * FROM quiz_hasil ORDER BY id'] as $sql) {
    echo "===== $sql =====\n";
    $r = mysqli_query($k, $sql);
    if (!$r) { echo 'FAIL: ', mysqli_error($k), PHP_EOL; continue; }
    while ($x = mysqli_fetch_assoc($r)) echo json_encode($x, JSON_UNESCAPED_UNICODE), PHP_EOL;
}
