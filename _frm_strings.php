<?php
$d = file_get_contents('C:/xampp/mysql/data/slearning_db/quiz.frm');
echo 'size=', strlen($d), PHP_EOL;
// Print runs of printable ASCII >= 3
preg_match_all('/[\x20-\x7e]{3,}/', $d, $m, PREG_OFFSET_CAPTURE);
foreach ($m[0] as $x) {
    printf("%5d  %s\n", $x[1], $x[0]);
}
