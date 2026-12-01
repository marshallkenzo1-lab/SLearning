<?php
$deadline = time() + 25;
$k = null;
while (time() < $deadline) {
    $k = @mysqli_connect('127.0.0.1', 'root', '', 'slearning_db', 3307);
    if ($k) break;
    sleep(1);
}
if (!$k) { echo 'connect fail: ', mysqli_connect_error(), PHP_EOL; exit(1); }
echo 'server: ', mysqli_get_server_info($k), PHP_EOL;
mysqli_report(MYSQLI_REPORT_OFF);
$r = mysqli_query($k, 'SELECT * FROM quiz ORDER BY id');
if (!$r) { echo 'quiz query fail: ', mysqli_error($k), PHP_EOL; exit(2); }
echo 'rows=', mysqli_num_rows($r), PHP_EOL;
while ($x = mysqli_fetch_assoc($r)) echo json_encode($x, JSON_UNESCAPED_UNICODE), PHP_EOL;
