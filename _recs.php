<?php
$d = file_get_contents('C:/xampp/mysql/data/slearning_db/quiz.ibd');
foreach ([3, 4, 5] as $pg) {
    echo "===== page $pg =====", PHP_EOL;
    $o = $pg * 16384;
    $p = substr($d, $o, 16384);
    $n = unpack('n', substr($p, 54, 2))[1];
    $heapTop = unpack('n', substr($p, 40, 2))[1];
    $slots = unpack('n', substr($p, 38, 2))[1];
    echo "n_recs=$n heap_top=$heapTop dir_slots=$slots", PHP_EOL;
    $r = 99;
    for ($i = 0; $i < 12; $i++) {
        $hdr = substr($p, $r - 5, 5);
        $next = unpack('n', substr($p, $r - 2, 2))[1];
        $end = $next > 0 ? $r + $next : 112;
        $raw = substr($p, $r, $end - $r);
        printf("rec %d origin=%d nextoff=%d end=%d hdr=%s\n", $i, $r, $next, $end, bin2hex($hdr));
        echo '  raw=', bin2hex($raw), PHP_EOL;
        echo '  asc=', preg_replace('/[^\x20-\x7e]+/', '.', $raw), PHP_EOL;
        if ($next == 0) break;
        $r += $next;
    }
}
