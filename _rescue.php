<?php
$k = mysqli_connect('127.0.0.1', 'root', '', 'slearning_db', 3307);
if (!$k) { die('connect fail: ' . mysqli_connect_error()); }
echo "server: ", mysqli_get_server_info($k), PHP_EOL;
$r = mysqli_query($k, "SELECT * FROM quiz ORDER BY id");
if (!$r) { echo 'query fail: ', mysqli_error($k), PHP_EOL; exit; }
while ($x = mysqli_fetch_assoc($r)) echo json_encode($x), PHP_EOL;
echo 'rows=', mysqli_num_rows($r), PHP_EOL;
