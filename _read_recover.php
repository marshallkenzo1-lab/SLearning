<?php
$deadline = time() + 20;
$k = null;
while (time() < $deadline) {
    $k = @mysqli_connect('127.0.0.1', 'root', '', 'recovertest', 3308);
    if ($k) break;
    usleep(300000);
}
if (!$k) { echo 'connect fail: ', mysqli_connect_error(), PHP_EOL; exit(1); }
mysqli_report(MYSQLI_REPORT_OFF);
echo 'server: ', mysqli_get_server_info($k), PHP_EOL;
$r = mysqli_query($k, 'SELECT * FROM quiz_recover ORDER BY id');
if (!$r) {
    echo 'SELECT FAIL: ', mysqli_error($k), PHP_EOL;
} else {
    $n = 0;
    while ($x = mysqli_fetch_assoc($r)) { $n++; echo json_encode($x, JSON_UNESCAPED_UNICODE), PHP_EOL; }
    echo 'rows=', $n, PHP_EOL;
}
$r = mysqli_query($k, 'SELECT id, guru_id, kelas_id, judul, deskripsi, durasi_menit, created_at FROM quiz_recover ORDER BY id');
if (!$r) echo 'SELECT2 FAIL: ', mysqli_error($k), PHP_EOL;
