<?php
$base = 'C:/Users/ASUS VIVOBOOK 14/AppData/Local/Temp/opencode/mysql_fresh_test/recovertest/';
foreach (['quiz_old_a', 'quiz_old_b', 'quiz_new'] as $name) {
    $path = $base . $name . '.ibd';
    $d = file_get_contents($path);
    $pages = intdiv(strlen($d), 16384);
    echo "===== $name pages=$pages =====\n";
    for ($pg = 0; $pg < min($pages, 8); $pg++) {
        $p = substr($d, $pg * 16384, 16384);
        $type = unpack('n', substr($p, 24, 2))[1];
        echo "page $pg type=$type space=", unpack('N', substr($p, 34, 4))[1];
        if ($type === 17855 || $type === 0x45BF) {
            $n = unpack('n', substr($p, 54, 2))[1];
            $heapTop = unpack('n', substr($p, 40, 2))[1];
            $level = unpack('n', substr($p, 64, 2))[1];
            echo " n_recs=$n heap_top=$heapTop level=$level index_id=", bin2hex(substr($p, 66, 8));
        }
        echo PHP_EOL;
    }
    // find first index page and dump record chain
    for ($pg = 0; $pg < $pages; $pg++) {
        $p = substr($d, $pg * 16384, 16384);
        $type = unpack('n', substr($p, 24, 2))[1];
        if ($type !== 17855 && $type !== 0x45BF) continue;
        $level = unpack('n', substr($p, 64, 2))[1];
        if ($level !== 0) continue;
        echo "--- $name page $pg record chain ---\n";
        $r = 99;
        for ($i = 0; $i < 12; $i++) {
            $hdr = substr($p, $r - 5, 5);
            if (strlen($hdr) < 5) break;
            $info = ord($hdr[0]);
            $heap = unpack('n', substr($hdr, 1, 2))[1];
            $nextRaw = unpack('n', substr($hdr, 3, 2))[1];
            $next = $nextRaw >= 32768 ? $nextRaw - 65536 : $nextRaw;
            printf("rec %2d origin=%4d info=%02x heap=%3d next=%5d\n", $i, $r, $info, $heap, $next);
            printf("  pre14: %s\n", implode(' ', str_split(bin2hex(substr($p, max(0, $r - 14), 14)), 2)));
            printf("  post60: %s\n", implode(' ', str_split(bin2hex(substr($p, $r, 60)), 2)));
            printf("  ascii: %s\n", preg_replace('/[^\x20-\x7e]/', '.', substr($p, $r, 80)));
            if ($next === 0) break;
            $r += $next;
        }
        break;
    }
}
