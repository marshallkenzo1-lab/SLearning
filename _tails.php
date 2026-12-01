<?php
foreach (['quiz_soal', 'quiz'] as $name) {
    $d = file_get_contents('C:/xampp/mysql/data/slearning_db/' . $name . '.ibd');
    echo "=== $name ===", PHP_EOL;
    foreach ([0, 3, 4] as $p) {
        $pg = substr($d, $p * 16384, 16384);
        echo $p, ' start=', bin2hex(substr($pg, 0, 4)), ' end=', bin2hex(substr($pg, 16376, 8)), ' lsn=', bin2hex(substr($pg, 16, 8)), PHP_EOL;
    }
}
