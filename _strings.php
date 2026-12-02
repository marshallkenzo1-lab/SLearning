<?php
$path = 'C:/xampp/mysql/data/slearning_db/quiz.ibd';
$data = file_get_contents($path);
$len = strlen($data);
echo 'size=', $len, ' pages=', intdiv($len, 16384), PHP_EOL;
for ($p = 0; $p < min(4, intdiv($len, 16384)); $p++) {
    $page = substr($data, $p * 16384, 96);
    echo "page $p: ";
    foreach (str_split($page, 16) as $chunk) echo bin2hex($chunk), ' ';
    echo PHP_EOL;
}
echo '--- printable strings >= 4 ---', PHP_EOL;
$run = '';
$start = 0;
for ($i = 0; $i <= $len; $i++) {
    $b = $i < $len ? ord($data[$i]) : 0;
    $ok = ($b >= 32 && $b <= 126) || $b === 9;
    if ($ok) {
        if ($run === '') $start = $i;
        $run .= chr($b);
    } else {
        if (strlen($run) >= 4) echo $start, ': ', $run, PHP_EOL;
        $run = '';
    }
}
