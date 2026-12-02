<?php
$deadline = time() + 20;
$k = null;
while (time() < $deadline) {
    $k = @mysqli_connect('127.0.0.1', 'root', '', 'slearning_db', 3307);
    if ($k) break;
    usleep(300000);
}
if (!$k) { echo 'connect fail: ', mysqli_connect_error(), PHP_EOL; exit(1); }
echo 'server: ', mysqli_get_server_info($k), PHP_EOL;
mysqli_report(MYSQLI_REPORT_OFF);
foreach ([
    'SHOW CREATE TABLE quiz',
    'SHOW COLUMNS FROM quiz',
    "SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, CHARACTER_SET_NAME, COLLATION_NAME FROM information_schema.columns WHERE table_schema='slearning_db' AND table_name='quiz' ORDER BY ordinal_position",
    'SHOW INDEX FROM quiz',
] as $sql) {
    echo "===== $sql =====\n";
    $r = mysqli_query($k, $sql);
    if (!$r) { echo 'FAIL: ', mysqli_error($k), PHP_EOL; continue; }
    while ($x = mysqli_fetch_assoc($r)) echo json_encode($x, JSON_UNESCAPED_UNICODE), PHP_EOL;
}
